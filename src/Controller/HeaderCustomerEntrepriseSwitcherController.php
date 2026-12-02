<?php

namespace App\Controller;

use App\Entity\Entreprise;
use App\Entity\User;
use App\Repository\EntrepriseRepository;
use App\Tenant\CustomerEntrepriseContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class HeaderCustomerEntrepriseSwitcherController extends AbstractController
{
    #[Route('/_header/customer-entreprise-switcher', name: 'header_customer_entreprise_switcher', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_CUSTOMER_ADMIN") or is_granted("ROLE_CUSTOMER_USER")'))]
    public function widget(
        Request $request,
        CustomerEntrepriseContext $customerEntrepriseContext,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User || !$user->isCustomerActor()) {
            return new Response('');
        }

        $entreprises = $customerEntrepriseContext->getSwitchableEntreprises($user);
        if (\count($entreprises) < 2) {
            return new Response('');
        }

        return $this->render('header/_customer_entreprise_switcher.html.twig', [
            'entreprises' => $entreprises,
            'selected_entreprise' => $customerEntrepriseContext->getSelectedEntreprise($user),
            'all_scope' => $customerEntrepriseContext->isAllScope($user),
            'return_to' => (string) $request->query->get('return_to', '/'),
        ]);
    }

    #[Route('/customer/entreprise/activate', name: 'customer_entreprise_activate_switcher', methods: ['POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_CUSTOMER_ADMIN") or is_granted("ROLE_CUSTOMER_USER")'))]
    public function activate(
        Request $request,
        EntrepriseRepository $entrepriseRepository,
        CustomerEntrepriseContext $customerEntrepriseContext,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User || !$user->isCustomerActor()) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('activate_customer_entreprise_switcher', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $rawEntrepriseId = trim((string) $request->request->get('entreprise_id', ''));
        if ($rawEntrepriseId === CustomerEntrepriseContext::SWITCHER_VALUE_ALL) {
            try {
                $customerEntrepriseContext->setAllScope($user);
            } catch (\InvalidArgumentException) {
                $this->addFlash('error', 'Vue globale non disponible.');

                return $this->redirectToRoute('app_home');
            }
            $this->addFlash('success', 'Vue : toutes les entreprises.');

            return $this->redirectToRoute('app_home');
        }

        $entrepriseId = (int) $rawEntrepriseId;
        $entreprise = $entrepriseId > 0 ? $entrepriseRepository->find($entrepriseId) : null;

        if (!$entreprise instanceof Entreprise || !$user->canAccessEntreprise($entreprise)) {
            $this->addFlash('error', 'Entreprise non autorisée.');

            return $this->redirectToRoute('app_home');
        }

        $customerEntrepriseContext->setSelectedEntreprise($user, $entreprise);
        $this->addFlash('success', sprintf('Entreprise active : %s', $entreprise->getName()));

        return $this->redirectToRoute('app_home');
    }
}
