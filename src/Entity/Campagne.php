<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Une lettre d'information : brouillon, puis envoyée par petits lots. */
#[ORM\Entity]
class Campagne
{
    public const BROUILLON = 'brouillon';
    public const EN_COURS = 'envoi';
    public const ENVOYEE = 'envoyee';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'Donnez un objet à votre lettre.')]
    #[Assert\Length(max: 150)]
    private string $sujet = '';

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'Écrivez votre lettre.')]
    #[Assert\Length(max: 20000)]
    private string $texte = '';

    #[ORM\Column(length: 12)]
    private string $statut = self::BROUILLON;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    /** Identifiant du dernier inscrit traité : un envoi interrompu reprend sans doublon. */
    #[ORM\Column]
    private int $curseur = 0;

    #[ORM\Column]
    private int $envoyes = 0;

    #[ORM\Column]
    private int $echecs = 0;

    public function __construct()
    {
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getSujet(): string { return $this->sujet; }
    public function setSujet(?string $s): static { $this->sujet = trim((string) $s); return $this; }
    public function getTexte(): string { return $this->texte; }
    public function setTexte(?string $t): static { $this->texte = trim((string) $t); return $this; }
    public function getStatut(): string { return $this->statut; }
    public function getCreeLe(): \DateTimeImmutable { return $this->creeLe; }
    public function getCurseur(): int { return $this->curseur; }
    public function getEnvoyes(): int { return $this->envoyes; }
    public function getEchecs(): int { return $this->echecs; }

    public function lancer(): void { $this->statut = self::EN_COURS; }
    public function terminer(): void { $this->statut = self::ENVOYEE; }

    public function noter(int $abonne, bool $reussi): void
    {
        $this->curseur = $abonne;
        $reussi ? ++$this->envoyes : ++$this->echecs;
    }
}
