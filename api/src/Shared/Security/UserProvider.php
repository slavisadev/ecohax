<?php

namespace App\Shared\Security;

use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/** @implements UserProviderInterface<AuthUser> */
final class UserProvider implements UserProviderInterface, PasswordUpgraderInterface
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** Login accepts either the email address or the username. */
    public function loadUserByIdentifier(string $identifier): AuthUser
    {
        $row = $this->db->fetchAssociative(
            "select id, username, role, status, password_hash, auth_epoch from users
             where (lower(email) = lower(:l) or lower(username) = lower(:l)) and status <> 'DELETED'",
            ['l' => trim($identifier)],
        );

        return $row ? self::toUser($row) : throw new UserNotFoundException();
    }

    /** Runs on every request: suspended and deleted accounts lose their session. */
    public function refreshUser(UserInterface $user): AuthUser
    {
        if (!$user instanceof AuthUser) {
            throw new UnsupportedUserException();
        }
        $row = $this->db->fetchAssociative('select id, username, role, status, password_hash, auth_epoch from users where id = ?', [$user->id]);
        if (!$row || 'ACTIVE' !== $row['status']) {
            throw new UserNotFoundException();
        }

        return self::toUser($row);
    }

    public function supportsClass(string $class): bool
    {
        return AuthUser::class === $class;
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if ($user instanceof AuthUser) {
            $this->db->executeStatement('update users set password_hash = ? where id = ?', [$newHashedPassword, $user->id]);
        }
    }

    public static function toUser(array $row): AuthUser
    {
        return new AuthUser((int) $row['id'], $row['username'], $row['role'], 'ACTIVE' === $row['status'], $row['password_hash'] ?? null,
            (int) ($row['auth_epoch'] ?? 0));
    }
}
