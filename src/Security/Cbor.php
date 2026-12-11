<?php

namespace App\Security;

/** Décodeur CBOR minimal (entiers, octets, textes, tableaux, tables, booléens) : assez pour WebAuthn. */
final class Cbor
{
    /**
     * @param string|null $reste ce qui suit la valeur décodée
     */
    public static function decoder(string $donnees, ?string &$reste = null): mixed
    {
        $pos = 0;
        $valeur = self::lire($donnees, $pos, 0);
        $reste = substr($donnees, $pos);

        return $valeur;
    }

    private static function lire(string $d, int &$pos, int $profondeur): mixed
    {
        if ($profondeur > 8 || $pos >= \strlen($d)) {
            throw new \InvalidArgumentException('CBOR invalide.');
        }
        $octet = \ord($d[$pos++]);
        $type = $octet >> 5;
        $info = $octet & 0x1F;
        if (7 === $type) {
            return match ($info) { 20 => false, 21 => true, 22, 23 => null, default => throw new \InvalidArgumentException('CBOR non pris en charge.') };
        }
        $n = match (true) {
            $info < 24 => $info,
            24 === $info => self::entier($d, $pos, 1),
            25 === $info => self::entier($d, $pos, 2),
            26 === $info => self::entier($d, $pos, 4),
            default => throw new \InvalidArgumentException('CBOR non pris en charge.'),
        };

        switch ($type) {
            case 0: return $n;
            case 1: return -1 - $n;
            case 2:
            case 3:
                if ($pos + $n > \strlen($d)) {
                    throw new \InvalidArgumentException('CBOR tronqué.');
                }
                $s = substr($d, $pos, $n);
                $pos += $n;

                return $s;
            case 4:
                if ($n > 64) {
                    throw new \InvalidArgumentException('CBOR trop grand.');
                }
                $liste = [];
                for ($i = 0; $i < $n; ++$i) {
                    $liste[] = self::lire($d, $pos, $profondeur + 1);
                }

                return $liste;
            case 5:
                if ($n > 64) {
                    throw new \InvalidArgumentException('CBOR trop grand.');
                }
                $table = [];
                for ($i = 0; $i < $n; ++$i) {
                    $cle = self::lire($d, $pos, $profondeur + 1);
                    if (!\is_int($cle) && !\is_string($cle)) {
                        throw new \InvalidArgumentException('Clé CBOR non prise en charge.');
                    }
                    $table[$cle] = self::lire($d, $pos, $profondeur + 1);
                }

                return $table;
        }
        throw new \InvalidArgumentException('CBOR non pris en charge.');
    }

    private static function entier(string $d, int &$pos, int $octets): int
    {
        if ($pos + $octets > \strlen($d)) {
            throw new \InvalidArgumentException('CBOR tronqué.');
        }
        $v = 0;
        for ($i = 0; $i < $octets; ++$i) {
            $v = ($v << 8) | \ord($d[$pos++]);
        }

        return $v;
    }
}
