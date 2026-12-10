<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Codes à usage unique à 6 chiffres (RFC 6238), compatibles Google Authenticator, Aegis, 2FAS, etc.
 * La clé de chaque compte est chiffrée en base avec une clé dérivée d'APP_SECRET.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PERIODE = 30;

    public function __construct(#[Autowire('%kernel.secret%')] private readonly string $secret)
    {
    }

    public function nouvelleCle(): string
    {
        $cle = '';
        for ($i = 0; $i < 32; ++$i) {
            $cle .= self::ALPHABET[random_int(0, 31)];
        }

        return $cle;
    }

    public function code(string $cle, int $pas): string
    {
        $bits = '';
        foreach (str_split($cle) as $c) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $c)), 5, '0', \STR_PAD_LEFT);
        }
        $binaire = '';
        foreach (str_split($bits, 8) as $octet) {
            if (8 === \strlen($octet)) {
                $binaire .= \chr((int) bindec($octet));
            }
        }
        $h = hash_hmac('sha1', pack('J', $pas), $binaire, true);
        $o = \ord($h[19]) & 0x0F;
        $n = unpack('N', substr($h, $o, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($n % 1_000_000), 6, '0', \STR_PAD_LEFT);
    }

    /**
     * Retourne le « pas de temps » du code s'il est valide (± 30 s), sinon null.
     * Un pas déjà utilisé est refusé : un code intercepté ne peut pas être rejoué.
     */
    public function verifier(string $cle, string $saisi, ?int $dernierPas = null, ?int $maintenant = null): ?int
    {
        $saisi = preg_replace('/\s+/', '', $saisi) ?? '';
        $courant = intdiv($maintenant ?? time(), self::PERIODE);
        foreach ([$courant, $courant - 1, $courant + 1] as $pas) {
            if ($pas > ($dernierPas ?? 0) && hash_equals($this->code($cle, $pas), $saisi)) {
                return $pas;
            }
        }

        return null;
    }

    public function lien(string $cle, string $compte, string $emetteur): string
    {
        return \sprintf('otpauth://totp/%s:%s?secret=%s&issuer=%1$s', rawurlencode($emetteur), rawurlencode($compte), $cle);
    }

    public function chiffrer(string $cle): string
    {
        $iv = random_bytes(12);
        $chiffre = openssl_encrypt($cle, 'aes-256-gcm', $this->maitre(), \OPENSSL_RAW_DATA, $iv, $tag);

        return base64_encode($iv.$tag.$chiffre);
    }

    public function dechiffrer(string $donnee): ?string
    {
        $brut = (string) base64_decode($donnee, true);
        if (\strlen($brut) < 29) {
            return null;
        }
        $clair = openssl_decrypt(substr($brut, 28), 'aes-256-gcm', $this->maitre(), \OPENSSL_RAW_DATA, substr($brut, 0, 12), substr($brut, 12, 16));

        return false === $clair ? null : $clair;
    }

    private function maitre(): string
    {
        if ('' === $this->secret) {
            throw new \LogicException('APP_SECRET doit être défini.');
        }

        return hash_hmac('sha256', 'totp', $this->secret, true);
    }
}
