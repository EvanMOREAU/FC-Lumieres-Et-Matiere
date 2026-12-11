<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Une clé d'accès (passkey) enregistrée par un compte : empreinte, visage, code de l'appareil ou clé physique. */
#[ORM\Entity]
#[ORM\Table(name: 'passkey')]
class Passkey
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** Identifiant public de la clé, en base64url. */
    #[ORM\Column(length: 700, unique: true)]
    private string $identifiant;

    /** Clé publique (SubjectPublicKeyInfo DER) en base64. La clé privée ne quitte jamais l'appareil. */
    #[ORM\Column(type: 'text')]
    private string $clePublique;

    #[ORM\Column]
    private int $compteur = 0;

    #[ORM\Column(length: 80)]
    private string $nom;

    #[ORM\Column]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $utiliseLe = null;

    public function __construct(User $user, string $identifiant, string $clePublique, string $nom)
    {
        $this->user = $user;
        $this->identifiant = $identifiant;
        $this->clePublique = $clePublique;
        $this->nom = mb_substr(trim($nom) ?: 'Ma clé d\'accès', 0, 80);
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getIdentifiant(): string { return $this->identifiant; }
    public function getClePublique(): string { return $this->clePublique; }
    public function getCompteur(): int { return $this->compteur; }
    public function getNom(): string { return $this->nom; }
    public function getCreeLe(): \DateTimeImmutable { return $this->creeLe; }
    public function getUtiliseLe(): ?\DateTimeImmutable { return $this->utiliseLe; }

    public function utiliser(int $compteur): void
    {
        $this->compteur = $compteur;
        $this->utiliseLe = new \DateTimeImmutable();
    }
}
