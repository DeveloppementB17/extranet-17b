<?php

declare(strict_types=1);

namespace App\Alert;

use App\Alert\Dto\AlertBannerItem;
use App\Entity\Entreprise;
use App\Entity\EntrepriseAlertConfig;
use App\Entity\EntrepriseAlertDispatch;
use App\Entity\TimeCredit;
use App\Mailer\SystemMailer;
use App\Repository\EntrepriseAlertConfigRepository;
use App\Repository\EntrepriseAlertDispatchRepository;
use App\Repository\TimeCreditRepository;
use App\Service\DurationFormatter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Alerte « crédits temps » : email au franchissement du seuil + données bandeau.
 */
final class TimeCreditUsageAlertService
{
    public function __construct(
        private readonly EntrepriseAlertConfigRepository $configRepository,
        private readonly EntrepriseAlertDispatchRepository $dispatchRepository,
        private readonly TimeCreditRepository $timeCreditRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly SystemMailer $systemMailer,
        private readonly DurationFormatter $durationFormatter,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * À appeler après toute mutation de solde d’un crédit temps.
     */
    public function evaluateAfterBalanceChange(TimeCredit $credit): void
    {
        $entreprise = $credit->getEntreprise();
        if (!$entreprise instanceof Entreprise || $entreprise->isAgency()) {
            return;
        }

        $config = $this->configRepository->findOneByEntrepriseAndType($entreprise, AlertType::TIME_CREDIT_USAGE);
        if (!$config instanceof EntrepriseAlertConfig || !$config->isEnabled()) {
            return;
        }

        $threshold = $config->getThresholdPercent();
        $referenceKey = $this->referenceKey($credit);
        $fingerprint = $this->fingerprint($threshold);
        $usedPercent = $this->usedPercent($credit);
        $crossed = $credit->getTotalMinutes() > 0 && $usedPercent >= $threshold;

        if (!$crossed) {
            $this->resolveActiveDispatches($config, $referenceKey);

            return;
        }

        $active = $this->dispatchRepository->findActive($config, $referenceKey, $fingerprint);
        if ($active instanceof EntrepriseAlertDispatch) {
            return;
        }

        // Ancien fingerprint (seuil modifié) : on résout puis on renvoie.
        $this->resolveActiveDispatches($config, $referenceKey);

        $payload = [
            'time_credit_id' => $credit->getId(),
            'title' => $credit->getTitle(),
            'used_percent' => $usedPercent,
            'threshold_percent' => $threshold,
            'total_minutes' => $credit->getTotalMinutes(),
            'remaining_minutes' => $credit->getRemainingMinutes(),
        ];

        $emailsSent = $this->sendEmails($config, $credit, $usedPercent, $threshold);

        $dispatch = (new EntrepriseAlertDispatch())
            ->setConfig($config)
            ->setReferenceKey($referenceKey)
            ->setFingerprint($fingerprint)
            ->setEmailSentAt(new \DateTimeImmutable())
            ->setPayload($payload + ['emails_sent' => $emailsSent]);

        $this->entityManager->persist($dispatch);
        $this->entityManager->flush();
    }

    /**
     * Bandeaux actifs pour une ou plusieurs entreprises clientes.
     *
     * @param list<Entreprise> $entreprises
     *
     * @return list<AlertBannerItem>
     */
    public function buildBannerItems(array $entreprises): array
    {
        $items = [];

        foreach ($entreprises as $entreprise) {
            if (!$entreprise instanceof Entreprise || $entreprise->isAgency()) {
                continue;
            }

            $config = $this->configRepository->findOneByEntrepriseAndType($entreprise, AlertType::TIME_CREDIT_USAGE);
            if (!$config instanceof EntrepriseAlertConfig || !$config->isEnabled()) {
                continue;
            }

            $threshold = $config->getThresholdPercent();
            $credits = $this->timeCreditRepository->findByEntrepriseOrdered($entreprise);

            foreach ($credits as $credit) {
                if ($credit->getTotalMinutes() <= 0) {
                    continue;
                }

                $usedPercent = $this->usedPercent($credit);
                if ($usedPercent < $threshold) {
                    continue;
                }

                $remaining = max(0, $credit->getRemainingMinutes());
                $label = $credit->getTitle() !== ''
                    ? $credit->getTitle()
                    : $this->durationFormatter->creditLabel($credit->getTotalMinutes());

                $message = sprintf(
                    'Le crédit « %s » a consommé %d %% du temps alloué (seuil %d %%). Il reste %s.',
                    $label,
                    $usedPercent,
                    $threshold,
                    $this->durationFormatter->primary($remaining),
                );

                if (\count($entreprises) > 1) {
                    $message = sprintf('%s — %s', $entreprise->getName(), $message);
                }

                $items[] = new AlertBannerItem(
                    type: AlertType::TIME_CREDIT_USAGE,
                    title: 'Alerte crédit temps',
                    message: $message,
                    severity: $usedPercent >= 100 ? 'danger' : 'warning',
                    actionUrl: $this->urlGenerator->generate('time_credit_show', ['id' => $credit->getId()]),
                    actionLabel: 'Voir le crédit',
                );
            }
        }

        return $items;
    }

    public function usedPercent(TimeCredit $credit): int
    {
        $total = $credit->getTotalMinutes();
        if ($total <= 0) {
            return 0;
        }

        $consumed = max(0, $total - $credit->getRemainingMinutes());

        return (int) min(100, round(($consumed / $total) * 100));
    }

    private function referenceKey(TimeCredit $credit): string
    {
        return 'time_credit:'.(int) $credit->getId();
    }

    private function fingerprint(int $threshold): string
    {
        return 'threshold:'.$threshold;
    }

    private function resolveActiveDispatches(EntrepriseAlertConfig $config, string $referenceKey): void
    {
        $actives = $this->dispatchRepository->findActiveByConfigAndReference($config, $referenceKey);
        if ($actives === []) {
            return;
        }

        $now = new \DateTimeImmutable();
        foreach ($actives as $dispatch) {
            $dispatch->setResolvedAt($now);
        }
        $this->entityManager->flush();
    }

    /**
     * @return list<string> emails effectivement destinataires
     */
    private function sendEmails(
        EntrepriseAlertConfig $config,
        TimeCredit $credit,
        int $usedPercent,
        int $threshold,
    ): array {
        $emails = $config->getRecipientEmails();
        if ($emails === []) {
            $this->logger->warning('Alerte crédit temps franchie sans destinataire email.', [
                'entreprise_id' => $config->getEntreprise()?->getId(),
                'time_credit_id' => $credit->getId(),
            ]);

            return [];
        }

        $entrepriseName = $config->getEntreprise()?->getName() ?? 'Entreprise';
        $label = $credit->getTitle() !== ''
            ? $credit->getTitle()
            : $this->durationFormatter->creditLabel($credit->getTotalMinutes());
        $remaining = $this->durationFormatter->primary(max(0, $credit->getRemainingMinutes()));
        $total = $this->durationFormatter->primary($credit->getTotalMinutes());
        $url = $this->urlGenerator->generate(
            'time_credit_show',
            ['id' => $credit->getId()],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        $subject = sprintf(
            '[Extranet 17b] Alerte crédit temps — %s (%d %%)',
            $entrepriseName,
            $usedPercent,
        );

        $textBody = implode("\n", [
            sprintf('Bonjour,'),
            '',
            sprintf(
                'Le crédit temps « %s » de %s a atteint %d %% d’utilisation (seuil configuré : %d %%).',
                $label,
                $entrepriseName,
                $usedPercent,
                $threshold,
            ),
            '',
            sprintf('Total alloué : %s', $total),
            sprintf('Temps restant : %s', $remaining),
            '',
            sprintf('Consulter le crédit : %s', $url),
            '',
            '— Extranet 17b',
        ]);

        $htmlBody = sprintf(
            '<p>Bonjour,</p><p>Le crédit temps <strong>%s</strong> de <strong>%s</strong> a atteint <strong>%d&nbsp;%%</strong> d’utilisation (seuil configuré&nbsp;: %d&nbsp;%%).</p><ul><li>Total alloué&nbsp;: %s</li><li>Temps restant&nbsp;: %s</li></ul><p><a href="%s">Consulter le crédit</a></p><p>— Extranet 17b</p>',
            htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($entrepriseName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $usedPercent,
            $threshold,
            htmlspecialchars($total, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($remaining, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        );

        $sent = [];
        foreach ($emails as $email) {
            try {
                $this->systemMailer->sendHtml($email, $subject, $textBody, $htmlBody);
                $sent[] = $email;
            } catch (\Throwable $exception) {
                $this->logger->error('Échec envoi alerte crédit temps.', [
                    'to' => $email,
                    'time_credit_id' => $credit->getId(),
                    'exception' => $exception,
                ]);
            }
        }

        return $sent;
    }
}
