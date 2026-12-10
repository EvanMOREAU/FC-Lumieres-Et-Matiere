<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Le rôle développeur ne se donne qu'ici, sur le serveur : aucune page du site ne permet de se l'attribuer. */
#[AsCommand(name: 'app:admin:developpeur', description: 'Donne (ou retire) le rôle développeur à un compte')]
class RoleDeveloppeurCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'Adresse e-mail du compte')
            ->addOption('retirer', null, InputOption::VALUE_NONE, 'Retire le rôle');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => mb_strtolower(trim($input->getArgument('email')))]);
        if (!$user) {
            $io->error('Compte introuvable.');

            return Command::FAILURE;
        }
        $user->setRoles($input->getOption('retirer') ? ['ROLE_ADMIN'] : ['ROLE_ADMIN', 'ROLE_DEVELOPPEUR']);
        $this->em->flush();
        $io->success($input->getOption('retirer') ? 'Rôle développeur retiré.' : 'Ce compte est maintenant développeur. Reconnectez-vous.');

        return Command::SUCCESS;
    }
}
