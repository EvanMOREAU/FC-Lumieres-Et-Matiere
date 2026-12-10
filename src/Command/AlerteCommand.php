<?php

namespace App\Command;

use App\Service\AlerteSecurite;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:alerte', description: 'Envoie une alerte aux comptes développeur (utilisé par bin/deployer.sh)')]
class AlerteCommand extends Command
{
    public function __construct(private readonly AlerteSecurite $alertes)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('objet', InputArgument::REQUIRED)->addArgument('detail', InputArgument::OPTIONAL, '', '');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $n = $this->alertes->prevenirDeveloppeurs($input->getArgument('objet'), $input->getArgument('detail'));
        $output->writeln("Alerte adressée à $n compte(s).");

        return Command::SUCCESS;
    }
}
