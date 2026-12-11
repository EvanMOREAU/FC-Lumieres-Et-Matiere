<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Côté site des sauvegardes. Comme pour le déploiement, il ne lance aucune commande :
 * il écrit les réglages et des demandes que bin/sauvegarder.sh (lancé par bin/deployer.sh) vient lire,
 * et il lit les fichiers que le script a produits.
 */
class Sauvegardes
{
    /** Fréquences proposées, en heures (0 = jamais). */
    public const FREQUENCES = [
        0 => 'Désactivée',
        6 => 'Toutes les 6 heures',
        12 => 'Toutes les 12 heures',
        24 => 'Chaque jour',
        72 => 'Tous les 3 jours',
        168 => 'Chaque semaine',
        720 => 'Chaque mois',
    ];
    public const GARDE_MAX = 60;
    private const DEFAUTS = ['base_frequence_h' => 24, 'base_garde' => 7, 'site_frequence_h' => 168, 'site_garde' => 4];
    private const MOTIF = '/^(base|site)-(auto|manuelle|maj)-\d{8}-\d{6}\.(db\.gz|tgz)$/';

    public function __construct(#[Autowire('%env(resolve:DEPLOIEMENT_DOSSIER)%')] private readonly string $dossier)
    {
    }

    /** @return array{base_frequence_h:int, base_garde:int, site_frequence_h:int, site_garde:int} */
    public function reglages(): array
    {
        $valeurs = self::DEFAUTS;
        $fichier = $this->dossier.'/demandes/sauvegardes.conf';
        if (is_file($fichier)) {
            foreach (explode("\n", (string) file_get_contents($fichier)) as $ligne) {
                if (preg_match('/^(\w+)=(\d{1,4})$/', trim($ligne), $m) && isset($valeurs[$m[1]])) {
                    $valeurs[$m[1]] = (int) $m[2];
                }
            }
        }

        return $valeurs;
    }

    /** @param array<string, mixed> $nouveaux */
    public function enregistrer(array $nouveaux): void
    {
        $valeurs = [];
        foreach (['base', 'site'] as $type) {
            $frequence = (int) ($nouveaux[$type.'_frequence_h'] ?? 0);
            $valeurs[$type.'_frequence_h'] = \array_key_exists($frequence, self::FREQUENCES) ? $frequence : self::DEFAUTS[$type.'_frequence_h'];
            $valeurs[$type.'_garde'] = max(1, min(self::GARDE_MAX, (int) ($nouveaux[$type.'_garde'] ?? 1)));
        }
        $texte = '';
        foreach ($valeurs as $cle => $valeur) {
            $texte .= $cle.'='.$valeur."\n";
        }
        $fichier = $this->dossier.'/demandes/sauvegardes.conf';
        if (false === @file_put_contents($fichier, $texte)) {
            throw new \RuntimeException("Le dossier des demandes n'est pas accessible : le déploiement n'est pas installé sur ce serveur.");
        }
        @chmod($fichier, 0664);
    }

    /** Demande une sauvegarde tout de suite : elle est faite dans la minute. */
    public function demander(string $type): void
    {
        if (!\in_array($type, ['base', 'site'], true)) {
            throw new \InvalidArgumentException('Type de sauvegarde inconnu.');
        }
        if (!@touch($this->dossier.'/demandes/sauvegarde-'.$type)) {
            throw new \RuntimeException("Le dossier des demandes n'est pas accessible : le déploiement n'est pas installé sur ce serveur.");
        }
    }

    public function demandeEnAttente(string $type): bool
    {
        return is_file($this->dossier.'/demandes/sauvegarde-'.$type);
    }

    /** @return list<array{nom:string, type:string, origine:string, taille:int, date:\DateTimeImmutable}> de la plus récente à la plus ancienne */
    public function liste(): array
    {
        $liste = [];
        foreach (glob($this->dossier.'/sauvegardes/*') ?: [] as $chemin) {
            $nom = basename($chemin);
            if (is_file($chemin) && preg_match(self::MOTIF, $nom, $m)) {
                $liste[] = ['nom' => $nom, 'type' => $m[1], 'origine' => $m[2], 'taille' => (int) filesize($chemin), 'date' => new \DateTimeImmutable('@'.filemtime($chemin))];
            }
        }
        usort($liste, static fn (array $a, array $b) => $b['date'] <=> $a['date']);

        return $liste;
    }

    /** Chemin d'une sauvegarde existante, ou null : le nom vient du navigateur, il n'est jamais utilisé tel quel. */
    public function chemin(string $nom): ?string
    {
        foreach ($this->liste() as $s) {
            if ($s['nom'] === $nom) {
                return $this->dossier.'/sauvegardes/'.$s['nom'];
            }
        }

        return null;
    }

    public function journal(): string
    {
        $fichier = $this->dossier.'/etat/sauvegardes.log';

        return is_file($fichier) ? implode("\n", \array_slice(explode("\n", rtrim((string) file_get_contents($fichier))), -25)) : '';
    }

    public function installe(): bool
    {
        return is_dir($this->dossier.'/demandes');
    }
}
