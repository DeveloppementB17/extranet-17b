<?php

declare(strict_types=1);

namespace App\Command;

use App\Mailer\SystemMailer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:alert:test-email',
    description: 'Envoie un email de test au format alerte crédit temps.',
)]
final class SendEntrepriseAlertTestEmailCommand extends Command
{
    public function __construct(
        private readonly SystemMailer $systemMailer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adresse destinataire')
            ->addOption('entreprise', null, InputOption::VALUE_REQUIRED, 'Nom affiché de l’entreprise', 'Cliente demo')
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
        $label = 'Crédit temps 10h';
        $remaining = '2h30';
        $total = '10h';

        $subject = sprintf(
            '[Extranet 17b] Alerte crédit temps — %s (%d %%) [TEST]',
            $entrepriseName,
            $used,
        );

        $textBody = implode("\n", [
            'Bonjour,',
            '',
            sprintf(
                '(Email de test) Le crédit temps « %s » de %s a atteint %d %% d’utilisation (seuil configuré : %d %%).',
                $label,
                $entrepriseName,
                $used,
                $threshold,
            ),
            '',
            sprintf('Total alloué : %s', $total),
            sprintf('Temps restant : %s', $remaining),
            '',
            '— Extranet 17b',
        ]);

        $htmlBody = sprintf(
            '<p>Bonjour,</p><p><em>Email de test</em> — Le crédit temps <strong>%s</strong> de <strong>%s</strong> a atteint <strong>%d&nbsp;%%</strong> d’utilisation (seuil configuré&nbsp;: %d&nbsp;%%).</p><ul><li>Total alloué&nbsp;: %s</li><li>Temps restant&nbsp;: %s</li></ul><p>— Extranet 17b</p>',
            htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($entrepriseName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $used,
            $threshold,
            htmlspecialchars($total, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($remaining, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        );

        try {
            $this->systemMailer->sendHtml($email, $subject, $textBody, $htmlBody);
        } catch (\Throwable $exception) {
            $io->error('Échec d’envoi : '.$exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('Email de test d’alerte envoyé à %s.', $email));

        return Command::SUCCESS;
    }
}
