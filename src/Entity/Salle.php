<?php

namespace App\Entity;

use App\Repository\SalleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une « salle » de la galerie (Océan, Minéral…) : ce que le brief appelle une collection.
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

    /** L'œuvre qui représente la salle dans sa niche. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Oeuvre $couverture = null;

    /** @var Collection<int, Oeuvre> */
    #[ORM\OneToMany(targetEntity: Oeuvre::class, mappedBy: 'salle')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $oeuvres;

    public function __construct(string $slug = '', string $nom = '')
    {
        $this->slug = $slug;
        $this->nom = $nom;
        $this->oeuvres = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }

    public function getSlug(): string { return $this->slug; }
    public function setSlug(string $slug): static { $this->slug = $slug; return $this; }

    public function getNom(): string { return $this->nom; }
    public function setNom(string $nom): static { $this->nom = $nom; return $this; }

    public function getAccroche(): string { return $this->accroche; }
    public function setAccroche(string $accroche): static { $this->accroche = $accroche; return $this; }

    public function getIntro(): string { return $this->intro; }
    public function setIntro(string $intro): static { $this->intro = $intro; return $this; }

    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): static { $this->position = $position; return $this; }

    public function getCouverture(): ?Oeuvre { return $this->couverture ?? $this->oeuvres->first() ?: null; }
    public function setCouverture(?Oeuvre $couverture): static { $this->couverture = $couverture; return $this; }

    /** @return Collection<int, Oeuvre> */
    public function getOeuvres(): Collection { return $this->oeuvres; }

    public function __toString(): string { return $this->nom; }
}
