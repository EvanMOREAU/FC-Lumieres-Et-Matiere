<?php

namespace App\Repository;

use App\Entity\Exposition;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Exposition> */
class ExpositionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Exposition::class);
    }

    /** @return Exposition[] expositions en cours ou à venir */
    public function findAVenir(): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.fin >= :aujourdhui')->setParameter('aujourdhui', new \DateTimeImmutable('today'), 'date_immutable')
            ->orderBy('e.debut', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return Exposition[] expositions passées, la plus récente d'abord */
    public function findPassees(): array
    {
        return $this->createQueryBuilder('e')
            ->where('e.fin < :aujourdhui')->setParameter('aujourdhui', new \DateTimeImmutable('today'), 'date_immutable')
            ->orderBy('e.debut', 'DESC')
            ->getQuery()->getResult();
    }

    /** @return Exposition[] événements qui ont des photos, le plus récent d'abord */
    public function findAvecPhotos(): array
    {
        return $this->createQueryBuilder('e')
            ->innerJoin('e.photos', 'p')->addSelect('p')
            ->orderBy('e.debut', 'DESC')->addOrderBy('p.id', 'ASC')
            ->getQuery()->getResult();
    }

    public function findProchaine(): ?Exposition
    {
        return $this->findAVenir()[0] ?? null;
    }
}
