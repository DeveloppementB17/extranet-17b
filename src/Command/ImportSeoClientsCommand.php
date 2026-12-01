<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Entreprise;
use App\Entity\SeoAccompaniment;
use App\Entreprise\EntrepriseSlugGenerator;
use App\Repository\EntrepriseRepository;
use App\Repository\SeoAccompanimentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:seo:import-clients',
    description: 'Importe les accompagnements SEO depuis le CSV de suivi (crée les entreprises manquantes).',
)]
final class ImportSeoClientsCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EntrepriseRepository $entrepriseRepository,
        private readonly SeoAccompanimentRepository $accompanimentRepository,
        private readonly EntrepriseSlugGenerator $slugGenerator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'Chemin vers le CSV de suivi SEO')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simule sans écrire en base');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $path = (string) $input->getArgument('file');
        $dryRun = (bool) $input->getOption('dry-run');

        if (!is_file($path) || !is_readable($path)) {
            $io->error(sprintf('Fichier introuvable ou illisible : %s', $path));

            return Command::FAILURE;
        }

        $io->title('Import clients SEO');
        if ($dryRun) {
            $io->note('Mode dry-run : aucune écriture.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $io->error('Impossible d’ouvrir le fichier.');

            return Command::FAILURE;
        }

        $createdEntreprises = 0;
        $createdAccompaniments = 0;
        $updatedAccompaniments = 0;
        $skipped = 0;
        $lineNumber = 0;

        while (($row = fgetcsv($handle, escape: '\\')) !== false) {
            ++$lineNumber;
            if ($lineNumber < 4) {
                continue;
            }

            $clientName = $this->normalizeName((string) ($row[6] ?? ''));
            if ($clientName === '') {
                ++$skipped;
                continue;
            }

            $dossier = trim((string) ($row[2] ?? ''));
            $yearlyHours = $this->parseHours((string) ($row[13] ?? ''));
            [$renewalMonth, $renewalYear] = $this->parseRenewalMonthYear((string) ($row[20] ?? ''));
            $enabled = !$this->looksStopped($clientName);

            $entreprise = $this->entrepriseRepository->findOneByName($clientName);
            $entrepriseCreated = false;
            if ($entreprise === null) {
                $entreprise = new Entreprise(
                    name: $clientName,
                    slug: $this->slugGenerator->generateUniqueSlug($clientName),
                    agency: false,
                );
                $entrepriseCreated = true;
                ++$createdEntreprises;
                $io->writeln(sprintf('  + Entreprise « %s »', $clientName));
            }

            $accompaniment = null;
            if (!$entrepriseCreated && $entreprise->getId() !== null) {
                $accompaniment = $this->accompanimentRepository->findOneByEntreprise($entreprise);
            }
            $isNew = $accompaniment === null;
            if ($isNew) {
                $accompaniment = new SeoAccompaniment();
                $accompaniment->setEntreprise($entreprise);
            }

            $accompaniment
                ->setEnabled($enabled)
                ->setDossierNumber($dossier !== '' ? $dossier : null)
                ->setYearlyHours($yearlyHours)
                ->setRenewalMonth($renewalMonth)
                ->setRenewalYear($renewalYear)
                ->touch();

            if (!$dryRun) {
                if ($entrepriseCreated) {
                    $this->entityManager->persist($entreprise);
                }
                if ($isNew) {
                    $this->entityManager->persist($accompaniment);
                }
                $this->entityManager->flush();
            }

            if ($isNew) {
                ++$createdAccompaniments;
                $io->writeln(sprintf(
                    '  + Accompagnement « %s » (%s, %dh%s%s)',
                    $clientName,
                    $dossier !== '' ? $dossier : 'sans dossier',
                    $yearlyHours,
                    $this->formatRenewalSuffix($renewalMonth, $renewalYear),
                    $enabled ? '' : ', inactif',
                ));
            } else {
                ++$updatedAccompaniments;
                $io->writeln(sprintf(
                    '  ~ Accompagnement « %s » mis à jour (%s, %dh%s)',
                    $clientName,
                    $dossier !== '' ? $dossier : 'sans dossier',
                    $yearlyHours,
                    $this->formatRenewalSuffix($renewalMonth, $renewalYear),
                ));
            }
        }

        fclose($handle);

        $io->success([
            sprintf('Entreprises créées : %d', $createdEntreprises),
            sprintf('Accompagnements créés : %d', $createdAccompaniments),
            sprintf('Accompagnements mis à jour : %d', $updatedAccompaniments),
            sprintf('Lignes ignorées : %d', $skipped),
        ]);

        return Command::SUCCESS;
    }

    private function normalizeName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);

        return $name;
    }

    private function looksStopped(string $name): bool
    {
        return (bool) preg_match('/\barr[eê]t\b/iu', $name);
    }

    private function parseHours(string $raw): int
    {
        $normalized = str_replace(["\u{00A0}", ' ', ','], ['', '', '.'], trim($raw));
        if ($normalized === '' || !is_numeric($normalized)) {
            return 0;
        }

        return max(0, (int) round((float) $normalized));
    }

    /**
     * Parse « Date RDV -1 » (ex. 04/26, 09/2025, 10/25:00).
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function parseRenewalMonthYear(string $raw): array
    {
        $value = trim(str_replace(["\u{00A0}"], [' '], $raw));
        $value = preg_replace('/:\d{2}(?::\d{2})?$/', '', $value) ?? $value;
        $value = trim($value);

        if ($value === '' || $value === '-' || $value === '?' || $value === '??') {
            return [null, null];
        }

        if (!preg_match('#^(\d{1,2})\s*[/\-.]\s*(\d{2,4})$#', $value, $matches)) {
            return [null, null];
        }

        $month = (int) $matches[1];
        $year = (int) $matches[2];
        if ($year < 100) {
            $year += 2000;
        }

        if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
            return [null, null];
        }

        return [$month, $year];
    }

    private function formatRenewalSuffix(?int $month, ?int $year): string
    {
        if ($month === null || $year === null) {
            return '';
        }

        return sprintf(', renouv. %02d/%d', $month, $year);
    }
}
