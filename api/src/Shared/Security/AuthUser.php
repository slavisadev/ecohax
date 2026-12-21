<?php

namespace App\Shared\Security;

use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** The signed-in principal kept in the session. The password hash never goes into the session. */
final class AuthUser implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public function __construct(
        public readonly int $id,
        public readonly string $username,
        public readonly string $role,
        public readonly bool $active,
        private readonly ?string $passwordHash = null,
        public readonly int $epoch = 0,
    ) {
    }

    public function getRoles(): array
    {
        return ['ROLE_'.$this->role];
    }

    public function getUserIdentifier(): string
    {
        return $this->username;
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    public function isModerator(): bool
    {
        return 'MODERATOR' === $this->role || 'ADMIN' === $this->role;
    }

    public function isAdmin(): bool
    {
        return 'ADMIN' === $this->role;
    }

    /** A changed role, username (deletion renames the account) or epoch (users.auth_epoch) signs the user out. */
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self && $user->id === $this->id && $user->username === $this->username && $user->role === $this->role
            && $user->epoch === $this->epoch;
    }

    public function __serialize(): array
    {
        return ['id' => $this->id, 'username' => $this->username, 'role' => $this->role, 'active' => $this->active, 'epoch' => $this->epoch];
    }

    public function __unserialize(array $data): void
    {
        [$this->id, $this->username, $this->role, $this->active] = [$data['id'], $data['username'], $data['role'], $data['active']];
        $this->passwordHash = null;
        // Sessions written before the column existed have no epoch. Zero is the column default.
        $this->epoch = $data['epoch'] ?? 0;
    }

    public function eraseCredentials(): void
    {
    }
}
