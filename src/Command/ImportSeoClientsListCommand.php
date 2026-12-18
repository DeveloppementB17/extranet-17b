<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Entreprise;
use App\Entity\SeoAccompaniment;
use App\Entity\User;
use App\Entreprise\EntrepriseSlugGenerator;
use App\Repository\EntrepriseRepository;
use App\Repository\SeoAccompanimentRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:seo:import-list',
    description: 'Importe les accompagnements SEO depuis la liste TSV (seo/dossier/cdp/client/dev/url).',
)]
final class ImportSeoClientsListCommand extends Command
{
    /** @var array<string, string> nom liste => nom entreprise existante */
    private const ALIASES = [
        'g martin' => 'G.MARTIN',
        'label maison' => 'LABEL MAISON',
        'virgo - besnard' => 'BESNARD',
        'virgo - microsteel fr' => 'MICROSTEEL',
        'wiliamson' => 'Williamson Électronique',
        'williamson' => 'Williamson Électronique',
        'outremesure - soso' => 'outremesure',
        'menuiseries à poser' => 'MenuiseriesÀPoser.fr',
        'créations gravouille' => 'CRÉATIONS GRAVOUILLE',
        'tr equipement' => 'TR EQUIPEMENT',
        'rabouin' => 'Transports Rabouin',
        'corbé' => 'CORBE',
        'corbe' => 'CORBE',
        'menco' => 'MENCO',
        'arbor' => 'GROUPE ARBOR',
        'soficar cpl-op - arret' => 'SOFICAR',
        'vestal group' => 'VESTAL Group',
        'ngk berylco' => 'NGK BERYLCO',
        'baty france' => 'BATY FRANCE',
        'vf distribution' => 'VF-Distribution',
        'charpentes fournier' => 'CHARPENTES FOURNIER',
        'praud' => 'Praud Appro Fournil',
        'les 3 moulins' => 'Les 3 moulins',
        'maf atlantique' => 'MAF Atlantique',
        'le chocolatier sablais' => 'Le Chocolatier Sablais',
        'adc  - arrêt' => 'ADC',
        'adc - arrêt' => 'ADC',
        'svtm' => 'SVTM',
        'cmn' => 'CMN',
        'ten' => 'TEN',
        'oryon' => 'ORYON',
        'sermia' => 'SERMIA',
        'tc innov' => 'TC innov',
        'stacem' => 'STACEM',
        'fillonneau' => 'Fillonneau',
        'acieo' => 'ACIEO',
        'nantnet' => 'NantNet',
        'ifopse' => 'Ifopse',
        'les apsyades' => 'Les Apsyades',
        'planète parquets' => 'Planète Parquets',
        'fouché travel' => 'Fouché Travel',
    ];

    /** @var array<string, string> prénom/dev => email */
    private const DEV_EMAILS = [
        'quentin' => 'quentin.douteau@b17.fr',
        'sabrina' => 'sabrina.guillore@b17.fr',
    ];

    /** @var array<string, string> SEO => email */
    private const SEO_EMAILS = [
        'caroline' => 'caroline.pioffet@b17.fr',
        'solenne' => 'solenne.guelou@b17.fr',
        'sixtine' => 'sixtine.fleury@b17.fr',
        'hervé' => 'herve.laine@b17.fr',
        'herve' => 'herve.laine@b17.fr',
        'lucile' => 'lucile@b17.fr',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EntrepriseRepository $entrepriseRepository,
        private readonly SeoAccompanimentRepository $accompanimentRepository,
        private readonly UserRepository $userRepository,
        private readonly EntrepriseSlugGenerator $slugGenerator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'Chemin du TSV (seo/dossier/st/extra/cdp/client/dev/url)')
            ->addOption('enrich-csv', null, InputOption::VALUE_REQUIRED, 'CSV suivi complet pour heures / renouvellement')
            ->addOption('grant-seo-role', null, InputOption::VALUE_NONE, 'Ajoute ROLE_17B_SEO aux référents SEO de la liste')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simule sans écrire en base');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $path = (string) $input->getArgument('file');
        $dryRun = (bool) $input->getOption('dry-run');
        $grantSeoRole = (bool) $input->getOption('grant-seo-role');
        $enrichCsv = $input->getOption('enrich-csv');

        if (!is_file($path) || !is_readable($path)) {
            $io->error(sprintf('Fichier introuvable : %s', $path));

            return Command::FAILURE;
        }

        $enrichment = \is_string($enrichCsv) && $enrichCsv !== ''
            ? $this->loadEnrichmentCsv($enrichCsv)
            : [];

        $io->title('Import liste SEO');
        if ($dryRun) {
            $io->note('Mode dry-run : aucune écriture.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $io->error('Impossible d’ouvrir le TSV.');

            return Command::FAILURE;
        }

        $header = fgetcsv($handle, separator: "\t", escape: '\\');
        if ($header === false) {
            fclose($handle);
            $io->error('TSV vide.');

            return Command::FAILURE;
        }

        $createdEntreprises = 0;
        $createdAccompaniments = 0;
        $updatedAccompaniments = 0;
        $skipped = 0;
        $seoEmailsToGrant = [];

        while (($row = fgetcsv($handle, separator: "\t", escape: '\\')) !== false) {
            while (\count($row) < 8) {
                $row[] = '';
            }

            $seoLead = trim((string) $row[0]);
            $dossier = trim((string) $row[1]);
            $cdp = trim((string) $row[4]);
            $clientName = $this->normalizeName((string) $row[5]);
            $dev = trim((string) $row[6]);

            if ($clientName === '') {
                ++$skipped;
                continue;
            }

            if ($dossier === '???') {
                $dossier = '';
            }

            $enabled = !$this->looksStopped($clientName);
            $entreprise = $this->resolveEntreprise($clientName);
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
            } elseif (mb_strtolower($entreprise->getName()) !== mb_strtolower($clientName)) {
                $io->writeln(sprintf('  = Match « %s » → « %s »', $clientName, $entreprise->getName()));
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

            $yearlyHours = 0;
            $renewalMonth = null;
            $renewalYear = null;
            $enrichKey = mb_strtolower($clientName);
            $aliasKey = mb_strtolower($entreprise->getName());
            $enrich = $enrichment[$enrichKey] ?? $enrichment[$aliasKey] ?? null;
            if (\is_array($enrich)) {
                $yearlyHours = (int) ($enrich['yearly_hours'] ?? 0);
                $renewalMonth = $enrich['renewal_month'] ?? null;
                $renewalYear = $enrich['renewal_year'] ?? null;
            }

            $developer = $this->resolveDevUser($dev);
            $projectManager = $this->resolveCdpUser($cdp);

            $accompaniment
                ->setEnabled($enabled)
                ->setDossierNumber($dossier !== '' ? $dossier : null)
                ->setYearlyHours($yearlyHours)
                ->setRenewalMonth(\is_int($renewalMonth) ? $renewalMonth : null)
                ->setRenewalYear(\is_int($renewalYear) ? $renewalYear : null)
                ->setDeveloperReferent($developer)
                ->setProjectManager($projectManager)
                ->touch();

            $seoEmail = self::SEO_EMAILS[mb_strtolower($seoLead)] ?? null;
            if ($seoEmail !== null) {
                $seoEmailsToGrant[$seoEmail] = true;
            }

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
            } else {
                ++$updatedAccompaniments;
            }

            $io->writeln(sprintf(
                '  %s « %s » (%s, %dh%s%s%s%s)',
                $isNew ? '+' : '~',
                $entreprise->getName(),
                $dossier !== '' ? $dossier : 'sans dossier',
                $yearlyHours,
                $developer ? ', dev '.$developer->getEmail() : '',
                $projectManager ? ', cdp '.$projectManager->getDisplayName() : ($cdp !== '' ? ', cdp « '.$cdp.' » introuvable' : ''),
                $enabled ? '' : ', inactif',
                $seoLead !== '' ? ', seo '.$seoLead : '',
            ));
        }

        fclose($handle);

        if ($grantSeoRole && $seoEmailsToGrant !== []) {
            foreach (array_keys($seoEmailsToGrant) as $email) {
                $user = $this->userRepository->findOneBy(['email' => $email]);
                if (!$user instanceof User) {
                    $io->warning(sprintf('SEO lead introuvable pour rôle : %s', $email));
                    continue;
                }
                if ($user->is17bSeo()) {
                    $io->writeln(sprintf('  · ROLE_17B_SEO déjà présent : %s', $email));
                    continue;
                }
                if (!$user->is17bAdmin() && !$user->is17bUser()) {
                    $io->warning(sprintf('Pas un compte 17b, rôle SEO non ajouté : %s', $email));
                    continue;
                }
                $stored = array_values(array_filter(
                    $user->getRoles(),
                    static fn (string $role): bool => $role !== 'ROLE_USER',
                ));
                $stored[] = 'ROLE_17B_SEO';
                if (!$dryRun) {
                    $user->setRoles(array_values(array_unique($stored)));
                    $this->entityManager->flush();
                }
                $io->writeln(sprintf('  + ROLE_17B_SEO → %s', $email));
            }
        }

        $io->success([
            sprintf('Entreprises créées : %d', $createdEntreprises),
            sprintf('Accompagnements créés : %d', $createdAccompaniments),
            sprintf('Accompagnements mis à jour : %d', $updatedAccompaniments),
            sprintf('Lignes ignorées : %d', $skipped),
        ]);

        return Command::SUCCESS;
    }

    private function resolveEntreprise(string $clientName): ?Entreprise
    {
        $key = mb_strtolower($clientName);
        if (isset(self::ALIASES[$key])) {
            $aliased = $this->entrepriseRepository->findOneByName(self::ALIASES[$key]);
            if ($aliased instanceof Entreprise) {
                return $aliased;
            }
        }

        $exact = $this->entrepriseRepository->findOneByName($clientName);
        if ($exact instanceof Entreprise) {
            return $exact;
        }

        // Nettoyage suffixes arrêt / virgo
        $stripped = trim(preg_replace('/\s*[-–]\s*(arrêt|arret).*$/iu', '', $clientName) ?? $clientName);
        $stripped = trim(preg_replace('/^virgo\s*[-–]\s*/iu', '', $stripped) ?? $stripped);
        if ($stripped !== $clientName) {
            $byStripped = $this->entrepriseRepository->findOneByName($stripped);
            if ($byStripped instanceof Entreprise) {
                return $byStripped;
            }
            $aliasStrip = self::ALIASES[mb_strtolower($stripped)] ?? null;
            if ($aliasStrip !== null) {
                $byAlias = $this->entrepriseRepository->findOneByName($aliasStrip);
                if ($byAlias instanceof Entreprise) {
                    return $byAlias;
                }
            }
        }

        // Contient : le nom entreprise doit contenir le libellé liste (pas l’inverse,
        // pour éviter « NantNet - Acc… » → « NantNet »).
        $needle = mb_strtolower($stripped !== '' ? $stripped : $clientName);
        $candidates = $this->entrepriseRepository->findNonAgencyOrdered();
        $matches = [];
        foreach ($candidates as $entreprise) {
            $name = mb_strtolower($entreprise->getName());
            if ($name === $needle || str_contains($name, $needle)) {
                $matches[] = $entreprise;
            }
        }
        if (\count($matches) === 1) {
            return $matches[0];
        }

        return null;
    }

    private function resolveDevUser(string $dev): ?User
    {
        $key = mb_strtolower(trim($dev));
        if ($key === '' || !isset(self::DEV_EMAILS[$key])) {
            return null;
        }

        $user = $this->userRepository->findOneBy(['email' => self::DEV_EMAILS[$key]]);

        return $user instanceof User ? $user : null;
    }

    private function resolveCdpUser(string $cdp): ?User
    {
        $cdp = trim($cdp);
        if ($cdp === '') {
            return null;
        }

        $users = $this->userRepository->createQueryBuilder('u')
            ->orderBy('u.email', 'ASC')
            ->getQuery()
            ->getResult();

        $needle = $this->normalizePerson($cdp);
        foreach ($users as $user) {
            if (!$user instanceof User) {
                continue;
            }
            $display = $this->normalizePerson($user->getDisplayName());
            $emailLocal = $this->normalizePerson(explode('@', $user->getEmail())[0] ?? '');
            if ($display !== '' && ($display === $needle || str_contains($display, $needle) || str_contains($needle, $display))) {
                return $user;
            }
            if ($emailLocal !== '' && str_contains($needle, $emailLocal)) {
                return $user;
            }
        }

        return null;
    }

    /**
     * @return array<string, array{yearly_hours: int, renewal_month: ?int, renewal_year: ?int}>
     */
    private function loadEnrichmentCsv(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        $map = [];
        $lineNumber = 0;
        while (($row = fgetcsv($handle, escape: '\\')) !== false) {
            ++$lineNumber;
            if ($lineNumber < 4) {
                continue;
            }
            $clientName = $this->normalizeName((string) ($row[6] ?? ''));
            if ($clientName === '') {
                continue;
            }
            $yearlyHours = $this->parseHours((string) ($row[13] ?? ''));
            [$month, $year] = $this->parseRenewalMonthYear((string) ($row[20] ?? ''));
            $map[mb_strtolower($clientName)] = [
                'yearly_hours' => $yearlyHours,
                'renewal_month' => $month,
                'renewal_year' => $year,
            ];
        }
        fclose($handle);

        return $map;
    }

    private function normalizeName(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }

    private function normalizePerson(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'ù' => 'u', 'ô' => 'o', 'î' => 'i', '-' => ' ', '_' => ' ', '.' => ' ']);

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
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
}
