<?php

namespace App\Repository;

use App\Entity\Salle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Salle> */
class SalleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Salle::class);
    }

    /** @return Salle[] les catégories principales, dans l'ordre de la visite */
    public function findOrdonnees(): array
    {
        return $this->findBy(['parent' => null], ['position' => 'ASC']);
    }

    /** @return Salle[] toutes les catégories : chaque principale suivie de ses sous-catégories */
    public function findTous(): array
    {
        $liste = [];
        foreach ($this->findOrdonnees() as $s) {
            $liste[] = $s;
            foreach ($s->getEnfants() as $e) {
                $liste[] = $e;
            }
        }

        return $liste;
    }

    public function prochainePosition(?Salle $parent): int
    {
        $qb = $this->createQueryBuilder('s')->select('MAX(s.position)');
        if ($parent) {
            $qb->where('s.parent = :p')->setParameter('p', $parent);
        } else {
            $qb->where('s.parent IS NULL');
        }
        $max = $qb->getQuery()->getSingleScalarResult();

        return null === $max ? 0 : (int) $max + 1;
    }

    /** Prépare (sans l'enregistrer) une nouvelle catégorie avec un identifiant d'adresse unique. */
    public function creer(string $nom, ?Salle $parent = null): Salle
    {
        $base = (string) (new \Symfony\Component\String\Slugger\AsciiSlugger('fr'))->slug($nom)->lower() ?: 'categorie';
        $slug = $base;
        for ($i = 2; $this->findOneBy(['slug' => $slug]); ++$i) {
            $slug = $base.'-'.$i;
        }

        return (new Salle($slug, $nom))->setParent($parent)->setPosition($this->prochainePosition($parent));
    }
}
