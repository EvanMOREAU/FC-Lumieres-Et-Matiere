<?php

namespace App\Repository;

use App\Entity\Message;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Message> */
class MessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Message::class);
    }

    /** @return Message[] les plus récentes d'abord */
    public function findRecents(?string $statut = null): array
    {
        return $this->findBy($statut ? ['statut' => $statut] : [], ['recuLe' => 'DESC', 'id' => 'DESC']);
    }

    public function compterNouveaux(): int
    {
        return $this->count(['statut' => Message::NOUVEAU]);
    }
}
