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

    /** @return Salle[] */
    public function findOrdonnees(): array
    {
        return $this->createQueryBuilder('s')
            ->leftJoin('s.oeuvres', 'o')->addSelect('o')
            ->leftJoin('s.couverture', 'c')->addSelect('c')
            ->orderBy('s.position', 'ASC')
            ->getQuery()->getResult();
    }
}
