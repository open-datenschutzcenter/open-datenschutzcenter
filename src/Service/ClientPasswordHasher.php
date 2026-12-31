<?php

namespace App\Service;

use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;

/**
 * Passwords of the client portal. Up to version 4.1 they were stored as SHA-1 without salt. The migration
 * wraps these old hashes in a secure one and marks them with a prefix, so the old passwords keep working.
 */
class ClientPasswordHasher
{
    private const LEGACY_PREFIX = 'sha1:';

    private NativePasswordHasher $hasher;

    public function __construct()
    {
        $this->hasher = new NativePasswordHasher();
    }

    public function hash(string $password): string
    {
        return $this->hasher->hash($password);
    }

    public function wrapLegacyHash(string $sha1): string
    {
        return self::LEGACY_PREFIX . $this->hasher->hash($sha1);
    }

    public function verify(string $stored, string $password): bool
    {
        if ($this->isLegacyHash($stored)) {
            return hash_equals($stored, sha1($password));
        }
        if (str_starts_with($stored, self::LEGACY_PREFIX)) {
            return $this->hasher->verify(substr($stored, strlen(self::LEGACY_PREFIX)), sha1($password));
        }

        return $this->hasher->verify($stored, $password);
    }

    public function needsRehash(string $stored): bool
    {
        return $this->isLegacyHash($stored) || str_starts_with($stored, self::LEGACY_PREFIX) || $this->hasher->needsRehash($stored);
    }

    public function isLegacyHash(string $stored): bool
    {
        return preg_match('/^[0-9a-f]{40}$/D', $stored) === 1;
    }
}
