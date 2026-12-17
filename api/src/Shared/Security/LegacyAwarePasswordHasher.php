<?php

namespace App\Shared\Security;

use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * bcrypt hashing that also reads the "{bcrypt}..." hashes written by the previous Spring Security backend.
 * Those hashes report needsRehash(), so Symfony stores a plain hash the next time the user signs in.
 */
final class LegacyAwarePasswordHasher implements PasswordHasherInterface
{
    private const array OPTIONS = ['cost' => 12];

    public function hash(#[\SensitiveParameter] string $plainPassword): string
    {
        return password_hash($plainPassword, \PASSWORD_BCRYPT, self::OPTIONS);
    }

    public function verify(string $hashedPassword, #[\SensitiveParameter] string $plainPassword): bool
    {
        if ('' === $plainPassword || \strlen($plainPassword) > 4096) {
            return false;
        }

        return password_verify($plainPassword, self::strip($hashedPassword));
    }

    public function needsRehash(string $hashedPassword): bool
    {
        return str_starts_with($hashedPassword, '{') || password_needs_rehash($hashedPassword, \PASSWORD_BCRYPT, self::OPTIONS);
    }

    private static function strip(string $hash): string
    {
        return str_starts_with($hash, '{bcrypt}') ? substr($hash, 8) : $hash;
    }
}
