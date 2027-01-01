<?php

namespace App\Service;

use nicoSWD\GPG\PublicKey;

/**
 * Visitors of the client portal can enter any key, and encryption runs in plain PHP. The effort depends on the
 * numbers in the key, so only keys with usual sizes are accepted.
 */
class PgpKeyChecker
{
    private const MAX_LENGTH = 50_000;
    private const MIN_MODULUS_BITS = 1024;
    private const MAX_MODULUS_BITS = 4096;
    private const MAX_EXPONENT_BITS = 32;

    public static function isUsable(string $armoredKey): bool
    {
        if (strlen($armoredKey) > self::MAX_LENGTH) {
            return false;
        }
        try {
            $key = new PublicKey($armoredKey);
        } catch (\Throwable) {
            return false;
        }
        if ($key->type !== 'RSA') {
            return false;
        }

        $numbers = (string)base64_decode($key->getPublicKey());
        $modulus = self::readNumber($numbers, 0);
        $exponent = $modulus === null ? null : self::readNumber($numbers, 2 + strlen($modulus));
        if ($modulus === null || $exponent === null) {
            return false;
        }
        $bits = self::countBits($modulus);

        return $bits >= self::MIN_MODULUS_BITS && $bits <= self::MAX_MODULUS_BITS && self::isOdd($modulus)
            && self::countBits($exponent) <= self::MAX_EXPONENT_BITS && self::isOdd($exponent);
    }

    /** OpenPGP stores numbers as their length in bits (2 bytes) followed by the bytes. */
    private static function readNumber(string $data, int $offset): ?string
    {
        if (strlen($data) < $offset + 3) {
            return null;
        }
        $bits = unpack('n', $data, $offset)[1];
        $number = substr($data, $offset + 2, intdiv($bits + 7, 8));

        // The stated length has to match, otherwise the encryption would calculate with other numbers.
        return $bits > 0 && self::countBits($number) === $bits ? $number : null;
    }

    private static function countBits(string $number): int
    {
        return $number === '' || $number[0] === "\0" ? 0 : (strlen($number) - 1) * 8 + strlen(decbin(ord($number[0])));
    }

    private static function isOdd(string $number): bool
    {
        return (ord($number[-1]) & 1) === 1;
    }
}
