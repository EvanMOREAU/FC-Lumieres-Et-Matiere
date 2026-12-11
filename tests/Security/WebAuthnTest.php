<?php

namespace App\Tests\Security;

use App\Security\Cbor;
use App\Security\WebAuthn;
use PHPUnit\Framework\TestCase;

/** Rejoue ce que fait un appareil : on fabrique une clé ES256, une attestation « none » et une assertion. */
class WebAuthnTest extends TestCase
{
    private const ORIGINE = 'https://exemple.fr';
    private const RP = 'exemple.fr';

    private static function cbor(mixed $v): string
    {
        $tete = static function (int $type, int $n): string {
            return match (true) {
                $n < 24 => \chr(($type << 5) | $n),
                $n < 256 => \chr(($type << 5) | 24).\chr($n),
                default => \chr(($type << 5) | 25).pack('n', $n),
            };
        };
        if (\is_int($v)) {
            return $v >= 0 ? $tete(0, $v) : $tete(1, -1 - $v);
        }
        if (\is_array($v)) {
            $s = $tete(5, \count($v));
            foreach ($v as $k => $x) {
                $s .= self::cbor($k).self::cbor($x);
            }

            return $s;
        }
        // chaînes : « authData » et « fmt » sont du texte, le reste de l'octet brut
        return \in_array($v, ['fmt', 'attStmt', 'authData', 'none'], true) ? $tete(3, \strlen($v)).$v : $tete(2, \strlen($v)).$v;
    }

    /** @return array{0: \OpenSSLAsymmetricKey, 1: string} clé privée, clé COSE */
    private static function cle(): array
    {
        $cle = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => \OPENSSL_KEYTYPE_EC]);
        $d = openssl_pkey_get_details($cle)['ec'];
        $cose = self::cbor([1 => 2, 3 => -7, -1 => 1, -2 => str_pad($d['x'], 32, "\0", \STR_PAD_LEFT), -3 => str_pad($d['y'], 32, "\0", \STR_PAD_LEFT)]);

        return [$cle, $cose];
    }

    public function testEnregistrementPuisConnexion(): void
    {
        [$privee, $cose] = self::cle();
        $id = random_bytes(32);
        $defi = WebAuthn::defi();
        $client = json_encode(['type' => 'webauthn.create', 'challenge' => $defi, 'origin' => self::ORIGINE]);
        $auth = hash('sha256', self::RP, true)."\x45".pack('N', 0).str_repeat("\0", 16).pack('n', \strlen($id)).$id.$cose; // UP + UV + AT
        $att = self::cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => $auth]);

        $r = WebAuthn::verifierEnregistrement($client, $att, $defi, self::ORIGINE, self::RP);
        $this->assertSame(WebAuthn::b64u($id), $r['identifiant']);
        $this->assertTrue($r['verifie']);

        // connexion
        $defi2 = WebAuthn::defi();
        $client2 = json_encode(['type' => 'webauthn.get', 'challenge' => $defi2, 'origin' => self::ORIGINE]);
        $auth2 = hash('sha256', self::RP, true)."\x05".pack('N', 0);
        openssl_sign($auth2.hash('sha256', $client2, true), $sig, $privee, \OPENSSL_ALGO_SHA256);

        $res = WebAuthn::verifierAuthentification($client2, $auth2, $sig, $defi2, self::ORIGINE, self::RP, $r['clePublique'], 0);
        $this->assertTrue($res['verifie']);

        // refus : mauvais défi, mauvaise origine, signature altérée, compteur qui recule
        foreach ([
            fn () => WebAuthn::verifierAuthentification($client2, $auth2, $sig, WebAuthn::defi(), self::ORIGINE, self::RP, $r['clePublique'], 0),
            fn () => WebAuthn::verifierAuthentification($client2, $auth2, $sig, $defi2, 'https://pirate.fr', self::RP, $r['clePublique'], 0),
            fn () => WebAuthn::verifierAuthentification($client2, $auth2, $sig, $defi2, self::ORIGINE, 'pirate.fr', $r['clePublique'], 0),
            fn () => WebAuthn::verifierAuthentification($client2, $auth2, strrev($sig), $defi2, self::ORIGINE, self::RP, $r['clePublique'], 0),
            fn () => WebAuthn::verifierAuthentification($client2, $auth2."\0", $sig, $defi2, self::ORIGINE, self::RP, $r['clePublique'], 0),
        ] as $i => $essai) {
            try {
                $essai();
                $this->fail("Le cas $i aurait dû être refusé.");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $auth3 = hash('sha256', self::RP, true)."\x05".pack('N', 3);
        openssl_sign($auth3.hash('sha256', $client2, true), $sig3, $privee, \OPENSSL_ALGO_SHA256);
        $this->expectException(\InvalidArgumentException::class);
        WebAuthn::verifierAuthentification($client2, $auth3, $sig3, $defi2, self::ORIGINE, self::RP, $r['clePublique'], 5);
    }

    public function testCborRefuseLesDonneesTronquees(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Cbor::decoder("\xa1\x01");
    }
}
