<?php

namespace App\Identity;

use App\Events\AccountClosing;
use App\Events\UserDeleted;
use App\Events\UserRegistered;
use App\Shared\ApiException;
use App\Shared\AuditLog;
use App\Shared\Security\AuthUser;
use App\Shared\Security\UserProvider;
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
    /** Email domain of the throwaway accounts of the guest preview. */
    public const string GUEST_DOMAIN = 'guest.ecohax.invalid';

    public function __construct(
        private readonly Connection $db,
        private readonly PasswordHasherFactoryInterface $hashers,
        private readonly EventDispatcherInterface $events,
        private readonly AuditLog $audit,
    ) {
    }

    public function register(string $email, string $username, string $password, ?string $displayName, ?string $timezone): AuthUser
    {
        return $this->create($email, $username, $this->hasher()->hash($password), null, $displayName, $timezone);
    }

    /** Creates the account of a new player who signed in with Google. The caller has confirmed the age rule. */
    public function registerWithGoogle(string $sub, string $email, string $username, ?string $displayName, ?string $timezone): AuthUser
    {
        if ($this->db->fetchOne('select 1 from users where google_sub = ?', [$sub])) {
            throw ApiException::conflict('email_taken', 'An account with this email already exists');
        }

        return $this->create($email, $username, self::unusablePassword(), $sub, $displayName, $timezone);
    }

    /** Creates a throwaway account for the guest preview. It has no password, so nobody can sign in to it again. */
    public function registerGuest(?string $timezone): AuthUser
    {
        $token = bin2hex(random_bytes(5));

        return $this->create('guest-'.$token.'@'.self::GUEST_DOMAIN, 'guest_'.$token, self::unusablePassword(), null, 'Guest '.strtoupper(substr($token, 0, 4)), $timezone);
    }

    private function create(string $email, string $username, string $passwordHash, ?string $googleSub, ?string $displayName, ?string $timezone): AuthUser
    {
        if ($this->db->fetchOne('select 1 from users where lower(email) = lower(?)', [trim($email)])) {
            throw ApiException::conflict('email_taken', 'An account with this email already exists');
        }
        if ($this->usernameTaken($username)) {
            throw ApiException::conflict('username_taken', 'That username is taken');
        }
        $id = (int) $this->db->fetchOne(
            'insert into users (email, username, password_hash, google_sub, adult_confirmed_at) values (?, ?, ?, ?, now()) returning id',
            [trim($email), $username, $passwordHash, $googleSub],
        );
        $name = null === $displayName || '' === trim($displayName) ? $username : trim($displayName);
        $this->db->executeStatement('insert into user_profiles (user_id, display_name, timezone) values (?, ?, ?)',
            [$id, $name, self::validZone($timezone)]);
        $this->events->dispatch(new UserRegistered($id, $username, $name));

        return new AuthUser($id, $username, 'USER', true);
    }

    /**
     * Finds the account of a Google identity whose email address Google has verified.
     * The first sign-in links an existing account with the same address. Returns null when there is no account yet.
     */
    public function findForGoogle(string $sub, string $email): ?AuthUser
    {
        $columns = 'id, username, role, status, password_hash, auth_epoch, google_sub';
        $row = $this->db->fetchAssociative("select $columns from users where google_sub = ?", [$sub]);
        if ($row) {
            return UserProvider::toUser($row);
        }
        $row = $this->db->fetchAssociative("select $columns from users where lower(email) = lower(?) and status <> 'DELETED'", [trim($email)]);
        if (!$row) {
            return null;
        }
        if (null !== $row['google_sub']) {
            throw new GoogleFailure('google_conflict');
        }
        if ('ACTIVE' !== $row['status']) {
            return UserProvider::toUser($row);
        }
        $id = (int) $row['id'];
        // No email address on this site is verified, so the password of the account may belong to someone
        // else who registered the address first. Linking replaces the password and ends the open sessions.
        $this->db->transactional(function () use ($id, $sub): void {
            $this->db->executeStatement(
                'update users set google_sub = ?, password_hash = ?, auth_epoch = auth_epoch + 1 where id = ? and google_sub is null',
                [$sub, self::unusablePassword(), $id],
            );
            $this->audit->record($id, 'user.google_linked', 'USER', $id, 'Password replaced, open sessions ended');
        });

        return UserProvider::toUser($this->db->fetchAssociative("select $columns from users where id = ?", [$id]));
    }

    /** A free username made from the email address, for the sign-up form of a new Google player. */
    public function suggestUsername(string $email): string
    {
        $base = substr(trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', (string) strstr($email, '@', true)), '_'), 0, 19);
        if (\strlen($base) < 3) {
            $base = 'player';
        }
        $candidate = $base;
        for ($try = 0; $try < 20 && $this->usernameTaken($candidate); ++$try) {
            $candidate = $base.'_'.random_int(10, 9999);
        }

        return $candidate;
    }

    private function usernameTaken(string $username): bool
    {
        return (bool) $this->db->fetchOne('select 1 from users where lower(username) = lower(?)', [$username]);
    }

    /** No password matches this value: it is not a hash. Accounts that sign in with Google only have it. */
    private static function unusablePassword(): string
    {
        return '!'.bin2hex(random_bytes(24));
    }

    public function hasPassword(int $userId): bool
    {
        $hash = $this->db->fetchOne('select password_hash from users where id = ?', [$userId]);

        return \is_string($hash) && !str_starts_with($hash, '!');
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
        if ('SUSPENDED' === $status) {
            $this->events->dispatch(new AccountClosing($userId));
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
        // An account that signs in with Google only has no password to ask for.
        if ($this->hasPassword($userId) && !$this->verifyPassword($userId, $password)) {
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
        // A listener throws when the account still holds something that cannot be released, such as a paid subscription.
        $this->events->dispatch(new AccountClosing($userId));
        $token = bin2hex(random_bytes(16));
        $this->db->executeStatement(
            "update users set status = 'DELETED', deleted_at = now(), email = ?, username = ?, password_hash = ?, google_sub = null
             where id = ?",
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
