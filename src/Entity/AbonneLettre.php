<?php

namespace App\Entity;

use App\Repository\AbonneLettreRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Inscrit à la lettre de l'atelier. */
#[ORM\Entity(repositoryClass: AbonneLettreRepository::class)]
#[UniqueEntity('email', message: 'Cette adresse est déjà inscrite.')]
class AbonneLettre
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank(message: 'Indiquez votre adresse e-mail.')]
    #[Assert\Email(message: 'Cette adresse e-mail ne semble pas valide.')]
    private string $email;

    #[ORM\Column]
    private \DateTimeImmutable $inscritLe;

    public function __construct(string $email)
    {
        $this->email = mb_strtolower(trim($email));
        $this->inscritLe = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEmail(): string { return $this->email; }
    public function getInscritLe(): \DateTimeImmutable { return $this->inscritLe; }
}
