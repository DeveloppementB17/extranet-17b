<?php

namespace App\Controller;

use App\Document\DocumentUploadPolicy;
use App\Entity\Document;
use App\Entity\Entreprise;
use App\Entity\User;
use App\Form\DocumentEditType;
use App\Form\StaffEntrepriseChoiceHelper;
use App\Repository\DocumentCategoryRepository;
use App\Repository\DocumentRepository;
use App\Repository\EntrepriseRepository;
use App\Security\Voter\DocumentVoter;
use App\Tenant\CustomerEntrepriseContext;
use App\Tenant\EntrepriseContext;
use App\Tenant\ManagedClientContext;
use App\Storage\DocumentStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/documents')]
final class DocumentController extends AbstractController
{
    #[Route('', name: 'document_index', methods: ['GET'])]
    public function index(
        Request $request,
        DocumentRepository $documentRepository,
        DocumentCategoryRepository $categoryRepository,
        ManagedClientContext $managedClientContext,
        EntrepriseContext $entrepriseContext,
        CustomerEntrepriseContext $customerEntrepriseContext,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $forcedEntreprise = null;
        $forcedEntrepriseIds = null;
        if ($user->is17bStaff()) {
            $forcedEntreprise = $managedClientContext->getSelectedManagedEntreprise($user);
            $forcedEntrepriseIds = $managedClientContext->getForcedEntrepriseIds($user);
            if ($user->is17bUser() && !$forcedEntreprise instanceof Entreprise && $user->getManagedEntrepriseIds() === []) {
                $this->addFlash('error', 'Aucune entreprise cliente n’est attribuée à votre compte.');

                return $this->redirectToRoute('app_home');
            }
            if ($user->is17bAdmin() && $managedClientContext->isMineScope($user) && $user->getManagedEntrepriseIds() === []) {
                $this->addFlash('error', 'Aucun client rattaché. Configurez-les dans Mon compte.');

                return $this->redirectToRoute('app_account');
            }
        } elseif ($user->isCustomerActor()) {
            $forcedEntreprise = $entrepriseContext->getCurrentEntreprise();
            $forcedEntrepriseIds = $customerEntrepriseContext->getForcedEntrepriseIds($user);
        }

        $documents = $documentRepository->findAccessibleForUser($user, $forcedEntreprise, $forcedEntrepriseIds, 'fichiers');
        $availableEntreprises = [];
        $availableCategories = [];
        foreach ($documents as $document) {
            $entreprise = $document->getEntreprise();
            if ($entreprise !== null) {
                $availableEntreprises[$entreprise->getId() ?? 0] = $entreprise->getName();
            }
            $category = $document->getCategory();
            if ($category !== null) {
                $availableCategories[$category->getId() ?? 0] = $category->getName();
            }
        }
        asort($availableEntreprises, SORT_NATURAL | SORT_FLAG_CASE);
        asort($availableCategories, SORT_NATURAL | SORT_FLAG_CASE);
        $isAdminListView = $user->is17bStaff() || $user->isCustomerActor();
        $showListFilters = $user->is17bStaff();
        $search = '';
        $entrepriseFilter = 0;
        $categoryFilter = 0;
        $sort = 'document_date';
        $direction = 'desc';
        if ($isAdminListView) {
            $sort = (string) $request->query->get('sort', 'document_date');
            $direction = strtolower((string) $request->query->get('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

            $allowedSorts = ['document_date', 'created_at', 'title', 'entreprise', 'category'];
            if (!\in_array($sort, $allowedSorts, true)) {
                $sort = 'document_date';
            }

            if ($showListFilters) {
                $search = trim((string) $request->query->get('q', ''));
                $entrepriseFilter = (int) $request->query->get('entreprise', 0);
                $categoryFilter = (int) $request->query->get('category', 0);

                $documents = array_values(array_filter($documents, static function (Document $document) use (
                    $search,
                    $entrepriseFilter,
                    $categoryFilter,
                ): bool {
                    if ($entrepriseFilter > 0 && $document->getEntreprise()?->getId() !== $entrepriseFilter) {
                        return false;
                    }
                    if ($categoryFilter > 0 && $document->getCategory()?->getId() !== $categoryFilter) {
                        return false;
                    }
                    if ($search === '') {
                        return true;
                    }

                    $haystack = mb_strtolower(implode(' ', array_filter([
                        $document->getTitle(),
                        $document->getOriginalName(),
                        $document->getEntreprise()?->getName(),
                        $document->getCategory()?->getName(),
                    ])));

                    return str_contains($haystack, mb_strtolower($search));
                }));
            }

            usort($documents, static function (Document $left, Document $right) use ($sort, $direction): int {
                $result = match ($sort) {
                    'title' => strcasecmp($left->getTitle(), $right->getTitle()),
                    'entreprise' => strcasecmp((string) $left->getEntreprise()?->getName(), (string) $right->getEntreprise()?->getName()),
                    'category' => strcasecmp((string) $left->getCategory()?->getName(), (string) $right->getCategory()?->getName()),
                    'created_at' => $left->getCreatedAt() <=> $right->getCreatedAt(),
                    default => $left->getDocumentDate() <=> $right->getDocumentDate(),
                };

                return $direction === 'asc' ? $result : -$result;
            });
        }

        /** @var array<int|string, list<Document>> $documentsByCategory */
        $documentsByCategory = [];
        foreach ($documents as $document) {
            $key = $document->getCategory()?->getId() ?? 'uncategorized';
            $documentsByCategory[$key] ??= [];
            $documentsByCategory[$key][] = $document;
        }

        return $this->render('document/index.html.twig', [
            'documents' => $documents,
            'documents_by_category' => $documentsByCategory,
            'category_roots' => $categoryRepository->findNonStrategyRoots(),
            'is_admin_list_view' => $isAdminListView,
            'show_list_filters' => $showListFilters,
            'can_upload' => $this->isGranted('ROLE_17B_ADMIN')
                || ($this->isGranted('ROLE_17B_USER') && $user->getManagedEntrepriseIds() !== []),
            'show_client_in_tree' => !$this->isGranted('ROLE_CUSTOMER'),
            'search_query' => $showListFilters ? $search : '',
            'filter_entreprise' => $showListFilters ? $entrepriseFilter : 0,
            'filter_category' => $showListFilters ? $categoryFilter : 0,
            'sort_field' => $isAdminListView ? $sort : 'document_date',
            'sort_direction' => $isAdminListView ? $direction : 'desc',
            'available_entreprises' => $availableEntreprises,
            'available_categories' => $availableCategories,
            'can_bulk_delete' => $user->is17bAdmin() && $isAdminListView,
            'section_title' => 'Fichiers',
            'index_route' => 'document_index',
            'upload_route' => 'document_batch_upload',
            'edit_route' => 'document_edit',
            'bulk_delete_route' => 'document_bulk_delete',
            'show_strategy_columns' => false,
        ]);
    }

    #[Route('/suppression-masse', name: 'document_bulk_delete', methods: ['POST'])]
    public function bulkDelete(
        Request $request,
        DocumentRepository $documentRepository,
        DocumentStorage $storage,
        EntityManagerInterface $entityManager,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User || !$user->is17bAdmin()) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('document_bulk_delete', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        /** @var list<string> $selectedRaw */
        $selectedRaw = array_values($request->request->all('document_ids'));
        $selectedIds = array_values(array_unique(array_filter(array_map('intval', $selectedRaw), static fn (int $id): bool => $id > 0)));
        if ($selectedIds === []) {
            $this->addFlash('error', 'Sélectionnez au moins un document.');

            return $this->redirectToRoute('document_index', $request->query->all());
        }

        $documents = $documentRepository->findBy(['id' => $selectedIds]);
        if ($documents === []) {
            $this->addFlash('error', 'Aucun document trouvé pour la sélection.');

            return $this->redirectToRoute('document_index', $request->query->all());
        }

        $deleted = 0;
        $skipped = 0;
        foreach ($documents as $document) {
            if (!$this->isGranted(DocumentVoter::MANAGE, $document)) {
                ++$skipped;
                continue;
            }

            $this->removeDocumentFile($document, $storage);
            $entityManager->remove($document);
            ++$deleted;
        }

        $entityManager->flush();

        if ($deleted === 0) {
            $this->addFlash('error', 'Aucun document n’a pu être supprimé.');
        } else {
            $message = $deleted === 1
                ? '1 document supprimé.'
                : sprintf('%d documents supprimés.', $deleted);
            if ($skipped > 0) {
                $message .= sprintf(' %d ignoré(s) (droits insuffisants).', $skipped);
            }
            $this->addFlash('success', $message);
        }

        $referer = (string) $request->headers->get('referer', '');
        $redirectRoute = str_contains($referer, '/strategie') ? 'strategie_index' : 'document_index';

        return $this->redirectToRoute($redirectRoute, $request->query->all());
    }

    #[Route('/{id}/edit', name: 'document_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        Document $document,
        DocumentCategoryRepository $categoryRepository,
        DocumentRepository $documentRepository,
        EntrepriseRepository $entrepriseRepository,
        ManagedClientContext $managedClientContext,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessGranted(DocumentVoter::MANAGE, $document);

        $user = $this->getUser();
        if (!$user instanceof User || !$user->is17bStaff()) {
            throw $this->createAccessDeniedException();
        }

        $forcedEntreprise = $managedClientContext->getSelectedManagedEntreprise($user);
        $allowedEntreprises = ($forcedEntreprise instanceof Entreprise && $user->is17bUser())
            ? [$forcedEntreprise]
            : $this->allowedClientEntreprises($user, $entrepriseRepository);
        if ($allowedEntreprises === []) {
            $this->addFlash('error', 'Aucune entreprise cliente disponible.');

            return $this->redirectToRoute('document_index');
        }

        if ($documentRepository->isStrategyDocument($document)) {
            return $this->redirectToRoute('strategie_edit', ['id' => $document->getId()]);
        }

        $form = $this->createForm(DocumentEditType::class, $document, [
            'category_choices' => $this->buildCategoryChoices($categoryRepository),
            'entreprise_choices' => StaffEntrepriseChoiceHelper::groupForStaff($user, $allowedEntreprises),
            'lock_entreprise' => $forcedEntreprise instanceof Entreprise && $user->is17bUser(),
            'strategy_fields' => false,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entreprise = $document->getEntreprise();
            if (!$entreprise instanceof Entreprise || $entreprise->isAgency()) {
                $this->addFlash('error', 'Choisis une entreprise cliente valide.');

                return $this->redirectToRoute('document_edit', ['id' => $document->getId()]);
            }

            if ($user->is17bUser() && !$user->managesEntreprise($entreprise)) {
                throw $this->createAccessDeniedException();
            }

            $entityManager->flush();
            $this->addFlash('success', 'Document mis à jour.');

            return $this->redirectToRoute('document_index');
        }

        return $this->render('document/form.html.twig', [
            'form' => $form,
            'document' => $document,
            'title' => 'Modifier le document',
            'index_route' => 'document_index',
            'section_title' => 'Fichiers',
            'show_strategy_fields' => false,
        ]);
    }

    #[Route('/{id}/preview', name: 'document_preview', methods: ['GET'])]
    public function preview(Document $document, DocumentStorage $storage): Response
    {
        $this->denyAccessUnlessGranted(DocumentVoter::DOWNLOAD, $document);

        if ($document->isExternalLink()) {
            throw $this->createNotFoundException();
        }

        $absolutePath = $storage->resolveAbsolutePath($document);
        if (!is_file($absolutePath)) {
            throw $this->createNotFoundException();
        }

        $previewKind = DocumentUploadPolicy::previewKind($document);
        if ($previewKind === null) {
            throw $this->createNotFoundException();
        }

        $mime = $document->getMimeType() ?: 'application/octet-stream';

        if ($previewKind === 'text') {
            $size = filesize($absolutePath);
            if ($size === false || $size > DocumentUploadPolicy::textPreviewMaxBytes()) {
                throw $this->createNotFoundException('Fichier trop volumineux pour l’aperçu.');
            }

            $content = file_get_contents($absolutePath);
            if ($content === false) {
                throw $this->createNotFoundException();
            }

            $extension = DocumentUploadPolicy::resolveExtension($document);
            if ($extension === 'json' || str_contains(strtolower($mime), 'json')) {
                $decoded = json_decode($content, true);
                if (json_last_error() === \JSON_ERROR_NONE) {
                    $content = json_encode($decoded, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) ?: $content;
                }
            }

            return $this->render('document/preview_text.html.twig', [
                'document' => $document,
                'content' => $content,
            ]);
        }

        $response = new BinaryFileResponse($absolutePath);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $document->getOriginalName() ?: $document->getTitle());
        $response->headers->set('Content-Type', $mime);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'private, max-age=3600');

        return $response;
    }

    #[Route('/{id}/download', name: 'document_download', methods: ['GET'])]
    public function download(Document $document, DocumentStorage $storage): Response
    {
        $this->denyAccessUnlessGranted(DocumentVoter::DOWNLOAD, $document);

        if ($document->isExternalLink()) {
            $target = (string) $document->getExternalUrl();
            $parsed = parse_url($target);
            $scheme = isset($parsed['scheme']) ? strtolower((string) $parsed['scheme']) : '';
            if (!\in_array($scheme, ['http', 'https'], true)) {
                throw $this->createNotFoundException();
            }

            return new RedirectResponse($target);
        }

        $absolutePath = $storage->resolveAbsolutePath($document);
        if (!is_file($absolutePath)) {
            throw $this->createNotFoundException();
        }

        $response = new BinaryFileResponse($absolutePath);
        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $document->getOriginalName() ?: $document->getTitle()
        );
        $mime = $document->getMimeType() ?: 'application/octet-stream';
        $response->headers->set('Content-Type', $mime);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    #[Route('/{id}/delete', name: 'document_delete', methods: ['POST'])]
    public function delete(
        Request $request,
        Document $document,
        DocumentRepository $documentRepository,
        DocumentStorage $storage,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessGranted(DocumentVoter::MANAGE, $document);

        if (!$this->isCsrfTokenValid('delete_document'.$document->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $wasStrategy = $documentRepository->isStrategyDocument($document);
        $this->removeDocumentFile($document, $storage);
        $entityManager->remove($document);
        $entityManager->flush();
        $this->addFlash('success', 'Document supprimé.');

        return $this->redirectToRoute($wasStrategy ? 'strategie_index' : 'document_index');
    }

    private function removeDocumentFile(Document $document, DocumentStorage $storage): void
    {
        if ($document->isExternalLink()) {
            return;
        }

        try {
            $absolutePath = $storage->resolveAbsolutePath($document);
            if (is_file($absolutePath)) {
                @unlink($absolutePath);
            }
        } catch (\InvalidArgumentException) {
            // Rien à supprimer côté disque (données incomplètes/lien externe).
        }
    }

    /**
     * @return array<string, \App\Entity\DocumentCategory>
     */
    private function buildCategoryChoices(
        DocumentCategoryRepository $categoryRepository,
    ): array {
        $choices = [];
        foreach ($categoryRepository->findNonStrategyRoots() as $root) {
            $this->appendCategoryBranchChoices($root, '', $choices);
        }

        return $choices;
    }

    /**
     * @param array<string, \App\Entity\DocumentCategory> $choices
     */
    private function appendCategoryBranchChoices(
        \App\Entity\DocumentCategory $category,
        string $path,
        array &$choices,
    ): void {
        $label = $path.$category->getName();
        $choices[$label] = $category;
        $next = $path === '' ? $category->getName().' / ' : $path.$category->getName().' / ';
        foreach ($category->getChildren() as $child) {
            $this->appendCategoryBranchChoices($child, $next, $choices);
        }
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
}
