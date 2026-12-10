<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Côté site du déploiement : il ne lance aucune commande. Il dépose une demande (un fichier vide)
 * que bin/deployer.sh, exécuté à part par une tâche planifiée, vient lire. Il lit ensuite son compte rendu.
 */
class Deploiement
{
    public function __construct(#[Autowire('%env(resolve:DEPLOIEMENT_DOSSIER)%')] private readonly string $dossier)
    {
    }

    /** La tâche planifiée est-elle installée et vivante ? (elle passe chaque minute) */
    public function vu(): ?\DateTimeImmutable
    {
        $fichier = $this->dossier.'/etat/vu';

        return is_file($fichier) ? new \DateTimeImmutable('@'.filemtime($fichier)) : null;
    }

    public function actif(): bool
    {
        return null !== ($vu = $this->vu()) && time() - $vu->getTimestamp() < 300;
    }

    /** « jamais », « en_cours », « ok » ou « echec ». */
    public function etat(): string
    {
        $etat = trim($this->lire('etat/etat'));

        return \in_array($etat, ['en_cours', 'ok', 'echec'], true) ? $etat : 'jamais';
    }

    public function versionEnLigne(): string
    {
        return trim($this->lire('etat/en-ligne'));
    }

    /** @return string[] versions présentes sur GitHub et pas encore en ligne */
    public function nouveautes(): array
    {
        return array_values(array_filter(explode("\n", trim($this->lire('etat/nouveautes')))));
    }

    public function journal(): string
    {
        return implode("\n", \array_slice(explode("\n", rtrim($this->lire('etat/journal.log'))), -80));
    }

    public function demandeEnAttente(): bool
    {
        return is_file($this->dossier.'/demandes/maintenant');
    }

    public function automatique(): bool
    {
        return is_file($this->dossier.'/demandes/automatique');
    }

    public function demander(): void
    {
        $this->poser('maintenant');
    }

    public function reglerAutomatique(bool $oui): void
    {
        if ($oui) {
            $this->poser('automatique');
        } elseif ($this->automatique()) {
            unlink($this->dossier.'/demandes/automatique');
        }
    }

    private function poser(string $nom): void
    {
        if (!@touch($this->dossier.'/demandes/'.$nom)) {
            throw new \RuntimeException("Le dossier des demandes n'est pas accessible : le déploiement n'est pas installé sur ce serveur.");
        }
    }

    private function lire(string $chemin): string
    {
        $fichier = $this->dossier.'/'.$chemin;

        return is_file($fichier) ? (string) file_get_contents($fichier) : '';
    }
}
