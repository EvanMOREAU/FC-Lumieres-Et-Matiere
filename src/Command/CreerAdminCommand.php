<?php

namespace App\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:admin:creer', description: "Crée (ou met à jour) un compte d'administration")]
class CreerAdminCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly UserPasswordHasherInterface $hasher)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, "Adresse e-mail (identifiant de connexion)")
            ->addArgument('nom', InputArgument::OPTIONAL, 'Prénom ou nom affiché', 'Administratrice');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim($input->getArgument('email')));
        if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $io->error('Adresse e-mail invalide.');

            return Command::FAILURE;
        }

        $question = (new Question('Mot de passe (14 caractères minimum)'))->setHidden(true);
        $mdp = (string) $io->askQuestion($question);
        if (mb_strlen($mdp) < 14) {
            $io->error('Le mot de passe doit contenir au moins 14 caractères.');

            return Command::FAILURE;
        }

        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]) ?? new User();
        $user->setEmail($email)->setNom($input->getArgument('nom'));
        if (null === $user->getId()) {
            $user->setRoles(['ROLE_ADMIN']);
        }
        $user->setPassword($this->hasher->hashPassword($user, $mdp));
        $this->em->persist($user);
        $this->em->flush();

        $io->success("Compte prêt : $email. Connexion sur /connexion.");

        return Command::SUCCESS;
    }
}
