<?php

declare(strict_types=1);

namespace App\Command;

use App\Alert\TimeCreditUsageAlertEmailBuilder;
use App\Mailer\SystemMailer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AsCommand(
    name: 'app:alert:test-email',
    description: 'Envoie un email de test au format alerte crédit temps (HTML mis en forme).',
)]
final class SendEntrepriseAlertTestEmailCommand extends Command
{
    public function __construct(
        private readonly SystemMailer $systemMailer,
        private readonly TimeCreditUsageAlertEmailBuilder $emailBuilder,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adresse destinataire')
            ->addOption('entreprise', null, InputOption::VALUE_REQUIRED, 'Nom affiché de l’entreprise', 'Cliente Nord')
            ->addOption('threshold', null, InputOption::VALUE_REQUIRED, 'Seuil %', '75')
            ->addOption('used', null, InputOption::VALUE_REQUIRED, 'Utilisation % simulée', '75');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = strtolower(trim((string) $input->getArgument('email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error(sprintf('Adresse email invalide : %s', $email));

            return Command::FAILURE;
        }

        $entrepriseName = trim((string) $input->getOption('entreprise'));
        $threshold = max(1, min(100, (int) $input->getOption('threshold')));
        $used = max(1, min(100, (int) $input->getOption('used')));

        $message = $this->emailBuilder->build(
            entrepriseName: $entrepriseName,
            creditLabel: 'Crédit temps 10h',
            usedPercent: $used,
            thresholdPercent: $threshold,
            totalLabel: '10h',
            remainingLabel: '2h30',
            creditUrl: $this->urlGenerator->generate('time_credit_index', [], UrlGeneratorInterface::ABSOLUTE_URL),
            isTest: true,
        );

        try {
            $this->systemMailer->sendHtml($email, $message['subject'], $message['text'], $message['html']);
        } catch (\Throwable $exception) {
            $io->error('Échec d’envoi : '.$exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('Email HTML de test d’alerte envoyé à %s.', $email));

        return Command::SUCCESS;
    }
}
