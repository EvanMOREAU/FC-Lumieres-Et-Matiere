<?php

namespace App\Entity;

use App\Enum\StatutOeuvre;
use App\Repository\OeuvreRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une œuvre originale, pièce unique.
 *
 * Photos : tant qu'une vue manque, un visuel génératif (déterminé par `seed` et la salle)
 * sert de remplaçant et est signalé comme tel à l'écran.
 */
#[ORM\Entity(repositoryClass: OeuvreRepository::class)]
class Oeuvre
{
    public const FORME_RECT = 'rect';
    public const FORME_ROND = 'rond';

    /**
     * Vues photographiques acceptées dans $photos.
     * ensemble = vue de face, detail = gros plan de matière, situation = l'œuvre dans un intérieur ;
     * aube, midi, crepuscule = la même œuvre photographiée à trois heures.
     */
    public const VUES = ['ensemble', 'detail', 'situation', 'aube', 'midi', 'crepuscule'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80, unique: true)]
    private string $slug;

    #[ORM\Column(length: 160)]
    private string $titre;

    #[ORM\ManyToOne(inversedBy: 'oeuvres')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Salle $salle = null;

    #[ORM\Column(nullable: true)]
    private ?int $annee = null;

    #[ORM\Column(length: 20, enumType: StatutOeuvre::class)]
    private StatutOeuvre $statut = StatutOeuvre::Disponible;

    /** Prix en euros, affiché seulement si l'œuvre est disponible. */
    #[ORM\Column(nullable: true)]
    private ?int $prix = null;

    /** Dimensions en centimètres (largeur = diamètre pour une œuvre ronde). */
    #[ORM\Column]
    private float $largeur = 60;

    #[ORM\Column]
    private float $hauteur = 60;

    #[ORM\Column(nullable: true)]
    private ?float $epaisseur = null;

    #[ORM\Column(length: 10)]
    private string $forme = self::FORME_RECT;

    #[ORM\Column(length: 255)]
    private string $technique = '';

    #[ORM\Column(length: 255)]
    private string $support = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $histoire = '';

    /** Pensée poétique ; les retours à la ligne sont conservés. */
    #[ORM\Column(type: Types::TEXT)]
    private string $pensee = '';

    /**
     * Chemins publics des photographies, par vue (voir self::VUES).
     *
     * @var array<string, string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $photos = [];

    /** Graine du visuel génératif de remplacement. */
    #[ORM\Column]
    private int $seed = 1;

    #[ORM\Column]
    private int $position = 0;

    /** Œuvre phare du seuil de la page d'accueil (une seule à la fois). */
    #[ORM\Column(options: ['default' => false])]
    private bool $phare = false;

    /** Présentée dans « Œuvres choisies » sur la page d'accueil. */
    #[ORM\Column(options: ['default' => false])]
    private bool $accueil = false;

    // Parcours en collection privée
    #[ORM\Column(nullable: true)]
    private ?int $parcoursAnnee = null;

    #[ORM\Column(length: 160, nullable: true)]
    private ?string $parcoursLieu = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $parcoursMot = null;

    /**
     * Certificat d'authenticité : détails choisis dans la photo et textes du document.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $certificat = null;

    public function __construct(string $slug = '', string $titre = '')
    {
        $this->slug = $slug;
        $this->titre = $titre;
    }

    public function getId(): ?int { return $this->id; }

    public function getSlug(): string { return $this->slug; }
    public function setSlug(?string $slug): static { $this->slug = $slug ?? '';  return $this; }

    public function getTitre(): string { return $this->titre; }
    public function setTitre(?string $titre): static { $this->titre = $titre ?? '';  return $this; }

    public function getSalle(): ?Salle { return $this->salle; }
    public function setSalle(?Salle $salle): static { $this->salle = $salle; return $this; }

    public function getAnnee(): ?int { return $this->annee; }
    public function setAnnee(?int $annee): static { $this->annee = $annee; return $this; }

    public function getStatut(): StatutOeuvre { return $this->statut; }
    public function setStatut(StatutOeuvre $statut): static { $this->statut = $statut; return $this; }
    public function estDisponible(): bool { return StatutOeuvre::Disponible === $this->statut; }

    public function getPrix(): ?int { return $this->prix; }
    public function setPrix(?int $prix): static { $this->prix = $prix; return $this; }

    public function getLargeur(): float { return $this->largeur; }
    public function getHauteur(): float { return $this->hauteur; }
    public function getEpaisseur(): ?float { return $this->epaisseur; }

    public function setLargeur(?float $v): static { $this->largeur = $v ?? 60; return $this; }
    public function setHauteur(?float $v): static { $this->hauteur = $v ?? 60; return $this; }
    public function setEpaisseur(?float $v): static { $this->epaisseur = $v; return $this; }

    public function setDimensions(float $largeur, float $hauteur, ?float $epaisseur = null): static
    {
        $this->largeur = $largeur;
        $this->hauteur = $hauteur;
        $this->epaisseur = $epaisseur;

        return $this;
    }

    /** Proportions de l'œuvre (largeur / hauteur). */
    public function getRatio(): float { return $this->largeur / $this->hauteur; }

    public function getForme(): string { return $this->forme; }
    public function setForme(?string $forme): static { $this->forme = $forme ?? '';  return $this; }
    public function estRonde(): bool { return self::FORME_ROND === $this->forme; }

    public function getTechnique(): string { return $this->technique; }
    public function setTechnique(?string $technique): static { $this->technique = $technique ?? '';  return $this; }

    public function getSupport(): string { return $this->support; }
    public function setSupport(?string $support): static { $this->support = $support ?? '';  return $this; }

    public function getHistoire(): string { return $this->histoire; }
    public function setHistoire(?string $histoire): static { $this->histoire = $histoire ?? '';  return $this; }

    public function getPensee(): string { return $this->pensee; }
    public function setPensee(?string $pensee): static { $this->pensee = $pensee ?? '';  return $this; }

    /** @return array<string, string> */
    public function getPhotos(): array { return $this->photos; }
    /** @param array<string, string> $photos */
    public function setPhotos(array $photos): static { $this->photos = array_intersect_key($photos, array_flip(self::VUES)); return $this; }
    public function getPhoto(string $vue): ?string { return $this->photos[$vue] ?? null; }

    /** Les trois heures ne remplacent la simulation qu'avec trois vraies photographies. */
    public function aLesTroisLumieres(): bool { return isset($this->photos['aube'], $this->photos['midi'], $this->photos['crepuscule']); }

    public function getSeed(): int { return $this->seed; }
    public function setSeed(int $seed): static { $this->seed = $seed; return $this; }

    public function isPhare(): bool { return $this->phare; }
    public function setPhare(bool $phare): static { $this->phare = $phare; return $this; }
    public function isAccueil(): bool { return $this->accueil; }
    public function setAccueil(bool $accueil): static { $this->accueil = $accueil; return $this; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): static { $this->position = $position; return $this; }

    public function getParcoursAnnee(): ?int { return $this->parcoursAnnee; }
    public function setParcoursAnnee(?int $annee): static { $this->parcoursAnnee = $annee; return $this; }

    public function getParcoursLieu(): ?string { return $this->parcoursLieu; }
    public function setParcoursLieu(?string $lieu): static { $this->parcoursLieu = $lieu; return $this; }

    public function getParcoursMot(): ?string { return $this->parcoursMot; }
    public function setParcoursMot(?string $mot): static { $this->parcoursMot = $mot; return $this; }

    /** @return array<string, mixed>|null */
    public function getCertificat(): ?array { return $this->certificat; }
    /** @param array<string, mixed>|null $certificat */
    public function setCertificat(?array $certificat): static { $this->certificat = $certificat; return $this; }

    public function __toString(): string { return $this->titre; }
}
