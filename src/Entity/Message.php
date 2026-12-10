<?php

namespace App\Entity;

use App\Form\ContactType;
use App\Repository\MessageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Lettre reçue d'un visiteur (contact ou demande de commande), consultable dans les « Lettres de l'atelier ». */
#[ORM\Entity(repositoryClass: MessageRepository::class)]
class Message
{
    public const NOUVEAU = 'nouveau';
    public const EN_COURS = 'en_cours';
    public const TRAITE = 'traite';
    public const STATUTS = [self::NOUVEAU => 'Nouveau', self::EN_COURS => 'En cours', self::TRAITE => 'Traité'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Une des valeurs de ContactType::OBJETS. */
    #[ORM\Column(length: 20)]
    private string $objet;

    #[ORM\Column(length: 120)]
    private string $nom;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column(type: Types::TEXT)]
    private string $texte;

    /** Œuvre depuis laquelle la personne a écrit. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Oeuvre $oeuvre;

    /** Titre conservé au cas où l'œuvre serait supprimée plus tard. */
    #[ORM\Column(length: 160, nullable: true)]
    private ?string $oeuvreTitre;

    /** @var array<string, string> précisions d'une demande de commande (pièce, dimensions, budget…) */
    #[ORM\Column(type: Types::JSON)]
    private array $details;

    #[ORM\Column(length: 10)]
    private string $statut = self::NOUVEAU;

    #[ORM\Column]
    private \DateTimeImmutable $recuLe;

    /**
     * @param array<string, ?string> $details
     */
    public function __construct(string $objet, string $nom, string $email, string $texte, ?Oeuvre $oeuvre = null, array $details = [])
    {
        $this->objet = $objet;
        $this->nom = trim($nom);
        $this->email = trim($email);
        $this->texte = trim($texte);
        $this->oeuvre = $oeuvre;
        $this->oeuvreTitre = $oeuvre?->getTitre();
        $this->details = array_filter($details);
        $this->recuLe = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getObjet(): string { return $this->objet; }
    public function getObjetLibelle(): string { return (string) (array_search($this->objet, ContactType::OBJETS, true) ?: 'Message'); }
    public function getNom(): string { return $this->nom; }
    public function getEmail(): string { return $this->email; }
    public function getTexte(): string { return $this->texte; }
    public function getOeuvre(): ?Oeuvre { return $this->oeuvre; }
    public function getOeuvreTitre(): ?string { return $this->oeuvre?->getTitre() ?? $this->oeuvreTitre; }
    /** @return array<string, string> */
    public function getDetails(): array { return $this->details; }
    public function getStatut(): string { return $this->statut; }
    public function getStatutLibelle(): string { return self::STATUTS[$this->statut] ?? $this->statut; }
    public function getRecuLe(): \DateTimeImmutable { return $this->recuLe; }

    public function setStatut(string $statut): static
    {
        if (isset(self::STATUTS[$statut])) {
            $this->statut = $statut;
        }

        return $this;
    }
}
