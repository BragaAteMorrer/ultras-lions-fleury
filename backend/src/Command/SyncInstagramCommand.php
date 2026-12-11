<?php

namespace App\Command;

use App\Service\InstagramFeed;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:instagram:sync', description: 'Actualiser les dernières publications Instagram autorisées')]
final class SyncInstagramCommand extends Command
{
    public function __construct(private readonly InstagramFeed $feed) { parent::__construct(); }

    protected function configure(): void
    {
        $this->addOption('if-due', null, InputOption::VALUE_NONE, 'Ne contacter Meta que si la dernière synchronisation date de plus d’une heure.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->feed->configured()) {
            $output->writeln('Instagram non configuré : aucune requête envoyée.');
            return Command::SUCCESS;
        }
        try {
            $count = $this->feed->sync((bool) $input->getOption('if-due'));
            $output->writeln(sprintf('%d publication(s) synchronisée(s).', $count));
            return Command::SUCCESS;
        } catch (\Throwable) {
            $output->writeln('<error>Échec de synchronisation Instagram. Dernier cache conservé.</error>');
            return Command::FAILURE;
        }
    }
}
