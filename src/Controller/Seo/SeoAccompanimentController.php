<?php

namespace App\Controller\Seo;

use App\Entity\Entreprise;
use App\Entity\SeoAccompaniment;
use App\Entity\SeoIntervention;
use App\Entity\User;
use App\Form\Seo\SeoAccompanimentForm;
use App\Repository\EntrepriseRepository;
use App\Repository\SeoAccompanimentRepository;
use App\Repository\SeoInterventionRepository;
use App\Repository\SeoInterventionTypeRepository;
use App\Repository\UserRepository;
use App\Tenant\ManagedClientContext;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/seo/accompagnements')]
#[IsGranted('ROLE_17B_SEO')]
final class SeoAccompanimentController extends AbstractController
{
    #[Route('', name: 'seo_accompaniment_index', methods: ['GET'])]
    public function index(
        SeoAccompanimentRepository $accompanimentRepository,
        ManagedClientContext $managedClientContext,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $forcedEntreprise = $managedClientContext->getSelectedManagedEntreprise($user);
        $forcedEntrepriseIds = $managedClientContext->getForcedEntrepriseIds($user);

        if ($forcedEntreprise instanceof Entreprise) {
            $accompaniment = $accompanimentRepository->findOneByEntreprise($forcedEntreprise);
            if ($accompaniment !== null) {
                return $this->redirectToRoute('seo_accompaniment_show', [
                    'id' => $accompaniment->getId(),
                ]);
            }

            return $this->redirectToRoute('seo_accompaniment_new');
        }

        return $this->render('seo/accompaniment/index.html.twig', [
            'accompaniments' => $accompanimentRepository->findAllWithEntrepriseOrdered($forcedEntreprise, $forcedEntrepriseIds),
            'selected_entreprise' => $forcedEntreprise,
        ]);
    }

    #[Route('/{id}', name: 'seo_accompaniment_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(
        Request $request,
        SeoAccompaniment $accompaniment,
        SeoInterventionRepository $interventionRepository,
        SeoInterventionTypeRepository $typeRepository,
        ManagedClientContext $managedClientContext,
    ): Response {
        $entreprise = $accompaniment->getEntreprise();
        if ($entreprise === null) {
            throw $this->createNotFoundException('Entreprise introuvable.');
        }

        /** @var User $user */
        $user = $this->getUser();
        $forcedEntreprise = $managedClientContext->getSelectedManagedEntreprise($user);
        if ($forcedEntreprise instanceof Entreprise && $forcedEntreprise->getId() !== $entreprise->getId()) {
            $this->addFlash('error', 'Cet accompagnement ne correspond pas à l’entreprise active.');

            return $this->redirectToRoute('seo_dashboard');
        }

        $year = $request->query->getInt('year', (int) (new \DateTimeImmutable('now'))->format('Y'));
        if ($year < 2000 || $year > 2100) {
            $year = (int) (new \DateTimeImmutable('now'))->format('Y');
        }

        $yearStart = new \DateTimeImmutable(sprintf('%d-01-01 00:00:00', $year));
        $yearEnd = $yearStart->modify('+1 year');
        $usedYearMinutes = $interventionRepository->sumDoneMinutesForEntrepriseBetween($entreprise, $yearStart, $yearEnd);
        $budgetMinutes = $accompaniment->getYearlyMinutesBudget();
        $remainingMinutes = $budgetMinutes - $usedYearMinutes;

        $yearInterventions = $interventionRepository->findForEntrepriseInYear($entreprise, $year);
        usort(
            $yearInterventions,
            static function (SeoIntervention $a, SeoIntervention $b): int {
                $dateA = $a->getStatus() === SeoIntervention::STATUS_DONE ? $a->getDoneAt() : $a->getPlannedAt();
                $dateB = $b->getStatus() === SeoIntervention::STATUS_DONE ? $b->getDoneAt() : $b->getPlannedAt();
                $tsA = $dateA?->getTimestamp() ?? 0;
                $tsB = $dateB?->getTimestamp() ?? 0;

                return $tsA <=> $tsB ?: (($a->getId() ?? 0) <=> ($b->getId() ?? 0));
            }
        );
        $allInterventions = $interventionRepository->findFiltered($entreprise);

        $monthlyCounts = array_fill(1, 12, 0);
        /** @var array<string, list<SeoIntervention>> $byDay */
        $byDay = [];

        foreach ($yearInterventions as $intervention) {
            $date = $intervention->getStatus() === SeoIntervention::STATUS_DONE
                ? $intervention->getDoneAt()
                : $intervention->getPlannedAt();
            if ($date === null) {
                continue;
            }

            $month = (int) $date->format('n');
            ++$monthlyCounts[$month];

            $dayKey = $date->format('Y-m-d');
            $byDay[$dayKey][] = $intervention;
        }

        $calendarMonths = [];
        for ($month = 1; $month <= 12; ++$month) {
            $first = new \DateTimeImmutable(sprintf('%d-%02d-01', $year, $month));
            $daysInMonth = (int) $first->format('t');
            $weeks = [];
            $week = array_fill(1, 7, null);
            for ($day = 1; $day <= $daysInMonth; ++$day) {
                $date = $first->setDate($year, $month, $day);
                $weekday = (int) $date->format('N');
                $key = $date->format('Y-m-d');
                $week[$weekday] = [
                    'day' => $day,
                    'key' => $key,
                    'interventions' => $byDay[$key] ?? [],
                ];
                if ($weekday === 7 || $day === $daysInMonth) {
                    $weeks[] = $week;
                    $week = array_fill(1, 7, null);
                }
            }

            $calendarMonths[] = [
                'number' => $month,
                'full_label' => $this->frenchMonthLabel($month),
                'short_label' => mb_substr($this->frenchMonthLabel($month), 0, 3),
                'weeks' => $weeks,
                'count' => $monthlyCounts[$month],
            ];
        }

        return $this->render('seo/accompaniment/show.html.twig', [
            'accompaniment' => $accompaniment,
            'year' => $year,
            'used_year_minutes' => $usedYearMinutes,
            'remaining_minutes' => $remainingMinutes,
            'budget_minutes' => $budgetMinutes,
            'over_budget' => $budgetMinutes > 0 && $usedYearMinutes > $budgetMinutes,
            'interventions' => $allInterventions,
            'calendar_months' => $calendarMonths,
            'types' => $typeRepository->findAllOrdered(),
        ]);
    }

    #[Route('/nouveau', name: 'seo_accompaniment_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        EntrepriseRepository $entrepriseRepository,
        SeoAccompanimentRepository $accompanimentRepository,
        UserRepository $userRepository,
        ManagedClientContext $managedClientContext,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $forcedEntreprise = $managedClientContext->getSelectedManagedEntreprise($user);
        $entrepriseChoices = $forcedEntreprise instanceof Entreprise
            ? [$forcedEntreprise]
            : $entrepriseRepository->findNonAgencyOrdered();

        $accompaniment = new SeoAccompaniment();
        if ($forcedEntreprise instanceof Entreprise) {
            $accompaniment->setEntreprise($forcedEntreprise);
        }
        $form = $this->createForm(SeoAccompanimentForm::class, $accompaniment, [
            'with_entreprise' => true,
            'entreprise_choices' => $entrepriseChoices,
            'staff_choices' => $userRepository->find17bStaffExcluding(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entreprise = $accompaniment->getEntreprise();
            if ($entreprise !== null && $accompanimentRepository->findOneByEntreprise($entreprise) !== null) {
                $this->addFlash('error', 'Un accompagnement SEO existe déjà pour cette entreprise.');

                return $this->render('seo/accompaniment/form.html.twig', [
                    'form' => $form,
                    'title' => 'Nouvel accompagnement SEO',
                    'accompaniment' => $accompaniment,
                ]);
            }

            $accompaniment->touch();
            $entityManager->persist($accompaniment);
            try {
                $entityManager->flush();
            } catch (UniqueConstraintViolationException) {
                $this->addFlash('error', 'Un accompagnement SEO existe déjà pour cette entreprise.');

                return $this->render('seo/accompaniment/form.html.twig', [
                    'form' => $form,
                    'title' => 'Nouvel accompagnement SEO',
                    'accompaniment' => $accompaniment,
                ]);
            }
            $this->addFlash('success', 'Accompagnement SEO créé.');

            return $this->redirectToRoute('seo_accompaniment_show', ['id' => $accompaniment->getId()]);
        }

        return $this->render('seo/accompaniment/form.html.twig', [
            'form' => $form,
            'title' => 'Nouvel accompagnement SEO',
            'accompaniment' => $accompaniment,
        ]);
    }

    #[Route('/{id}/modifier', name: 'seo_accompaniment_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        SeoAccompaniment $accompaniment,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
        ManagedClientContext $managedClientContext,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $forcedEntreprise = $managedClientContext->getSelectedManagedEntreprise($user);
        $accompanimentEntreprise = $accompaniment->getEntreprise();
        if (
            $forcedEntreprise instanceof Entreprise
            && $accompanimentEntreprise instanceof Entreprise
            && $forcedEntreprise->getId() !== $accompanimentEntreprise->getId()
        ) {
            $this->addFlash('error', 'Cet accompagnement ne correspond pas à l’entreprise active.');

            return $this->redirectToRoute('seo_dashboard');
        }

        $form = $this->createForm(SeoAccompanimentForm::class, $accompaniment, [
            'with_entreprise' => false,
            'staff_choices' => $userRepository->find17bStaffExcluding(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $accompaniment->touch();
            $entityManager->flush();
            $this->addFlash('success', 'Accompagnement SEO mis à jour.');

            return $this->redirectToRoute('seo_accompaniment_show', ['id' => $accompaniment->getId()]);
        }

        return $this->render('seo/accompaniment/form.html.twig', [
            'form' => $form,
            'title' => 'Modifier l’accompagnement SEO',
            'accompaniment' => $accompaniment,
        ]);
    }

    private function frenchMonthLabel(int $month): string
    {
        return match ($month) {
            1 => 'Janvier',
            2 => 'Février',
            3 => 'Mars',
            4 => 'Avril',
            5 => 'Mai',
            6 => 'Juin',
            7 => 'Juillet',
            8 => 'Août',
            9 => 'Septembre',
            10 => 'Octobre',
            11 => 'Novembre',
            12 => 'Décembre',
            default => (string) $month,
        };
    }
}
