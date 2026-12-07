<?php

namespace App\Repository;

use App\Entity\Oeuvre;
use App\Enum\StatutOeuvre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Oeuvre> */
class OeuvreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Oeuvre::class);
    }

    /** @return Oeuvre[] toutes les œuvres, dans l'ordre du catalogue */
    public function findOrdonnees(): array
    {
        return $this->createQueryBuilder('o')
            ->join('o.salle', 's')->addSelect('s')
            ->orderBy('o.position', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return Oeuvre[] ordre d'accrochage de la galerie : disponibles, puis commandes, puis vendues ; les plus récentes d'abord */
    public function findPourGalerie(): array
    {
        $oeuvres = $this->findOrdonnees();
        usort($oeuvres, static fn (Oeuvre $a, Oeuvre $b) => [$a->getStatut()->ordre(), $b->getAnnee()] <=> [$b->getStatut()->ordre(), $a->getAnnee()]);

        return $oeuvres;
    }

    /** @return Oeuvre[] */
    public function findParStatut(StatutOeuvre ...$statuts): array
    {
        return $this->createQueryBuilder('o')
            ->join('o.salle', 's')->addSelect('s')
            ->where('o.statut IN (:statuts)')->setParameter('statuts', array_map(static fn ($s) => $s->value, $statuts))
            ->orderBy('o.position', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return Oeuvre[] œuvres en collection privée ou sur commande, par année d'acquisition décroissante */
    public function findParcours(): array
    {
        $oeuvres = $this->findParStatut(StatutOeuvre::Vendue, StatutOeuvre::Commande);
        usort($oeuvres, static fn (Oeuvre $a, Oeuvre $b) => ($b->getParcoursAnnee() ?? $b->getAnnee()) <=> ($a->getParcoursAnnee() ?? $a->getAnnee()));

        return $oeuvres;
    }

    public function findPhare(): ?Oeuvre
    {
        return $this->findOneBy(['phare' => true], ['position' => 'ASC']);
    }

    /** @return Oeuvre[] */
    public function findChoisies(int $max = 4): array
    {
        return $this->findBy(['choisie' => true], ['position' => 'ASC'], $max);
    }

    /** @return Oeuvre[] œuvres de la même salle, complétées par des œuvres disponibles d'autres salles */
    public function findVoisines(Oeuvre $oeuvre, int $max = 3): array
    {
        $toutes = $this->findOrdonnees();
        $memes = array_filter($toutes, static fn (Oeuvre $o) => $o->getSalle() === $oeuvre->getSalle() && $o !== $oeuvre);
        $autres = array_filter($toutes, static fn (Oeuvre $o) => $o->getSalle() !== $oeuvre->getSalle() && $o->estDisponible());

        return \array_slice([...array_values($memes), ...array_values($autres)], 0, $max);
    }

    /** @return array{0: Oeuvre, 1: Oeuvre} l'œuvre précédente et la suivante, en boucle */
    public function findPrecedenteEtSuivante(Oeuvre $oeuvre): array
    {
        $toutes = $this->findOrdonnees();
        $n = \count($toutes);
        $i = (int) array_search($oeuvre, $toutes, true);

        return [$toutes[($i - 1 + $n) % $n], $toutes[($i + 1) % $n]];
    }

    public function compterParStatut(StatutOeuvre $statut, bool $inverse = false): int
    {
        return (int) $this->createQueryBuilder('o')->select('COUNT(o.id)')
            ->where($inverse ? 'o.statut != :s' : 'o.statut = :s')->setParameter('s', $statut->value)
            ->getQuery()->getSingleScalarResult();
    }

}
