<?php

namespace App\Entity;

use App\Repository\SalleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une catégorie de la galerie (Océan, Minéral, Ciels & Horizons…) : une « salle » d'œuvres.
 * Une catégorie peut avoir des sous-catégories (un seul niveau).
 */
#[ORM\Entity(repositoryClass: SalleRepository::class)]
class Salle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 60, unique: true)]
    private string $slug;

    #[ORM\Column(length: 120)]
    private string $nom;

    #[ORM\Column(length: 255)]
    private string $accroche = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $intro = '';

    #[ORM\Column]
    private int $position = 0;

    /** Slug de l'œuvre qui sert de couverture à la salle (tuile en arche). */
    #[ORM\Column(length: 80, nullable: true)]
    private ?string $couverture = null;

    /** Catégorie parente, pour une sous-catégorie. */
    #[ORM\ManyToOne(inversedBy: 'enfants')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Salle $parent = null;

    /** @var Collection<int, Salle> */
    #[ORM\OneToMany(targetEntity: Salle::class, mappedBy: 'parent')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $enfants;

    /** @var Collection<int, Oeuvre> */
    #[ORM\OneToMany(targetEntity: Oeuvre::class, mappedBy: 'salle')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $oeuvres;

    public function __construct(string $slug = '', string $nom = '')
    {
        $this->slug = $slug;
        $this->nom = $nom;
        $this->oeuvres = new ArrayCollection();
        $this->enfants = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }

    public function getSlug(): string { return $this->slug; }
    public function setSlug(?string $slug): static { $this->slug = $slug ?? '';  return $this; }

    public function getNom(): string { return $this->nom; }
    public function setNom(?string $nom): static { $this->nom = $nom ?? '';  return $this; }

    public function getAccroche(): string { return $this->accroche; }
    public function setAccroche(?string $accroche): static { $this->accroche = $accroche ?? '';  return $this; }

    public function getIntro(): string { return $this->intro; }
    public function setIntro(?string $intro): static { $this->intro = $intro ?? '';  return $this; }

    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): static { $this->position = $position; return $this; }

    public function getCouverture(): ?string { return $this->couverture; }
    public function setCouverture(?string $couverture): static { $this->couverture = $couverture; return $this; }

    /** @return Collection<int, Oeuvre> */
    public function getOeuvres(): Collection { return $this->oeuvres; }

    /** Nombre d'œuvres, sous-catégories comprises. */
    public function compterOeuvres(): int
    {
        $n = $this->oeuvres->count();
        foreach ($this->enfants as $e) {
            $n += $e->compterOeuvres();
        }

        return $n;
    }

    public function getParent(): ?Salle { return $this->parent; }
    public function setParent(?Salle $parent): static { $this->parent = $parent; return $this; }

    /** @return Collection<int, Salle> */
    public function getEnfants(): Collection { return $this->enfants; }
    public function aDesEnfants(): bool { return !$this->enfants->isEmpty(); }

    /** La catégorie de premier niveau (elle-même, ou sa parente). */
    public function getRacine(): Salle { return $this->parent ?? $this; }

    /** Slugs de la catégorie et de sa parente : sert au filtre de la galerie. */
    public function getSlugs(): string { return trim($this->slug.' '.($this->parent?->getSlug() ?? '')); }

    /** Palette du visuel d'exemple (tant qu'il n'y a pas de photographie). */
    public function getPalette(): string
    {
        $slug = $this->getRacine()->getSlug();
        $palettes = ['ocean', 'mineral', 'ciels', 'baleines', 'celtes', 'huile'];

        return \in_array($slug, $palettes, true) ? $slug : $palettes[crc32($slug) % \count($palettes)];
    }

    public function __toString(): string { return $this->nom; }
}
