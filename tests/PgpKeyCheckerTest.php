<?php

namespace App\Tests;

use App\Service\PgpKeyChecker;
use PHPUnit\Framework\TestCase;

class PgpKeyCheckerTest extends TestCase
{
    /** A key made with GnuPG, its private part was never kept. */
    private const KEY = <<<'KEY'
-----BEGIN PGP PUBLIC KEY BLOCK-----

mQENBGs3jZMBCADxnuY1pe3GBmFGEm5cJvF3VLFiFSJXb2ezX/Yxv+MlMv/b72D7
Jz14Q10AHgTT0baVJN68w2qdTDq7t6370QV34uHoOgGaazI1ak1dLw1xiHnbJYhe
1ow95gloV/IwhTHl61DNiCfm5dCM93yN5fvf7MdgjI8gPThhTP5eqvu7KMAu1DnV
yjO8zuRSj/v0AYbeI272VzfUZxo/CHIMYGGfwhkCONSSp8P4EqQAV3tPWExSJql5
h5r4izKz0b2qo+cYbr1ytSbXFvTgzTJtuTl+59bO6QS9bLjsEp++z2/YsPrDiSi0
tpYXc8GtNAVr33Bp9MoXBNFmGafuw58YG0a5ABEBAAG0EWEyMDQ4QGV4YW1wbGUu
b3JniQFRBBMBCgA7FiEE3KYuebZyCOyd3dxqKOI7PzUYiBMFAms3jZMCGwMFCwkI
BwICIgIGFQoJCAsCBBYCAwECHgcCF4AACgkQKOI7PzUYiBOKTwgA2nNSe8DfJ/zd
/TQyJ/mcm7DdzuGMFU6dPpVbJ4jnQD99/orCvgAKR2HGOTR4cd2pOtJNDfR2BfeI
+uB9ISf0cUTHiX5MdyKNZQfh+604/qt4QdsUra8vsMSoSe+8jV07uI24AK3JdJAr
vsG2yWOXnylpNE6ls16Z+JVXMpY7AnkDjtclPyEsx2ac202mud6kBAhuhQGx9DeV
h3n0263yBH73GQvi8AWfkX5rEEcinurWJTUom3Kn5PJ81l48EJT7cxQOuyB7n/jq
OENJOmME01NOTgM//ShnTyvfsYVQEtg7amV3VisCmA6jZD/R8k/fR2M0ZMqzb3z3
D1NQG7QZtQ==
=BDv7
-----END PGP PUBLIC KEY BLOCK-----
KEY;

    public function testUsualKeyIsAccepted(): void
    {
        self::assertTrue(PgpKeyChecker::isUsable(self::KEY));
        self::assertTrue(PgpKeyChecker::isUsable(str_replace("\n", "\r\n", self::KEY)));
    }

    /** @dataProvider keys */
    public function testSizesOfTheNumbersAreLimited(bool $usable, string $modulus, string $exponent): void
    {
        self::assertSame($usable, PgpKeyChecker::isUsable($this->key($modulus, $exponent)));
    }

    public static function keys(): array
    {
        $number = static fn(int $bits): string => pack('n', $bits) . "\xff" . str_repeat("\x5a", intdiv($bits, 8) - 2) . "\x01";
        $usual = pack('n', 17) . "\x01\x00\x01";

        return [
            '4096 bits' => [true, $number(4096), $usual],
            'modulus too small' => [false, $number(512), $usual],
            'modulus too large' => [false, $number(8192), $usual],
            'exponent too large' => [false, $number(4096), $number(4096)],
            'even modulus' => [false, pack('n', 2048) . "\xff" . str_repeat("\x00", 255), $usual],
            'wrong length' => [false, pack('n', 2048) . str_repeat("\x00", 255) . "\x01", $usual],
        ];
    }

    public function testBrokenInputIsRejected(): void
    {
        foreach (['', 'text', substr(self::KEY, 0, 200), self::KEY . str_repeat(' ', 60_000)] as $key) {
            self::assertFalse(PgpKeyChecker::isUsable($key));
        }
    }

    private function key(string $modulus, string $exponent): string
    {
        $packet = "\x04" . pack('N', 1) . "\x01" . $modulus . $exponent;

        return "-----BEGIN PGP PUBLIC KEY BLOCK-----\n\n" . chunk_split(base64_encode("\x99" . pack('n', strlen($packet)) . $packet), 64, "\n")
            . "-----END PGP PUBLIC KEY BLOCK-----\n";
    }
}
