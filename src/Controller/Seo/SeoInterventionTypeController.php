<?php

namespace App\Controller\Seo;

use App\Entity\SeoInterventionType;
use App\Form\Seo\SeoInterventionTypeForm;
use App\Repository\SeoInterventionTypeRepository;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/seo/types')]
#[IsGranted('ROLE_17B_SEO')]
final class SeoInterventionTypeController extends AbstractController
{
    #[Route('', name: 'seo_type_index', methods: ['GET'])]
    public function index(SeoInterventionTypeRepository $typeRepository): Response
    {
        return $this->render('seo/type/index.html.twig', [
            'types' => $typeRepository->findAllOrdered(),
        ]);
    }

    #[Route('/nouveau', name: 'seo_type_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, UserRepository $userRepository): Response
    {
        $type = new SeoInterventionType();
        $form = $this->createForm(SeoInterventionTypeForm::class, $type, [
            'staff_choices' => $userRepository->find17bStaffExcluding(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($type);
            try {
                $entityManager->flush();
            } catch (UniqueConstraintViolationException) {
                $this->addFlash('error', 'Ce type existe déjà.');

                return $this->render('seo/type/form.html.twig', [
                    'form' => $form,
                    'title' => 'Nouveau type SEO',
                ]);
            }
            $this->addFlash('success', 'Type créé.');

            return $this->redirectToRoute('seo_type_index');
        }

        return $this->render('seo/type/form.html.twig', [
            'form' => $form,
            'title' => 'Nouveau type SEO',
        ]);
    }

    #[Route('/{id}/modifier', name: 'seo_type_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        SeoInterventionType $type,
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
    ): Response {
        $form = $this->createForm(SeoInterventionTypeForm::class, $type, [
            'staff_choices' => $userRepository->find17bStaffExcluding(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->flush();
            } catch (UniqueConstraintViolationException) {
                $this->addFlash('error', 'Ce type existe déjà.');

                return $this->render('seo/type/form.html.twig', [
                    'form' => $form,
                    'title' => 'Modifier le type SEO',
                ]);
            }
            $this->addFlash('success', 'Type mis à jour.');

            return $this->redirectToRoute('seo_type_index');
        }

        return $this->render('seo/type/form.html.twig', [
            'form' => $form,
            'title' => 'Modifier le type SEO',
        ]);
    }

    #[Route('/{id}/supprimer', name: 'seo_type_delete', methods: ['POST'])]
    public function delete(Request $request, SeoInterventionType $type, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('delete_seo_type'.$type->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if (!$type->getInterventions()->isEmpty()) {
            $this->addFlash('error', 'Impossible de supprimer : ce type est utilisé par des interventions.');

            return $this->redirectToRoute('seo_type_index');
        }

        $entityManager->remove($type);
        $entityManager->flush();
        $this->addFlash('success', 'Type supprimé.');

        return $this->redirectToRoute('seo_type_index');
    }
}
