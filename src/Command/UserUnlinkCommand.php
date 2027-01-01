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

#[AsCommand(name: 'app:user:unlink', description: 'Remove the link to Keycloak, so that the next login with a confirmed e-mail address links the account again')]
class UserUnlinkCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::OPTIONAL, 'E-mail address of the account')
            ->addOption('all', null, InputOption::VALUE_NONE, 'All accounts, for example after a new Keycloak was set up');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getArgument('email');
        $all = $input->getOption('all');
        if ($all === ($email !== null)) {
            $io->error('Please give either an e-mail address or --all.');

            return Command::INVALID;
        }

        $users = $this->em->getRepository(User::class)->findBy($all ? [] : ['email' => $email]);
        if (!$users) {
            $io->error('No account found.');

            return Command::FAILURE;
        }
        if ($all && !$io->confirm(sprintf('Unlink all %d accounts?', count($users)), !$input->isInteractive())) {
            return Command::SUCCESS;
        }

        foreach ($users as $user) {
            $user->setKeycloakId(null);
        }
        $this->em->flush();
        $io->success(sprintf('%d account(s) unlinked. Teams and roles are unchanged.', count($users)));

        return Command::SUCCESS;
    }
}
