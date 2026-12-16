<?php

declare(strict_types=1);

namespace App\Command;

use App\Mailer\BrevoApiHealthChecker;
use App\Mailer\BrevoApiHealthStatus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:brevo:check-api-key',
    description: 'Vérifie la clé API Brevo (MAILER_DSN) et alerte les admins si elle est inactive/expirée.',
)]
final class CheckBrevoApiKeyCommand extends Command
{
    public function __construct(
        private readonly BrevoApiHealthChecker $brevoApiHealthChecker,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $status = $this->brevoApiHealthChecker->checkAndStore();

        match ($status->status) {
            BrevoApiHealthStatus::OK => $io->success('Clé API Brevo OK.'),
            BrevoApiHealthStatus::SKIPPED => $io->note('Contrôle ignoré : '.$status->detail),
            BrevoApiHealthStatus::UNREACHABLE => $io->warning('API Brevo injoignable : '.($status->detail ?? 'sans détail')),
            BrevoApiHealthStatus::AUTH_ERROR => $io->error('Clé API Brevo inactive ou expirée : '.($status->detail ?? 'auth refusée')),
            default => $io->warning('Statut inconnu : '.$status->status),
        };

        return $status->isAuthError() ? Command::FAILURE : Command::SUCCESS;
    }
}
