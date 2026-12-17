<?php

namespace App\Identity;

use App\Events\UserDeleted;
use App\Events\UserRegistered;
use App\Shared\ApiException;
use App\Shared\AuditLog;
use App\Shared\Security\AuthUser;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Accounts, profiles and blocks. A user summary is the safe-to-expose identity of a user:
 * {id, username, displayName, profileVisibility, active}.
 */
final class IdentityService
{
    public function __construct(
        private readonly Connection $db,
        private readonly PasswordHasherFactoryInterface $hashers,
        private readonly EventDispatcherInterface $events,
        private readonly AuditLog $audit,
    ) {
    }

    public function register(string $email, string $username, string $password, ?string $displayName, ?string $timezone): AuthUser
    {
        if ($this->db->fetchOne('select 1 from users where lower(email) = lower(?)', [trim($email)])) {
            throw ApiException::conflict('email_taken', 'An account with this email already exists');
        }
        if ($this->db->fetchOne('select 1 from users where lower(username) = lower(?)', [$username])) {
            throw ApiException::conflict('username_taken', 'That username is taken');
        }
        $id = (int) $this->db->fetchOne(
            'insert into users (email, username, password_hash, adult_confirmed_at) values (?, ?, ?, now()) returning id',
            [trim($email), $username, $this->hasher()->hash($password)],
        );
        $name = null === $displayName || '' === trim($displayName) ? $username : trim($displayName);
        $this->db->executeStatement('insert into user_profiles (user_id, display_name, timezone) values (?, ?, ?)',
            [$id, $name, self::validZone($timezone)]);
        $this->events->dispatch(new UserRegistered($id, $username, $name));

        return new AuthUser($id, $username, 'USER', true);
    }

    public static function validZone(?string $tz): string
    {
        if (null === $tz || '' === trim($tz)) {
            return 'UTC';
        }
        try {
            return new \DateTimeZone($tz)->getName();
        } catch (\Exception) {
            return 'UTC';
        }
    }

    public function verifyPassword(int $userId, string $password): bool
    {
        $hash = $this->db->fetchOne('select password_hash from users where id = ?', [$userId]);

        return \is_string($hash) && $this->hasher()->verify($hash, $password);
    }

    private function hasher(): PasswordHasherInterface
    {
        return $this->hashers->getPasswordHasher(AuthUser::class);
    }

    // ---- lookups used by other modules -------------------------------------------------------

    public function summary(int $userId): ?array
    {
        return $this->summaries([$userId])[$userId] ?? null;
    }

    /** @return array<int, array> keyed by user id */
    public function summaries(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }
        $rows = $this->db->fetchAllAssociative(
            'select u.id, u.username, p.display_name, p.visibility, u.status
             from users u join user_profiles p on p.user_id = u.id where u.id in (?)',
            [array_values(array_unique($ids))], [ArrayParameterType::INTEGER],
        );
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $out[$id] = 'DELETED' === $r['status'] ? self::deletedSummary($id) : [
                'id' => $id,
                'username' => $r['username'],
                'displayName' => $r['display_name'],
                'profileVisibility' => $r['visibility'],
                'active' => 'ACTIVE' === $r['status'],
            ];
        }

        return $out;
    }

    public static function deletedSummary(int $id): array
    {
        return ['id' => $id, 'username' => 'deleted', 'displayName' => 'Former adventurer', 'profileVisibility' => 'PRIVATE', 'active' => false];
    }

    public function findByUsername(string $username): ?array
    {
        $id = $this->db->fetchOne("select id from users where lower(username) = lower(?) and status <> 'DELETED'", [$username]);

        return false === $id ? null : $this->summary((int) $id);
    }

    public function requireByUsername(string $username): array
    {
        return $this->findByUsername($username) ?? throw ApiException::notFound('User');
    }

    public function zoneOf(int $userId): string
    {
        return $this->db->fetchOne('select timezone from user_profiles where user_id = ?', [$userId]) ?: 'UTC';
    }

    /** Users the viewer must not see: anyone they blocked or who blocked them. @return list<int> */
    public function hiddenUserIds(?int $viewerId): array
    {
        if (null === $viewerId) {
            return [];
        }

        return array_map('intval', $this->db->fetchFirstColumn(
            'select blocked_id from user_blocks where blocker_id = :v union select blocker_id from user_blocks where blocked_id = :v',
            ['v' => $viewerId],
        ));
    }

    public function isBlockedEitherWay(int $a, int $b): bool
    {
        return (bool) $this->db->fetchOne(
            'select exists(select 1 from user_blocks where (blocker_id = :a and blocked_id = :b) or (blocker_id = :b and blocked_id = :a))',
            ['a' => $a, 'b' => $b],
        );
    }

    /** @return list<string> */
    public function starterCategories(int $userId): array
    {
        $raw = (string) $this->db->fetchOne('select starter_categories from user_profiles where user_id = ?', [$userId]);

        return '' === trim($raw) ? [] : explode(',', $raw);
    }

    // ---- account state -----------------------------------------------------------------------

    /** Suspended accounts are signed out on their next request (see UserProvider::refreshUser). */
    public function setStatus(int $userId, string $status, ?int $actorId, ?string $reason): void
    {
        $current = $this->db->fetchOne('select status from users where id = ?', [$userId]);
        if (false === $current) {
            throw ApiException::notFound('User');
        }
        if ('DELETED' === $current) {
            throw ApiException::conflict('deleted', 'This account was deleted');
        }
        $this->db->executeStatement('update users set status = ? where id = ?', [$status, $userId]);
        $this->audit->record($actorId, 'user.'.strtolower($status), 'USER', $userId, $reason);
    }

    public function setRole(int $userId, string $role, int $actorId): void
    {
        if (!\in_array($role, ['USER', 'MODERATOR', 'ADMIN'], true)) {
            throw ApiException::badRequest('bad_role', 'Unknown role');
        }
        if (0 === $this->db->executeStatement('update users set role = ? where id = ?', [$role, $userId])) {
            throw ApiException::notFound('User');
        }
        $this->audit->record($actorId, 'user.role', 'USER', $userId, $role);
    }

    /** Deletes an account by anonymising it; XP history stays for integrity but no longer points to a person. */
    public function deleteAccount(int $userId, string $password): void
    {
        if (!$this->verifyPassword($userId, $password)) {
            throw ApiException::forbidden('Password is incorrect');
        }
        $this->anonymise($userId, $userId);
    }

    /** Admin removal of an account (spam or test accounts), with the same anonymisation as self-deletion. */
    public function deleteAccountAsAdmin(int $userId, int $actorId): void
    {
        if ($userId === $actorId) {
            throw ApiException::badRequest('self_delete', 'Delete your own account from Settings instead');
        }
        $user = $this->db->fetchAssociative('select username, role, status from users where id = ?', [$userId]);
        if (!$user || 'DELETED' === $user['status']) {
            throw ApiException::notFound('User');
        }
        if ('ADMIN' === $user['role']) {
            throw ApiException::badRequest('admin_delete', 'Remove the admin role before deleting this account');
        }
        $this->audit->record($actorId, 'user.admin_delete', 'USER', $userId, $user['username']);
        $this->anonymise($userId, $actorId);
    }

    private function anonymise(int $userId, int $actorId): void
    {
        $token = bin2hex(random_bytes(16));
        $this->db->executeStatement(
            "update users set status = 'DELETED', deleted_at = now(), email = ?, username = ?, password_hash = ? where id = ?",
            ['deleted+'.$token.'@invalid', 'deleted_'.substr($token, 0, 12), $this->hasher()->hash(bin2hex(random_bytes(16))), $userId],
        );
        $this->db->executeStatement(
            "update user_profiles set display_name = 'Former adventurer', bio = null, country = null, lifestyle = '{}', visibility = 'PRIVATE'
             where user_id = ?", [$userId]);
        $this->db->executeStatement('delete from user_blocks where blocker_id = :u or blocked_id = :u', ['u' => $userId]);
        $this->audit->record($actorId, 'user.deleted', 'USER', $userId, null);
        $this->events->dispatch(new UserDeleted($userId));
    }
}
