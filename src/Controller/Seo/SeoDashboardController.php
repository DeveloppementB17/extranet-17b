<?php

namespace App\Controller\Seo;

use App\Repository\SeoAccompanimentRepository;
use App\Repository\SeoInterventionRepository;
use App\Repository\SeoInterventionTypeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/seo')]
#[IsGranted('ROLE_17B_SEO')]
final class SeoDashboardController extends AbstractController
{
    #[Route('', name: 'seo_dashboard', methods: ['GET'])]
    public function index(
        SeoAccompanimentRepository $accompanimentRepository,
        SeoInterventionRepository $interventionRepository,
        SeoInterventionTypeRepository $typeRepository,
    ): Response {
        $now = new \DateTimeImmutable('now');
        $yearStart = $now->setDate((int) $now->format('Y'), 1, 1)->setTime(0, 0);
        $yearEnd = $yearStart->modify('+1 year');

        $rows = [];
        foreach ($accompanimentRepository->findEnabledOrdered() as $accompaniment) {
            $entreprise = $accompaniment->getEntreprise();
            if ($entreprise === null) {
                continue;
            }

            $usedYearMinutes = $interventionRepository->sumDoneMinutesForEntrepriseBetween($entreprise, $yearStart, $yearEnd);
            $budgetMinutes = $accompaniment->getYearlyMinutesBudget();

            $rows[] = [
                'accompaniment' => $accompaniment,
                'used_year_minutes' => $usedYearMinutes,
                'over_budget' => $budgetMinutes > 0 && $usedYearMinutes > $budgetMinutes,
            ];
        }

        return $this->render('seo/dashboard.html.twig', [
            'rows' => $rows,
            'subject_types' => $typeRepository->findAllOrdered(),
            'recent_interventions' => $interventionRepository->findFiltered(limit: 10),
            'year_label' => $yearStart->format('Y'),
        ]);
    }
}
