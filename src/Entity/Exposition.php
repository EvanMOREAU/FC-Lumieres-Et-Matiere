<?php

namespace App\Entity;

use App\Repository\ExpositionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ExpositionRepository::class)]
class Exposition
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public const TYPES = [
        'exposition' => 'Exposition',
        'salon' => 'Salon ou foire',
        'portes-ouvertes' => "Portes ouvertes de l'atelier",
        'rendez-vous' => 'Rendez-vous, atelier ou démonstration',
    ];

    #[ORM\Column(length: 30)]
    private string $type = 'exposition';

    #[ORM\Column(length: 160)]
    private string $titre;

    #[ORM\Column(length: 255)]
    private string $lieu = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $debut;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $fin;

    #[ORM\Column(type: Types::TEXT)]
    private string $note = '';

    /** @var Collection<int, PhotoEvenement> */
    #[ORM\OneToMany(targetEntity: PhotoEvenement::class, mappedBy: 'exposition', cascade: ['remove'])]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $photos;

    public function __construct(string $titre, \DateTimeImmutable $debut, ?\DateTimeImmutable $fin = null)
    {
        $this->titre = $titre;
        $this->debut = $debut;
        $this->fin = $fin ?? $debut;
        $this->photos = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }

    public function getType(): string { return $this->type; }
    public function setType(?string $type): static { $this->type = $type ?? '';  return $this; }

    public function getTitre(): string { return $this->titre; }
    public function setTitre(?string $titre): static { $this->titre = $titre ?? '';  return $this; }

    public function getLieu(): string { return $this->lieu; }
    public function setLieu(?string $lieu): static { $this->lieu = $lieu ?? '';  return $this; }

    public function getDebut(): \DateTimeImmutable { return $this->debut; }
    public function setDebut(?\DateTimeImmutable $debut): static { $this->debut = $debut ?? $this->debut; return $this; }

    public function getFin(): \DateTimeImmutable { return $this->fin; }
    public function setFin(?\DateTimeImmutable $fin): static { $this->fin = $fin ?? $this->debut; return $this; }

    public function getNote(): string { return $this->note; }
    public function setNote(?string $note): static { $this->note = $note ?? '';  return $this; }

    /** @return Collection<int, PhotoEvenement> */
    public function getPhotos(): Collection { return $this->photos; }
    /** Place occupée par les photos, en octets. */
    public function getPoidsPhotos(): int { return array_sum($this->photos->map(static fn (PhotoEvenement $p) => $p->getPoids())->toArray()); }

    public function surUnJour(): bool { return $this->debut->format('Y-m-d') === $this->fin->format('Y-m-d'); }
    public function memeMois(): bool { return $this->debut->format('Y-m') === $this->fin->format('Y-m'); }
}
