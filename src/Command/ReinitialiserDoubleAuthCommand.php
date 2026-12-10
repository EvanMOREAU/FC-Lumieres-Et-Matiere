<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:admin:reinitialiser-2fa', description: 'Téléphone et codes de secours perdus : retire la double authentification')]
class ReinitialiserDoubleAuthCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Adresse e-mail du compte');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => mb_strtolower(trim($input->getArgument('email')))]);
        if (!$user) {
            $io->error('Compte introuvable.');

            return Command::FAILURE;
        }
        $user->desactiverTotp();
        $this->em->flush();
        $io->success('La double authentification sera redemandée à la prochaine connexion.');

        return Command::SUCCESS;
    }
}
