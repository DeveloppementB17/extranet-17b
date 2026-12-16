<?php

namespace App\Controller;

use App\Entity\Entreprise;
use App\Entity\TimeCredit;
use App\Entity\TimeCreditMovement;
use App\Entity\User;
use App\Form\StaffEntrepriseChoiceHelper;
use App\Form\TimeCreditInterventionType;
use App\Form\TimeCreditType;
use App\Repository\EntrepriseRepository;
use App\Repository\TimeCreditCategoryRepository;
use App\Repository\TimeCreditMovementRepository;
use App\Repository\TimeCreditRepository;
use App\Alert\TimeCreditUsageAlertService;
use App\Service\DurationFormatter;
use App\Service\TimeCreditBalanceRecalculator;
use App\Security\Voter\TimeCreditMovementVoter;
use App\Security\Voter\TimeCreditVoter;
use App\Tenant\CustomerEntrepriseContext;
use App\Tenant\EntrepriseContext;
use App\Tenant\ManagedClientContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/credits-temps')]
final class TimeCreditController extends AbstractController
{
    public function __construct(
        private readonly DurationFormatter $durationFormatter,
        private readonly TimeCreditUsageAlertService $timeCreditUsageAlertService,
    ) {
    }

    #[Route('', name: 'time_credit_index', methods: ['GET'])]
    public function index(
        Request $request,
        TimeCreditRepository $timeCreditRepository,
        ManagedClientContext $managedClientContext,
        EntrepriseContext $entrepriseContext,
        CustomerEntrepriseContext $customerEntrepriseContext,
    ): Response {
        $actor = $this->getUser();
        if (!$actor instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $forcedEntreprise = null;
        $forcedEntrepriseIds = null;
        if ($actor->is17bStaff()) {
            $forcedEntreprise = $managedClientContext->getSelectedManagedEntreprise($actor);
            $forcedEntrepriseIds = $managedClientContext->getForcedEntrepriseIds($actor);
            if ($actor->is17bUser() && !$forcedEntreprise instanceof Entreprise && $actor->getManagedEntrepriseIds() === []) {
                $this->addFlash('error', 'Aucune entreprise cliente n’est attribuée à votre compte.');

                return $this->redirectToRoute('app_home');
            }
            if ($actor->is17bAdmin() && $managedClientContext->isMineScope($actor) && $actor->getManagedEntrepriseIds() === []) {
                $this->addFlash('error', 'Aucun client rattaché. Configurez-les dans Mon compte.');

                return $this->redirectToRoute('app_account');
            }
        } elseif ($actor->isCustomerActor()) {
            $forcedEntreprise = $entrepriseContext->getCurrentEntreprise();
            $forcedEntrepriseIds = $customerEntrepriseContext->getForcedEntrepriseIds($actor);
        }

        $isAdminListView = $actor->is17bStaff() || $actor->isCustomerActor();
        $showListFilters = $actor->is17bStaff();
        $credits = $timeCreditRepository->findAccessibleForUser($actor, $forcedEntreprise, $forcedEntrepriseIds);
        $availableEntreprises = [];
        $availableCategories = [];
        $searchSuggestions = [];
        foreach ($credits as $credit) {
            $entreprise = $credit->getEntreprise();
            if ($entreprise !== null) {
                $availableEntreprises[$entreprise->getId() ?? 0] = $entreprise->getName();
            }
            $category = $credit->getCategory();
            if ($category !== null) {
                $availableCategories[$category->getId() ?? 0] = $category->getName();
            }
            foreach ([$credit->getTitle(), $credit->getDossierNumber(), $entreprise?->getName(), $category?->getName()] as $suggestion) {
                $suggestion = trim((string) $suggestion);
                if ($suggestion !== '') {
                    $searchSuggestions[$suggestion] = $suggestion;
                }
            }
        }
        asort($availableEntreprises, SORT_NATURAL | SORT_FLAG_CASE);
        asort($availableCategories, SORT_NATURAL | SORT_FLAG_CASE);
        natcasesort($searchSuggestions);
        $searchSuggestions = array_values($searchSuggestions);

        $preferredEntrepriseIds = $actor->is17bAdmin() ? $actor->getManagedEntrepriseIds() : [];
        $showMineFilter = $actor->is17bAdmin() && $preferredEntrepriseIds !== [];
        $preferredEntreprises = [];
        $otherEntreprises = [];
        if ($showMineFilter) {
            $preferredIdMap = array_fill_keys($preferredEntrepriseIds, true);
            foreach ($availableEntreprises as $id => $name) {
                if (isset($preferredIdMap[$id])) {
                    $preferredEntreprises[$id] = $name;
                } else {
                    $otherEntreprises[$id] = $name;
                }
            }
        }

        $filterEntrepriseRaw = '';
        $search = '';
        $categoryFilter = 0;
        $statusFilter = 'all';
        $sort = 'remaining';
        $direction = 'desc';
        if ($isAdminListView) {
            $sort = (string) $request->query->get('sort', 'remaining');
            $direction = strtolower((string) $request->query->get('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
            $allowedSorts = ['created_at', 'title', 'entreprise', 'category', 'dossier', 'total', 'remaining', 'status'];
            if (!\in_array($sort, $allowedSorts, true)) {
                $sort = 'remaining';
            }

            if ($showListFilters) {
                $search = trim((string) $request->query->get('q', ''));
                $filterEntrepriseRaw = trim((string) $request->query->get('entreprise', ''));
                $mineFilter = $showMineFilter && $filterEntrepriseRaw === ManagedClientContext::SWITCHER_VALUE_MINE;
                $entrepriseFilter = (!$mineFilter && ctype_digit($filterEntrepriseRaw)) ? (int) $filterEntrepriseRaw : 0;
                if ($mineFilter) {
                    $filterEntrepriseRaw = ManagedClientContext::SWITCHER_VALUE_MINE;
                } elseif ($entrepriseFilter > 0) {
                    $filterEntrepriseRaw = (string) $entrepriseFilter;
                } else {
                    $filterEntrepriseRaw = '';
                }
                $categoryFilter = (int) $request->query->get('category', 0);
                $statusFilter = (string) $request->query->get('status', 'all');
                $mineIdMap = $mineFilter ? array_fill_keys($preferredEntrepriseIds, true) : [];

                $credits = array_values(array_filter($credits, static function (TimeCredit $credit) use (
                    $search,
                    $entrepriseFilter,
                    $mineFilter,
                    $mineIdMap,
                    $categoryFilter,
                    $statusFilter,
                ): bool {
                    $entrepriseId = $credit->getEntreprise()?->getId();
                    if ($mineFilter) {
                        if ($entrepriseId === null || !isset($mineIdMap[$entrepriseId])) {
                            return false;
                        }
                    } elseif ($entrepriseFilter > 0 && $entrepriseId !== $entrepriseFilter) {
                        return false;
                    }
                    if ($categoryFilter > 0 && $credit->getCategory()?->getId() !== $categoryFilter) {
                        return false;
                    }
                    if ($statusFilter === 'active' && $credit->isArchived()) {
                        return false;
                    }
                    if ($statusFilter === 'archived' && !$credit->isArchived()) {
                        return false;
                    }
                    if ($search === '') {
                        return true;
                    }

                    $haystack = mb_strtolower(implode(' ', array_filter([
                        $credit->getTitle(),
                        $credit->getDossierNumber(),
                        $credit->getEntreprise()?->getName(),
                        $credit->getCategory()?->getName(),
                    ])));

                    return str_contains($haystack, mb_strtolower($search));
                }));
            }

            usort($credits, static function (TimeCredit $left, TimeCredit $right) use ($sort, $direction): int {
                // Ouverts (non archivés) toujours en tête, sauf tri explicite sur le statut.
                if ($sort !== 'status') {
                    $archivedCmp = ((int) $left->isArchived()) <=> ((int) $right->isArchived());
                    if ($archivedCmp !== 0) {
                        return $archivedCmp;
                    }
                }

                $result = match ($sort) {
                    'title' => strcasecmp($left->getTitle(), $right->getTitle()),
                    'entreprise' => strcasecmp((string) $left->getEntreprise()?->getName(), (string) $right->getEntreprise()?->getName()),
                    'category' => strcasecmp((string) $left->getCategory()?->getName(), (string) $right->getCategory()?->getName()),
                    'dossier' => strcasecmp((string) $left->getDossierNumber(), (string) $right->getDossierNumber()),
                    'total' => $left->getTotalMinutes() <=> $right->getTotalMinutes(),
                    'remaining' => $left->getRemainingMinutes() <=> $right->getRemainingMinutes(),
                    'status' => ((int) $left->isArchived()) <=> ((int) $right->isArchived()),
                    default => $left->getCreatedAt() <=> $right->getCreatedAt(),
                };

                if ($result === 0 && $sort !== 'remaining') {
                    // À égalité : plus de temps restant d'abord.
                    return $right->getRemainingMinutes() <=> $left->getRemainingMinutes();
                }

                return $direction === 'asc' ? $result : -$result;
            });
        }

        return $this->render('time_credit/index.html.twig', [
            'credits' => $credits,
            'is_admin_list_view' => $isAdminListView,
            'show_list_filters' => $showListFilters,
            'search_query' => $showListFilters ? $search : '',
            'filter_entreprise' => $showListFilters ? $filterEntrepriseRaw : '',
            'filter_category' => $showListFilters ? $categoryFilter : 0,
            'filter_status' => $showListFilters ? $statusFilter : 'all',
            'sort_field' => $isAdminListView ? $sort : 'remaining',
            'sort_direction' => $isAdminListView ? $direction : 'desc',
            'available_entreprises' => $availableEntreprises,
            'preferred_entreprises' => $preferredEntreprises,
            'other_entreprises' => $otherEntreprises,
            'show_mine_filter' => $showMineFilter,
            'available_categories' => $availableCategories,
            'search_suggestions' => $showListFilters ? $searchSuggestions : [],
        ]);
    }

    #[Route('/intervention', name: 'time_credit_intervention_quick_page', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_17B_ADMIN") or is_granted("ROLE_17B_USER")'))]
    public function interventionQuickPage(
        Request $request,
        ManagedClientContext $managedClientContext,
        TimeCreditRepository $timeCreditRepository,
    ): Response {
        $returnTo = (string) ($request->query->get('return_to') ?? $this->generateUrl('admin_dashboard'));
        $context = $this->buildInterventionSelectorContext(
            $managedClientContext,
            $timeCreditRepository,
            $returnTo,
            redirectSingleCredit: true,
        );

        if ($context['single_credit'] instanceof TimeCredit) {
            return $this->redirectToRoute('time_credit_intervention_new', [
                'id' => $context['single_credit']->getId(),
                'return_to' => $returnTo,
            ]);
        }

        if ($context['form'] === null) {
            return $this->render('time_credit/intervention_quick_page.html.twig', [
                'return_to' => $returnTo,
                'selected_entreprise' => $context['selected_entreprise'],
            ]);
        }

        return $this->render('time_credit/intervention_quick_page.html.twig', [
            'return_to' => $returnTo,
            'form' => $context['form'],
            'selected_entreprise' => $context['selected_entreprise'],
            'has_available_credits' => true,
            'fixed_credit' => $context['fixed_credit'],
        ]);
    }

    #[Route('/interventions/formulaire', name: 'time_credit_intervention_widget', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_17B_ADMIN") or is_granted("ROLE_17B_USER")'))]
    public function interventionWidget(
        Request $request,
        ManagedClientContext $managedClientContext,
        TimeCreditRepository $timeCreditRepository,
    ): Response {
        $returnTo = (string) ($request->query->get('return_to') ?? '/credits-temps');
        $context = $this->buildInterventionSelectorContext(
            $managedClientContext,
            $timeCreditRepository,
            $returnTo,
            redirectSingleCredit: false,
        );

        return $this->render('time_credit/_quick_intervention_form.html.twig', [
            'form' => $context['form'],
            'selected_entreprise' => $context['selected_entreprise'],
            'has_available_credits' => $context['choices'] !== [],
            'fixed_credit' => $context['fixed_credit'],
            'embedded' => true,
        ]);
    }

    #[Route('/interventions/creer', name: 'time_credit_intervention_quick_create', methods: ['POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_17B_ADMIN") or is_granted("ROLE_17B_USER")'))]
    public function quickCreateIntervention(
        Request $request,
        EntityManagerInterface $entityManager,
        ManagedClientContext $managedClientContext,
        TimeCreditRepository $timeCreditRepository,
    ): Response {
        $actor = $this->getUser();
        if (!$actor instanceof User || !$actor->is17bStaff()) {
            throw $this->createAccessDeniedException();
        }

        $selectedEntreprise = $managedClientContext->getSelectedManagedEntreprise($actor);
        if (!$selectedEntreprise instanceof Entreprise) {
            $this->addFlash('error', 'Sélectionnez d’abord une entreprise depuis le tableau de bord.');

            return $this->redirectToRoute('app_home');
        }

        $choices = $timeCreditRepository->findActiveByEntreprise($selectedEntreprise);
        $returnTo = (string) ($request->request->all('time_credit_intervention')['returnTo'] ?? '/credits-temps');
        $formOptions = [
            'return_to' => $returnTo,
            'action' => $this->generateUrl('time_credit_intervention_quick_create'),
        ];
        if (\count($choices) === 1) {
            $formOptions['fixed_time_credit'] = $choices[0];
        } else {
            $formOptions['show_credit_selector'] = true;
            $formOptions['time_credit_choices'] = $choices;
        }
        $form = $this->createForm(TimeCreditInterventionType::class, null, $formOptions);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('error', 'Intervention invalide : vérifiez les champs saisis.');

            return $this->redirect($this->resolveReturnPath($returnTo));
        }

        $credit = $this->resolveInterventionCreditFromForm($form, $timeCreditRepository);
        if (!$credit instanceof TimeCredit) {
            $this->addFlash('error', 'Crédit temps invalide.');

            return $this->redirect($this->resolveReturnPath($returnTo));
        }

        $this->denyAccessUnlessGranted(TimeCreditVoter::INTERVENE, $credit);
        $entityManager->refresh($credit);

        $duration = (int) $form->get('durationMinutes')->getData();
        if ($duration > $credit->getRemainingMinutes()) {
            $this->addFlash(
                'error',
                sprintf(
                    'La durée saisie (%d min) dépasse le solde disponible (%d min). Réduisez la durée ou ajustez le total du crédit.',
                    $duration,
                    $credit->getRemainingMinutes(),
                ),
            );

            return $this->redirect($this->resolveReturnPath($returnTo));
        }

        $error = $this->registerIntervention(
            $entityManager,
            $actor,
            $credit,
            $form->get('occurredAt')->getData(),
            $duration,
            (string) $form->get('description')->getData(),
        );
        if ($error !== null) {
            $this->addFlash('error', $error);

            return $this->redirect($this->resolveReturnPath($returnTo));
        }

        $this->addFlash('success', 'Intervention enregistrée.');

        return $this->redirect($this->resolveReturnPath($returnTo));
    }

    #[Route('/nouveau', name: 'time_credit_new', methods: ['GET', 'POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_17B_ADMIN") or is_granted("ROLE_17B_USER")'))]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        EntrepriseRepository $entrepriseRepository,
        TimeCreditCategoryRepository $categoryRepository,
        ManagedClientContext $managedClientContext,
    ): Response {
        $actor = $this->getUser();
        if (!$actor instanceof User || !$actor->is17bStaff()) {
            throw $this->createAccessDeniedException();
        }

        $selectedEntreprise = $managedClientContext->getSelectedManagedEntreprise($actor);
        if ($actor->is17bUser() && !$selectedEntreprise instanceof Entreprise && $actor->getManagedEntrepriseIds() === []) {
            $this->addFlash('error', 'Aucune entreprise cliente n’est attribuée à votre compte.');

            return $this->redirectToRoute('app_home');
        }

        $allowedEntreprises = ($actor->is17bUser() && $selectedEntreprise instanceof Entreprise)
            ? [$selectedEntreprise]
            : $this->allowedClientEntreprises($actor, $entrepriseRepository);
        if ($allowedEntreprises === []) {
            $this->addFlash('error', 'Aucune entreprise cliente disponible.');

            return $this->redirectToRoute('time_credit_index');
        }

        $credit = new TimeCredit();
        $form = $this->createForm(TimeCreditType::class, $credit, [
            'entreprise_choices' => StaffEntrepriseChoiceHelper::groupForStaff($actor, $allowedEntreprises),
            'category_choices' => $categoryRepository->findAllOrdered(),
            'allow_archive_field' => false,
            'entreprise_searchable' => true,
            'preselected_entreprise' => $selectedEntreprise,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entreprise = $credit->getEntreprise();
            if (!$entreprise instanceof Entreprise || $entreprise->isAgency() || !$this->canActOnEntreprise($actor, $entreprise)) {
                throw $this->createAccessDeniedException();
            }

            $total = $credit->getTotalMinutes();
            if ($total <= 0) {
                $this->addFlash('error', 'Le total doit être strictement positif.');

                return $this->render('time_credit/form.html.twig', [
                    'form' => $form,
                    'title' => 'Nouveau crédit temps',
                    'edit_mode' => false,
                ]);
            }

            $credit->setTitle($this->durationFormatter->creditLabel($total));
            $credit->setRemainingMinutes($total);
            $credit->setArchived(false);
            $credit->setCreatedBy($actor);

            $movement = (new TimeCreditMovement())
                ->setTimeCredit($credit)
                ->setCreatedBy($actor)
                ->setType(TimeCreditMovement::TYPE_ALLOCATION)
                ->setDeltaMinutes($total)
                ->setDescription('Création du crédit temps')
                ->setOccurredAt(new \DateTimeImmutable());
            $credit->addMovement($movement);

            $entityManager->persist($credit);
            $entityManager->flush();
            $this->addFlash('success', 'Crédit temps créé.');

            return $this->redirectToRoute('time_credit_show', ['id' => $credit->getId()]);
        }

        return $this->render('time_credit/form.html.twig', [
            'form' => $form,
            'title' => 'Nouveau crédit temps',
        ]);
    }

    #[Route('/{id}', name: 'time_credit_show', methods: ['GET'])]
    public function show(TimeCredit $credit, TimeCreditMovementRepository $movementRepository): Response
    {
        $this->denyAccessUnlessGranted(TimeCreditVoter::VIEW, $credit);

        return $this->render('time_credit/show.html.twig', [
            'credit' => $credit,
            'movements' => $movementRepository->findByCreditOrdered($credit),
            'allocation_count' => $movementRepository->countAllocations($credit),
            'intervention_count' => $movementRepository->countInterventions($credit),
        ]);
    }

    #[Route('/{id}/modifier', name: 'time_credit_edit', methods: ['GET', 'POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_17B_ADMIN") or is_granted("ROLE_17B_USER")'))]
    public function edit(
        Request $request,
        TimeCredit $credit,
        EntityManagerInterface $entityManager,
        TimeCreditCategoryRepository $categoryRepository,
        TimeCreditMovementRepository $movementRepository,
    ): Response {
        $this->denyAccessUnlessGranted(TimeCreditVoter::MANAGE, $credit);

        $originalTotal = $credit->getTotalMinutes();
        $originalRemaining = $credit->getRemainingMinutes();
        $consumedMinutes = max(0, $originalTotal - $originalRemaining);

        $form = $this->createForm(TimeCreditType::class, $credit, [
            'entreprise_choices' => [$credit->getEntreprise()],
            'category_choices' => $categoryRepository->findAllOrdered(),
            'allow_archive_field' => true,
            'lock_total_field' => false,
            'entreprise_searchable' => false,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $actor = $this->getUser();
            if (!$actor instanceof User) {
                throw $this->createAccessDeniedException();
            }

            $newTotal = (int) $form->get('totalMinutes')->getData();
            $error = $this->applyTotalChange(
                $credit,
                $actor,
                $newTotal,
                $originalTotal,
                $originalRemaining,
                $movementRepository,
            );
            if ($error !== null) {
                $this->addFlash('error', $error);

                return $this->render('time_credit/form.html.twig', [
                    'form' => $form,
                    'title' => 'Modifier le crédit temps',
                    'edit_mode' => true,
                    'consumed_minutes' => $consumedMinutes,
                ]);
            }

            $entityManager->flush();
            $this->timeCreditUsageAlertService->evaluateAfterBalanceChange($credit);
            $this->addFlash('success', 'Le crédit temps a bien été mis à jour.');

            return $this->redirectToRoute('time_credit_show', ['id' => $credit->getId()]);
        }

        return $this->render('time_credit/form.html.twig', [
            'form' => $form,
            'title' => 'Modifier le crédit temps',
            'edit_mode' => true,
            'consumed_minutes' => $consumedMinutes,
        ]);
    }

    #[Route('/{id}/archiver', name: 'time_credit_archive', methods: ['POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_17B_ADMIN") or is_granted("ROLE_17B_USER")'))]
    public function archive(Request $request, TimeCredit $credit, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted(TimeCreditVoter::MANAGE, $credit);

        if (!$this->isCsrfTokenValid('archive_time_credit'.$credit->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if ($credit->isArchived()) {
            $this->addFlash('success', 'Ce crédit temps est déjà terminé.');

            return $this->redirectToRoute('time_credit_index');
        }

        $credit->setArchived(true);
        $entityManager->flush();
        $this->addFlash('success', 'Crédit temps marqué comme terminé.');

        return $this->redirectToRoute('time_credit_index');
    }

    #[Route('/{id}/supprimer', name: 'time_credit_delete', methods: ['POST'])]
    #[IsGranted('ROLE_17B_ADMIN')]
    public function delete(Request $request, TimeCredit $credit, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted(TimeCreditVoter::MANAGE, $credit);

        if (!$this->isCsrfTokenValid('delete_time_credit'.$credit->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $entityManager->remove($credit);
        $entityManager->flush();
        $this->addFlash('success', 'Crédit temps supprimé.');

        return $this->redirectToRoute('time_credit_index');
    }

    #[Route('/{id}/intervention', name: 'time_credit_intervention_new', methods: ['GET', 'POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_17B_ADMIN") or is_granted("ROLE_17B_USER")'))]
    public function newIntervention(Request $request, TimeCredit $credit, EntityManagerInterface $entityManager): Response
    {
        $this->denyAccessUnlessGranted(TimeCreditVoter::INTERVENE, $credit);

        $returnTo = (string) ($request->query->get('return_to') ?? '');
        $cancelUrl = $returnTo !== '' ? $returnTo : $this->generateUrl('time_credit_show', ['id' => $credit->getId()]);

        $entityManager->refresh($credit);

        $form = $this->createForm(TimeCreditInterventionType::class, null, [
            'return_to' => $returnTo !== '' ? $returnTo : null,
            'time_credit_for_validation' => $credit,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $actor = $this->getUser();
            if (!$actor instanceof User) {
                throw $this->createAccessDeniedException();
            }

            $error = $this->registerIntervention(
                $entityManager,
                $actor,
                $credit,
                $form->get('occurredAt')->getData(),
                (int) $form->get('durationMinutes')->getData(),
                (string) $form->get('description')->getData(),
            );
            if ($error !== null) {
                $this->addFlash('error', $error);

                return $this->render('time_credit/intervention_form.html.twig', [
                    'form' => $form,
                    'credit' => $credit,
                    'cancel_url' => $cancelUrl,
                ]);
            }

            $this->addFlash('success', 'Intervention enregistrée.');

            return $this->redirect($this->resolveReturnPath($returnTo !== '' ? $returnTo : $this->generateUrl('time_credit_show', ['id' => $credit->getId()])));
        }

        return $this->render('time_credit/intervention_form.html.twig', [
            'form' => $form,
            'credit' => $credit,
            'cancel_url' => $cancelUrl,
        ]);
    }

    #[Route('/{id}/intervention/{movementId}/modifier', name: 'time_credit_intervention_edit', requirements: ['movementId' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_17B_ADMIN") or is_granted("ROLE_17B_USER")'))]
    public function editIntervention(
        Request $request,
        TimeCredit $credit,
        int $movementId,
        TimeCreditMovementRepository $movementRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessGranted(TimeCreditVoter::INTERVENE, $credit);

        $movement = $this->resolveInterventionMovement($credit, $movementId, $movementRepository);
        $this->denyAccessUnlessGranted(TimeCreditMovementVoter::MANAGE_INTERVENTION, $movement);

        $cancelUrl = $this->generateUrl('time_credit_show', ['id' => $credit->getId()]);
        $entityManager->refresh($credit);
        $availableMinutes = $credit->getRemainingMinutes() + abs($movement->getDeltaMinutes());

        $form = $this->createForm(TimeCreditInterventionType::class, null, [
            'initial_movement' => $movement,
            'time_credit_for_validation' => $credit,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $error = $this->updateIntervention(
                $entityManager,
                $credit,
                $movement,
                $form->get('occurredAt')->getData(),
                (int) $form->get('durationMinutes')->getData(),
                (string) $form->get('description')->getData(),
            );
            if ($error !== null) {
                $this->addFlash('error', $error);

                return $this->render('time_credit/intervention_form.html.twig', [
                    'form' => $form,
                    'credit' => $credit,
                    'cancel_url' => $cancelUrl,
                    'available_minutes' => $availableMinutes,
                    'is_edit_mode' => true,
                    'movement' => $movement,
                ]);
            }

            $this->addFlash('success', 'Intervention mise à jour.');

            return $this->redirectToRoute('time_credit_show', ['id' => $credit->getId()]);
        }

        return $this->render('time_credit/intervention_form.html.twig', [
            'form' => $form,
            'credit' => $credit,
            'cancel_url' => $cancelUrl,
            'available_minutes' => $availableMinutes,
            'is_edit_mode' => true,
            'movement' => $movement,
        ]);
    }

    #[Route('/{id}/mouvement/{movementId}/supprimer', name: 'time_credit_movement_delete', requirements: ['movementId' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_17B_ADMIN')]
    public function deleteMovement(
        Request $request,
        TimeCredit $credit,
        int $movementId,
        TimeCreditMovementRepository $movementRepository,
        TimeCreditBalanceRecalculator $balanceRecalculator,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessGranted(TimeCreditVoter::MANAGE, $credit);

        $movement = $movementRepository->find($movementId);
        if (
            !$movement instanceof TimeCreditMovement
            || $movement->getTimeCredit()?->getId() !== $credit->getId()
            || $movement->getType() === TimeCreditMovement::TYPE_INTERVENTION
        ) {
            throw $this->createNotFoundException('Mouvement introuvable.');
        }

        if (!$this->isCsrfTokenValid('delete_time_credit_movement'.$movement->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if (
            $movement->getType() === TimeCreditMovement::TYPE_ALLOCATION
            && $movementRepository->countAllocations($credit) <= 1
        ) {
            $this->addFlash('error', 'Impossible de supprimer la seule ligne d’allocation du crédit.');

            return $this->redirectToRoute('time_credit_show', ['id' => $credit->getId()]);
        }

        $entityManager->remove($movement);
        $entityManager->flush();
        $balanceRecalculator->recalculate($credit);
        $entityManager->flush();
        $this->timeCreditUsageAlertService->evaluateAfterBalanceChange($credit);

        $this->addFlash('success', 'Ligne d’historique supprimée. Total et solde ont été recalculés.');

        return $this->redirectToRoute('time_credit_show', ['id' => $credit->getId()]);
    }

    #[Route('/{id}/intervention/{movementId}/supprimer', name: 'time_credit_intervention_delete', requirements: ['movementId' => '\d+'], methods: ['POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_17B_ADMIN") or is_granted("ROLE_17B_USER")'))]
    public function deleteIntervention(
        Request $request,
        TimeCredit $credit,
        int $movementId,
        TimeCreditMovementRepository $movementRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessGranted(TimeCreditVoter::INTERVENE, $credit);

        $movement = $this->resolveInterventionMovement($credit, $movementId, $movementRepository);
        $this->denyAccessUnlessGranted(TimeCreditMovementVoter::MANAGE_INTERVENTION, $movement);

        if (!$this->isCsrfTokenValid('delete_time_credit_intervention'.$movement->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $duration = abs($movement->getDeltaMinutes());
        $credit->setRemainingMinutes($credit->getRemainingMinutes() + $duration);
        $credit->setArchived($credit->getRemainingMinutes() <= 0);
        $entityManager->remove($movement);
        $entityManager->flush();
        $this->timeCreditUsageAlertService->evaluateAfterBalanceChange($credit);

        $this->addFlash('success', 'Intervention supprimée.');

        return $this->redirectToRoute('time_credit_show', ['id' => $credit->getId()]);
    }

    /**
     * @return list<Entreprise>
     */
    private function allowedClientEntreprises(User $actor, EntrepriseRepository $entrepriseRepository): array
    {
        if ($actor->is17bAdmin()) {
            return $entrepriseRepository->findNonAgencyOrdered();
        }

        if ($actor->is17bUser()) {
            return $entrepriseRepository->findNonAgencyByIdsOrdered($actor->getManagedEntrepriseIds());
        }

        return [];
    }

    private function canActOnEntreprise(User $actor, Entreprise $entreprise): bool
    {
        if ($actor->is17bAdmin()) {
            return !$entreprise->isAgency();
        }

        if ($actor->is17bUser()) {
            return $actor->managesEntreprise($entreprise);
        }

        return false;
    }

    private function isCreditStarted(TimeCredit $credit): bool
    {
        return $credit->getRemainingMinutes() < $credit->getTotalMinutes();
    }

    private function applyTotalChange(
        TimeCredit $credit,
        User $actor,
        int $newTotal,
        int $originalTotal,
        int $originalRemaining,
        TimeCreditMovementRepository $movementRepository,
    ): ?string {
        if ($newTotal <= 0) {
            return 'Le total doit être strictement positif.';
        }

        if ($newTotal === $originalTotal) {
            return null;
        }

        $consumed = max(0, $originalTotal - $originalRemaining);
        if ($newTotal < $consumed) {
            return sprintf(
                'Le total ne peut pas être inférieur au temps déjà consommé (%d min).',
                $consumed,
            );
        }

        $credit->setTotalMinutes($newTotal);
        $credit->setRemainingMinutes($newTotal - $consumed);
        $credit->setTitle($this->durationFormatter->creditLabel($newTotal));
        $credit->setArchived($credit->getRemainingMinutes() <= 0);

        $hasInterventions = $movementRepository->countInterventions($credit) > 0;
        if ($consumed === 0 && !$hasInterventions) {
            $allocation = $movementRepository->findInitialAllocation($credit);
            if ($allocation instanceof TimeCreditMovement) {
                $allocation->setDeltaMinutes($newTotal);
            }

            return null;
        }

        $adjustment = (new TimeCreditMovement())
            ->setTimeCredit($credit)
            ->setCreatedBy($actor)
            ->setType(TimeCreditMovement::TYPE_ADJUSTMENT)
            ->setDeltaMinutes($newTotal - $originalTotal)
            ->setDescription('Ajustement du total du crédit temps')
            ->setOccurredAt(new \DateTimeImmutable());
        $credit->addMovement($adjustment);

        return null;
    }

    private function resolveReturnPath(string $path): string
    {
        if ($path !== '' && str_starts_with($path, '/')) {
            return $path;
        }

        return $this->generateUrl('time_credit_index');
    }

    /**
     * @return array{
     *     selected_entreprise: ?Entreprise,
     *     choices: list<TimeCredit>,
     *     single_credit: ?TimeCredit,
     *     form: ?\Symfony\Component\Form\FormInterface
     * }
     */
    private function buildInterventionSelectorContext(
        ManagedClientContext $managedClientContext,
        TimeCreditRepository $timeCreditRepository,
        ?string $returnTo = null,
        bool $redirectSingleCredit = false,
    ): array {
        $actor = $this->getUser();
        if (!$actor instanceof User || !$actor->is17bStaff()) {
            throw $this->createAccessDeniedException();
        }

        $selectedEntreprise = $managedClientContext->getSelectedManagedEntreprise($actor);
        $choices = $selectedEntreprise instanceof Entreprise
            ? $timeCreditRepository->findActiveByEntreprise($selectedEntreprise)
            : [];
        $singleCredit = \count($choices) === 1 ? $choices[0] : null;

        if ($selectedEntreprise === null || $choices === []) {
            return [
                'selected_entreprise' => $selectedEntreprise,
                'choices' => $choices,
                'single_credit' => $singleCredit,
                'fixed_credit' => null,
                'form' => null,
            ];
        }

        if ($redirectSingleCredit && $singleCredit instanceof TimeCredit) {
            return [
                'selected_entreprise' => $selectedEntreprise,
                'choices' => $choices,
                'single_credit' => $singleCredit,
                'fixed_credit' => null,
                'form' => null,
            ];
        }

        $formOptions = [
            'return_to' => $returnTo,
            'action' => $this->generateUrl('time_credit_intervention_quick_create'),
        ];
        if ($singleCredit instanceof TimeCredit) {
            $formOptions['fixed_time_credit'] = $singleCredit;
            $formOptions['time_credit_for_validation'] = $singleCredit;
        } else {
            $formOptions['show_credit_selector'] = true;
            $formOptions['time_credit_choices'] = $choices;
        }

        $form = $this->createForm(TimeCreditInterventionType::class, null, $formOptions);

        return [
            'selected_entreprise' => $selectedEntreprise,
            'choices' => $choices,
            'single_credit' => $singleCredit,
            'fixed_credit' => $singleCredit,
            'form' => $form,
        ];
    }

    private function resolveInterventionCreditFromForm(
        \Symfony\Component\Form\FormInterface $form,
        TimeCreditRepository $timeCreditRepository,
    ): ?TimeCredit {
        if ($form->has('timeCredit')) {
            $credit = $form->get('timeCredit')->getData();

            return $credit instanceof TimeCredit ? $credit : null;
        }

        if ($form->has('timeCreditId')) {
            $creditId = (int) $form->get('timeCreditId')->getData();
            if ($creditId <= 0) {
                return null;
            }

            $credit = $timeCreditRepository->find($creditId);

            return $credit instanceof TimeCredit ? $credit : null;
        }

        return null;
    }

    private function registerIntervention(
        EntityManagerInterface $entityManager,
        User $actor,
        TimeCredit $credit,
        mixed $occurredAt,
        int $duration,
        string $description,
    ): ?string {
        if ($duration <= 0) {
            return 'La durée doit être supérieure à 0 minute.';
        }

        $entityManager->refresh($credit);

        $remaining = $credit->getRemainingMinutes();
        if ($duration > $remaining) {
            return sprintf(
                'La durée saisie (%d min) dépasse le solde disponible (%d min). Réduisez la durée ou ajustez le total du crédit.',
                $duration,
                $remaining,
            );
        }

        if (!$occurredAt instanceof \DateTimeImmutable) {
            return 'Date d’intervention invalide.';
        }

        $movement = (new TimeCreditMovement())
            ->setTimeCredit($credit)
            ->setCreatedBy($actor)
            ->setType(TimeCreditMovement::TYPE_INTERVENTION)
            ->setDeltaMinutes(-$duration)
            ->setDescription($description)
            ->setOccurredAt($occurredAt);

        $credit->setRemainingMinutes($credit->getRemainingMinutes() - $duration);
        if ($credit->getRemainingMinutes() <= 0) {
            $credit->setArchived(true);
        }
        $credit->addMovement($movement);
        $entityManager->flush();
        $this->timeCreditUsageAlertService->evaluateAfterBalanceChange($credit);

        return null;
    }

    private function updateIntervention(
        EntityManagerInterface $entityManager,
        TimeCredit $credit,
        TimeCreditMovement $movement,
        mixed $occurredAt,
        int $newDuration,
        string $description,
    ): ?string {
        $previousDuration = abs($movement->getDeltaMinutes());
        if ($newDuration <= 0) {
            return 'La durée doit être supérieure à 0 minute.';
        }

        $maxAllowed = $credit->getRemainingMinutes() + $previousDuration;
        if ($newDuration > $maxAllowed) {
            return sprintf(
                'La durée saisie (%d min) dépasse le solde disponible (%d min). Réduisez la durée ou ajustez le total du crédit.',
                $newDuration,
                $maxAllowed,
            );
        }

        if (!$occurredAt instanceof \DateTimeImmutable) {
            return 'Date d’intervention invalide.';
        }

        $credit->setRemainingMinutes($credit->getRemainingMinutes() + $previousDuration - $newDuration);
        $movement
            ->setDeltaMinutes(-$newDuration)
            ->setOccurredAt($occurredAt)
            ->setDescription($description);

        $credit->setArchived($credit->getRemainingMinutes() <= 0);
        $entityManager->flush();
        $this->timeCreditUsageAlertService->evaluateAfterBalanceChange($credit);

        return null;
    }

    private function resolveInterventionMovement(
        TimeCredit $credit,
        int $movementId,
        TimeCreditMovementRepository $movementRepository,
    ): TimeCreditMovement {
        $movement = $movementRepository->find($movementId);
        if (
            !$movement instanceof TimeCreditMovement
            || $movement->getTimeCredit()?->getId() !== $credit->getId()
            || $movement->getType() !== TimeCreditMovement::TYPE_INTERVENTION
        ) {
            throw $this->createNotFoundException('Intervention introuvable.');
        }

        return $movement;
    }
}
