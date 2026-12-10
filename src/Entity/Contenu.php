<?php

namespace App\Entity;

use App\Repository\ContenuRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un morceau de contenu modifiable depuis l'éditeur visuel : un texte (HTML limité) ou le chemin d'une image.
 * Tant qu'aucune valeur n'est enregistrée, le site affiche le texte d'origine écrit dans le gabarit.
 */
#[ORM\Entity(repositoryClass: ContenuRepository::class)]
class Contenu
{
    #[ORM\Id]
    #[ORM\Column(length: 120)]
    private string $cle;

    #[ORM\Column(type: Types::TEXT)]
    private string $valeur = '';

    #[ORM\Column]
    private \DateTimeImmutable $modifieLe;

    public function __construct(string $cle, string $valeur = '')
    {
        $this->cle = $cle;
        $this->valeur = $valeur;
        $this->modifieLe = new \DateTimeImmutable();
    }

    public function getCle(): string { return $this->cle; }

    public function getValeur(): string { return $this->valeur; }
    public function setValeur(string $valeur): static
    {
        $this->valeur = $valeur;
        $this->modifieLe = new \DateTimeImmutable();

        return $this;
    }

    public function getModifieLe(): \DateTimeImmutable { return $this->modifieLe; }
}
