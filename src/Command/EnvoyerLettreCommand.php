<?php

namespace App\Command;

use App\Entity\AbonneLettre;
use App\Entity\Campagne;
use App\Service\Lettre;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:lettre:envoyer', description: 'Envoie le prochain lot des lettres en attente (tâche planifiée)')]
class EnvoyerLettreCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Lettre $lettre,
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.project_dir%/var')] private readonly string $dossier,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('max', null, InputOption::VALUE_REQUIRED, "Nombre d'e-mails par passage", '40');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // un seul envoi à la fois, sinon deux passages enverraient la lettre en double
        $verrou = fopen($this->dossier.'/lettre.lock', 'c');
        if (!$verrou || !flock($verrou, \LOCK_EX | \LOCK_NB)) {
            return Command::SUCCESS;
        }

        $reste = max(1, (int) $input->getOption('max'));
        foreach ($this->em->getRepository(Campagne::class)->findBy(['statut' => Campagne::EN_COURS], ['id' => 'ASC']) as $c) {
            $abonnes = $this->em->getRepository(AbonneLettre::class)->createQueryBuilder('a')
                ->where('a.confirme = true AND a.id > :curseur')->setParameter('curseur', $c->getCurseur())
                ->orderBy('a.id')->setMaxResults($reste)->getQuery()->getResult();
            foreach ($abonnes as $a) {
                try {
                    $this->lettre->envoyer($c, $a->getEmail(), $a);
                    $c->noter($a->getId(), true);
                } catch (\Throwable $e) {
                    $this->logger->error('Lettre non envoyée : '.$e->getMessage(), ['abonne' => $a->getId()]);
                    $c->noter($a->getId(), false);
                }
                $this->em->flush();
            }
            if (\count($abonnes) < $reste) {
                $c->terminer();
                $this->em->flush();
            }
            $reste -= \count($abonnes);
            if ($reste <= 0) {
                break;
            }
        }
        flock($verrou, \LOCK_UN);

        return Command::SUCCESS;
    }
}
