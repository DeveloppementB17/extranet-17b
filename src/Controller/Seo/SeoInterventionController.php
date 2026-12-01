<?php

namespace App\Controller\Seo;

use App\Entity\Entreprise;
use App\Entity\SeoIntervention;
use App\Entity\User;
use App\Form\Seo\SeoInterventionForm;
use App\Repository\EntrepriseRepository;
use App\Repository\SeoInterventionRepository;
use App\Repository\SeoInterventionTypeRepository;
use App\Tenant\ManagedClientContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/seo/interventions')]
#[IsGranted('ROLE_17B_SEO')]
final class SeoInterventionController extends AbstractController
{
    #[Route('', name: 'seo_intervention_index', methods: ['GET'])]
    public function index(
        Request $request,
        SeoInterventionRepository $interventionRepository,
        EntrepriseRepository $entrepriseRepository,
        SeoInterventionTypeRepository $typeRepository,
        ManagedClientContext $managedClientContext,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $forcedEntreprise = $managedClientContext->getSelectedManagedEntreprise($user);
        $forcedEntrepriseIds = $managedClientContext->getForcedEntrepriseIds($user);

        $entrepriseId = $request->query->getInt('entreprise');
        $typeId = $request->query->getInt('type');
        $status = (string) $request->query->get('status', '');

        $entreprise = $forcedEntreprise instanceof Entreprise
            ? $forcedEntreprise
            : ($entrepriseId > 0 ? $entrepriseRepository->find($entrepriseId) : null);
        $type = $typeId > 0 ? $typeRepository->find($typeId) : null;
        if ($status !== '' && !\in_array($status, SeoIntervention::statusValues(), true)) {
            $status = '';
        }

        $entrepriseChoices = $forcedEntreprise instanceof Entreprise
            ? [$forcedEntreprise]
            : $entrepriseRepository->findNonAgencyOrdered();

        return $this->render('seo/intervention/index.html.twig', [
            'interventions' => $interventionRepository->findFiltered(
                $entreprise,
                $type,
                $status !== '' ? $status : null,
                0,
                $forcedEntreprise instanceof Entreprise ? null : $forcedEntrepriseIds,
            ),
            'entreprises' => $entrepriseChoices,
            'types' => $typeRepository->findAllOrdered(),
            'filter_entreprise_id' => $entreprise?->getId(),
            'filter_type_id' => $type?->getId(),
            'filter_status' => $status,
            'selected_entreprise' => $forcedEntreprise,
            'entreprise_filter_locked' => $forcedEntreprise instanceof Entreprise,
        ]);
    }

    #[Route('/nouveau', name: 'seo_intervention_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        EntrepriseRepository $entrepriseRepository,
        SeoInterventionTypeRepository $typeRepository,
        ManagedClientContext $managedClientContext,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $forcedEntreprise = $managedClientContext->getSelectedManagedEntreprise($user);
        $entrepriseChoices = $forcedEntreprise instanceof Entreprise
            ? [$forcedEntreprise]
            : $entrepriseRepository->findNonAgencyOrdered();

        $intervention = new SeoIntervention();
        $intervention->setStatus(SeoIntervention::STATUS_PLANNED);
        $prefillEntrepriseId = $request->query->getInt('entreprise');
        if ($forcedEntreprise instanceof Entreprise) {
            $intervention->setEntreprise($forcedEntreprise);
        } elseif ($prefillEntrepriseId > 0) {
            $prefillEntreprise = $entrepriseRepository->find($prefillEntrepriseId);
            if ($prefillEntreprise !== null) {
                $intervention->setEntreprise($prefillEntreprise);
            }
        }

        $types = $typeRepository->findAllOrdered();
        $form = $this->createForm(SeoInterventionForm::class, $intervention, [
            'entreprise_choices' => $entrepriseChoices,
            'type_choices' => $types,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $intervention->setCreatedBy($user);
            $this->normalizeDates($intervention);
            $entityManager->persist($intervention);
            $entityManager->flush();
            $this->addFlash('success', 'Intervention SEO créée.');

            return $this->redirectToRoute('seo_intervention_index', [
                'entreprise' => $intervention->getEntreprise()?->getId(),
            ]);
        }

        return $this->render('seo/intervention/form.html.twig', [
            'form' => $form,
            'title' => 'Nouvelle intervention SEO',
            'intervention' => $intervention,
            'types' => $types,
        ]);
    }

    #[Route('/{id}/modifier', name: 'seo_intervention_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        SeoIntervention $intervention,
        EntityManagerInterface $entityManager,
        EntrepriseRepository $entrepriseRepository,
        SeoInterventionTypeRepository $typeRepository,
        ManagedClientContext $managedClientContext,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $forcedEntreprise = $managedClientContext->getSelectedManagedEntreprise($user);
        $interventionEntreprise = $intervention->getEntreprise();
        if (
            $forcedEntreprise instanceof Entreprise
            && $interventionEntreprise instanceof Entreprise
            && $forcedEntreprise->getId() !== $interventionEntreprise->getId()
        ) {
            $this->addFlash('error', 'Cette intervention ne correspond pas à l’entreprise active.');

            return $this->redirectToRoute('seo_dashboard');
        }

        $isModal = $request->query->getBoolean('modal')
            || $request->request->getBoolean('modal')
            || $request->isXmlHttpRequest();
        $returnAccompanimentId = $request->query->getInt('return_accompaniment')
            ?: $request->request->getInt('return_accompaniment');
        $returnYear = $request->query->getInt('year') ?: $request->request->getInt('year');
        if ($returnYear < 2000 || $returnYear > 2100) {
            $returnYear = (int) (new \DateTimeImmutable('now'))->format('Y');
        }

        $entrepriseChoices = $forcedEntreprise instanceof Entreprise
            ? [$forcedEntreprise]
            : $entrepriseRepository->findNonAgencyOrdered();
        $types = $typeRepository->findAllOrdered();
        $form = $this->createForm(SeoInterventionForm::class, $intervention, [
            'entreprise_choices' => $entrepriseChoices,
            'type_choices' => $types,
            'modal' => $isModal,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->normalizeDates($intervention);
            $entityManager->flush();
            $this->addFlash('success', 'Intervention SEO mise à jour.');

            if ($returnAccompanimentId > 0) {
                return $this->redirectToRoute('seo_accompaniment_show', [
                    'id' => $returnAccompanimentId,
                    'year' => $returnYear,
                ]);
            }

            return $this->redirectToRoute('seo_intervention_index');
        }

        if ($isModal) {
            return $this->render('seo/intervention/_modal_form.html.twig', [
                'form' => $form,
                'intervention' => $intervention,
                'return_accompaniment_id' => $returnAccompanimentId,
                'return_year' => $returnYear,
                'types' => $types,
            ], new Response(
                status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
            ));
        }

        return $this->render('seo/intervention/form.html.twig', [
            'form' => $form,
            'title' => 'Modifier l’intervention SEO',
            'intervention' => $intervention,
            'types' => $types,
        ]);
    }

    #[Route('/{id}/supprimer', name: 'seo_intervention_delete', methods: ['POST'])]
    public function delete(Request $request, SeoIntervention $intervention, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('delete_seo_intervention'.$intervention->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $entityManager->remove($intervention);
        $entityManager->flush();
        $this->addFlash('success', 'Intervention SEO supprimée.');

        return $this->redirectToRoute('seo_intervention_index');
    }

    private function normalizeDates(SeoIntervention $intervention): void
    {
        if ($intervention->getStatus() === SeoIntervention::STATUS_DONE && $intervention->getDoneAt() === null) {
            $intervention->setDoneAt(new \DateTimeImmutable('today'));
        }
        if ($intervention->getStatus() === SeoIntervention::STATUS_PLANNED && $intervention->getPlannedAt() === null) {
            $intervention->setPlannedAt(new \DateTimeImmutable('today'));
        }
    }
}
