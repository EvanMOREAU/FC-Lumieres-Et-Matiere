<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Photo d'un événement (salon, exposition…), très compressée : voir Televersement::enregistrerAlbum(). */
#[ORM\Entity]
class PhotoEvenement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'photos')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Exposition $exposition,
        #[ORM\Column(length: 255)]
        private string $chemin,
        #[ORM\Column]
        private int $largeur,
        #[ORM\Column]
        private int $hauteur,
        /** en octets */
        #[ORM\Column]
        private int $poids,
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getExposition(): Exposition { return $this->exposition; }
    public function getChemin(): string { return $this->chemin; }
    public function getLargeur(): int { return $this->largeur; }
    public function getHauteur(): int { return $this->hauteur; }
    public function getPoids(): int { return $this->poids; }
}
