<?php

namespace App\Controller\Seo;

use App\Entity\SeoAccompaniment;
use App\Form\Seo\SeoAccompanimentForm;
use App\Repository\EntrepriseRepository;
use App\Repository\SeoAccompanimentRepository;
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
    public function index(SeoAccompanimentRepository $accompanimentRepository): Response
    {
        return $this->render('seo/accompaniment/index.html.twig', [
            'accompaniments' => $accompanimentRepository->findAllWithEntrepriseOrdered(),
        ]);
    }

    #[Route('/nouveau', name: 'seo_accompaniment_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        EntrepriseRepository $entrepriseRepository,
        SeoAccompanimentRepository $accompanimentRepository,
    ): Response {
        $accompaniment = new SeoAccompaniment();
        $form = $this->createForm(SeoAccompanimentForm::class, $accompaniment, [
            'with_entreprise' => true,
            'entreprise_choices' => $entrepriseRepository->findNonAgencyOrdered(),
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

            return $this->redirectToRoute('seo_accompaniment_index');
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
    ): Response {
        $form = $this->createForm(SeoAccompanimentForm::class, $accompaniment, [
            'with_entreprise' => false,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $accompaniment->touch();
            $entityManager->flush();
            $this->addFlash('success', 'Accompagnement SEO mis à jour.');

            return $this->redirectToRoute('seo_accompaniment_index');
        }

        return $this->render('seo/accompaniment/form.html.twig', [
            'form' => $form,
            'title' => 'Modifier l’accompagnement SEO',
            'accompaniment' => $accompaniment,
        ]);
    }
}
