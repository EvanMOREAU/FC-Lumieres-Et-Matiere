<?php

namespace App\Security;

/**
 * QR code (octets, correction « M », versions 1 à 15) rendu en SVG.
 * Écrit ici pour que la clé de double authentification ne passe par aucun service extérieur.
 */
final class QrCode
{
    /** version => [octets de correction par bloc, tailles des blocs de données] */
    private const BLOCS = [
        1 => [10, [16]], 2 => [16, [28]], 3 => [26, [44]], 4 => [18, [32, 32]], 5 => [24, [43, 43]],
        6 => [16, [27, 27, 27, 27]], 7 => [18, [31, 31, 31, 31]], 8 => [22, [38, 38, 39, 39]],
        9 => [22, [36, 36, 36, 37, 37]], 10 => [26, [43, 43, 43, 43, 44]], 11 => [30, [50, 51, 51, 51, 51]],
        12 => [22, [36, 36, 36, 36, 36, 36, 37, 37]], 13 => [22, [37, 37, 37, 37, 37, 37, 37, 37, 38]],
        14 => [24, [40, 40, 40, 40, 41, 41, 41, 41, 41]], 15 => [24, [41, 41, 41, 41, 41, 42, 42, 42, 42, 42]],
    ];
    private const ALIGNEMENTS = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38],
        8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50], 11 => [6, 30, 54], 12 => [6, 32, 58],
        13 => [6, 34, 62], 14 => [6, 26, 46, 66], 15 => [6, 26, 48, 70],
    ];

    /** @var array<int, array<int, bool>> */
    private array $points = [];
    /** @var array<int, array<int, bool>> cases réservées aux repères */
    private array $reserve = [];
    private int $taille;

    private function __construct(private readonly int $version)
    {
        $this->taille = 17 + 4 * $version;
        $this->points = array_fill(0, $this->taille, array_fill(0, $this->taille, false));
        $this->reserve = $this->points;
    }

    public static function svg(string $texte, string $libelle = 'QR code'): string
    {
        $m = self::matrice($texte);
        $n = \count($m);
        $chemin = '';
        foreach ($m as $y => $ligne) {
            foreach ($ligne as $x => $noir) {
                if ($noir) {
                    $chemin .= 'M'.($x + 4).' '.($y + 4).'h1v1h-1z';
                }
            }
        }

        return \sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" shape-rendering="crispEdges" role="img" aria-label="%2$s"><path fill="#fff" d="M0 0h%1$dv%1$dH0z"/><path fill="#000" d="%3$s"/></svg>',
            $n + 8,
            htmlspecialchars($libelle),
            $chemin,
        );
    }

    /** @return array<int, array<int, bool>> lignes puis colonnes, vrai = noir */
    public static function matrice(string $texte): array
    {
        foreach (self::BLOCS as $version => [$correction, $blocs]) {
            $entete = 4 + ($version < 10 ? 8 : 16);
            if ($entete + 8 * \strlen($texte) <= 8 * array_sum($blocs)) {
                $qr = new self($version);
                $qr->reperes();
                $qr->remplir($qr->octets($texte, $correction, $blocs));

                return $qr->masquer();
            }
        }
        throw new \LengthException('Texte trop long pour un QR code.');
    }

    /**
     * @param int[] $blocs
     *
     * @return int[] données et correction entrelacées
     */
    private function octets(string $texte, int $correction, array $blocs): array
    {
        $capacite = array_sum($blocs);
        $bits = '0100'.str_pad(decbin(\strlen($texte)), $this->version < 10 ? 8 : 16, '0', \STR_PAD_LEFT);
        foreach (str_split($texte) as $c) {
            $bits .= str_pad(decbin(\ord($c)), 8, '0', \STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, 8 * $capacite - \strlen($bits)));
        $bits .= str_repeat('0', (8 - \strlen($bits) % 8) % 8);
        $donnees = array_map('bindec', str_split($bits, 8));
        for ($i = 0; \count($donnees) < $capacite; ++$i) {
            $donnees[] = $i % 2 ? 0x11 : 0xEC;
        }

        $parts = $controles = [];
        foreach ($blocs as $longueur) {
            $part = array_splice($donnees, 0, $longueur);
            $parts[] = $part;
            $controles[] = self::reedSolomon($part, $correction);
        }
        $sortie = [];
        foreach ([$parts, $controles] as $groupe) {
            for ($i = 0, $max = max(array_map('count', $groupe)); $i < $max; ++$i) {
                foreach ($groupe as $bloc) {
                    if (isset($bloc[$i])) {
                        $sortie[] = $bloc[$i];
                    }
                }
            }
        }

        return $sortie;
    }

    /**
     * @param int[] $donnees
     *
     * @return int[]
     */
    public static function reedSolomon(array $donnees, int $n): array
    {
        $exp = $log = [];
        for ($i = 0, $x = 1; $i < 255; ++$i) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x > 255) {
                $x ^= 0x11D;
            }
        }
        $produit = static fn (int $a, int $b): int => $a && $b ? $exp[($log[$a] + $log[$b]) % 255] : 0;

        $generateur = [1];
        for ($i = 0; $i < $n; ++$i) {
            $suivant = array_merge($generateur, [0]);
            foreach ($generateur as $j => $coef) {
                $suivant[$j + 1] ^= $produit($coef, $exp[$i]);
            }
            $generateur = $suivant;
        }

        $reste = array_fill(0, $n, 0);
        foreach ($donnees as $octet) {
            $facteur = $octet ^ array_shift($reste);
            $reste[] = 0;
            for ($j = 0; $j < $n; ++$j) {
                $reste[$j] ^= $produit($generateur[$j + 1], $facteur);
            }
        }

        return $reste;
    }

    private function poser(int $x, int $y, bool $noir): void
    {
        $this->points[$y][$x] = $noir;
        $this->reserve[$y][$x] = true;
    }

    private function reperes(): void
    {
        $t = $this->taille;
        // lignes de synchronisation
        for ($i = 0; $i < $t; ++$i) {
            $this->poser($i, 6, 0 === $i % 2);
            $this->poser(6, $i, 0 === $i % 2);
        }
        // les trois grands carrés, avec leur marge blanche
        foreach ([[3, 3], [$t - 4, 3], [3, $t - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; ++$dy) {
                for ($dx = -4; $dx <= 4; ++$dx) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $t && $y >= 0 && $y < $t) {
                        $d = max(abs($dx), abs($dy));
                        $this->poser($x, $y, 2 !== $d && 4 !== $d);
                    }
                }
            }
        }
        $positions = self::ALIGNEMENTS[$this->version];
        foreach ($positions as $cy) {
            foreach ($positions as $cx) {
                if (($cx < 9 && $cy < 9) || ($cx < 9 && $cy > $t - 10) || ($cy < 9 && $cx > $t - 10)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; ++$dy) {
                    for ($dx = -2; $dx <= 2; ++$dx) {
                        $this->poser($cx + $dx, $cy + $dy, 1 !== max(abs($dx), abs($dy)));
                    }
                }
            }
        }
        $this->format(0); // réserve la place, la vraie valeur est écrite avec le masque
        if ($this->version >= 7) {
            $reste = $this->version;
            for ($i = 0; $i < 12; ++$i) {
                $reste = ($reste << 1) ^ (($reste >> 11) * 0x1F25);
            }
            $valeur = $this->version << 12 | $reste;
            for ($i = 0; $i < 18; ++$i) {
                $noir = (bool) (($valeur >> $i) & 1);
                $a = $t - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->poser($a, $b, $noir);
                $this->poser($b, $a, $noir);
            }
        }
    }

    private function format(int $masque): void
    {
        $reste = $masque; // niveau M = 00
        for ($i = 0; $i < 10; ++$i) {
            $reste = ($reste << 1) ^ (($reste >> 9) * 0x537);
        }
        $valeur = ($masque << 10 | $reste) ^ 0x5412;
        $bit = static fn (int $i): bool => (bool) (($valeur >> $i) & 1);
        $t = $this->taille;
        for ($i = 0; $i <= 5; ++$i) {
            $this->poser(8, $i, $bit($i));
        }
        $this->poser(8, 7, $bit(6));
        $this->poser(8, 8, $bit(7));
        $this->poser(7, 8, $bit(8));
        for ($i = 9; $i < 15; ++$i) {
            $this->poser(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; ++$i) {
            $this->poser($t - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; ++$i) {
            $this->poser(8, $t - 15 + $i, $bit($i));
        }
        $this->poser(8, $t - 8, true);
    }

    /** Les bits se placent en zigzag, par paires de colonnes, de droite à gauche. */
    private function remplir(array $octets): void
    {
        $i = 0;
        $total = 8 * \count($octets);
        for ($droite = $this->taille - 1; $droite >= 1; $droite -= 2) {
            if (6 === $droite) {
                $droite = 5;
            }
            for ($v = 0; $v < $this->taille; ++$v) {
                $y = 0 === (($droite + 1) & 2) ? $this->taille - 1 - $v : $v;
                foreach ([$droite, $droite - 1] as $x) {
                    if (!$this->reserve[$y][$x] && $i < $total) {
                        $this->points[$y][$x] = (bool) (($octets[$i >> 3] >> (7 - ($i & 7))) & 1);
                        ++$i;
                    }
                }
            }
        }
    }

    /** Essaie les 8 masques et garde celui qui se lit le mieux. */
    private function masquer(): array
    {
        $base = $this->points;
        $meilleur = null;
        for ($masque = 0; $masque < 8; ++$masque) {
            $this->points = $base;
            for ($y = 0; $y < $this->taille; ++$y) {
                for ($x = 0; $x < $this->taille; ++$x) {
                    $inverser = 0 === match ($masque) {
                        0 => ($x + $y) % 2,
                        1 => $y % 2,
                        2 => $x % 3,
                        3 => ($x + $y) % 3,
                        4 => (intdiv($x, 3) + intdiv($y, 2)) % 2,
                        5 => $x * $y % 2 + $x * $y % 3,
                        6 => ($x * $y % 2 + $x * $y % 3) % 2,
                        7 => (($x + $y) % 2 + $x * $y % 3) % 2,
                    };
                    if ($inverser && !$this->reserve[$y][$x]) {
                        $this->points[$y][$x] = !$this->points[$y][$x];
                    }
                }
            }
            $this->format($masque);
            $note = $this->penalite();
            if (null === $meilleur || $note < $meilleur[0]) {
                $meilleur = [$note, $this->points];
            }
        }

        return $meilleur[1];
    }

    private function penalite(): int
    {
        $lignes = array_map(static fn (array $l) => implode('', array_map('intval', $l)), $this->points);
        $colonnes = [];
        for ($x = 0; $x < $this->taille; ++$x) {
            $colonnes[] = implode('', array_map('intval', array_column($this->points, $x)));
        }
        $note = 0;
        foreach ([...$lignes, ...$colonnes] as $l) {
            preg_match_all('/0{5,}|1{5,}/', $l, $series);
            foreach ($series[0] as $s) {
                $note += \strlen($s) - 2;
            }
            $note += 40 * (substr_count($l, '10111010000') + substr_count($l, '00001011101'));
        }
        for ($y = 1; $y < $this->taille; ++$y) {
            for ($x = 1; $x < $this->taille; ++$x) {
                $c = $this->points[$y][$x];
                if ($c === $this->points[$y - 1][$x] && $c === $this->points[$y][$x - 1] && $c === $this->points[$y - 1][$x - 1]) {
                    $note += 3;
                }
            }
        }
        $noirs = substr_count(implode('', $lignes), '1');

        return $note + 10 * (int) (abs($noirs * 100 / ($this->taille ** 2) - 50) / 5);
    }
}
