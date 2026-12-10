<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Un administrateur du site (la propriétaire, ou la personne qui l'aide). */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'utilisateur')]
#[UniqueEntity('email', message: 'Cette adresse e-mail est déjà utilisée.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private string $email = '';

    #[ORM\Column(length: 120)]
    private string $nom = '';

    /** @var string[] */
    #[ORM\Column(type: 'json')]
    private array $roles = ['ROLE_ADMIN'];

    #[ORM\Column]
    private string $password = '';

    /** Clé de la double authentification, chiffrée (voir App\Security\Totp). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $totpCle = null;

    #[ORM\Column(nullable: true)]
    private ?int $totpDernierPas = null;

    /** @var string[]|null empreintes des codes de secours restants */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $codesSecours = null;

    /** @var string[]|null empreintes des dernières adresses IP de connexion */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $ipsConnues = null;

    /** Retient l'adresse et dit si elle est nouvelle pour ce compte. */
    public function noterIp(string $ip): bool
    {
        $empreinte = hash('sha256', $ip);
        $connues = $this->ipsConnues ?? [];
        $nouvelle = !\in_array($empreinte, $connues, true);
        $this->ipsConnues = \array_slice(array_values(array_unique([$empreinte, ...$connues])), 0, 10);

        return $nouvelle;
    }

    public function getTotpCle(): ?string { return $this->totpCle; }
    public function getTotpDernierPas(): ?int { return $this->totpDernierPas; }
    public function setTotpDernierPas(?int $pas): static { $this->totpDernierPas = $pas; return $this; }

    /** @param string[] $empreintes */
    public function activerTotp(string $cleChiffree, array $empreintes, int $pas): static
    {
        [$this->totpCle, $this->codesSecours, $this->totpDernierPas] = [$cleChiffree, $empreintes, $pas];

        return $this;
    }

    public function desactiverTotp(): static
    {
        [$this->totpCle, $this->codesSecours, $this->totpDernierPas] = [null, null, null];

        return $this;
    }

    public function nombreCodesSecours(): int { return \count($this->codesSecours ?? []); }

    /** Un code de secours ne sert qu'une fois. */
    public function utiliserCodeSecours(string $code): bool
    {
        $empreinte = hash('sha256', strtolower(preg_replace('/[^a-z0-9]/i', '', $code) ?? ''));
        $i = array_search($empreinte, $this->codesSecours ?? [], true);
        if (false === $i) {
            return false;
        }
        array_splice($this->codesSecours, $i, 1);

        return true;
    }

    public function getId(): ?int { return $this->id; }

    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): static { $this->email = mb_strtolower(trim($email)); return $this; }

    public function getNom(): string { return $this->nom; }
    public function setNom(string $nom): static { $this->nom = $nom; return $this; }

    public function getUserIdentifier(): string { return $this->email; }

    public function getRoles(): array { return array_unique([...$this->roles, 'ROLE_USER']); }
    /** @param string[] $roles */
    public function setRoles(array $roles): static { $this->roles = $roles; return $this; }

    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): static { $this->password = $password; return $this; }

    public function eraseCredentials(): void
    {
    }
}
