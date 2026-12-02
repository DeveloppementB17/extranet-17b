<?php

namespace App\EventSubscriber;

use App\Doctrine\Filter\EntrepriseFilter;
use App\Entity\User;
use App\Tenant\CustomerEntrepriseContext;
use App\Tenant\EntrepriseContext;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class EntrepriseFilterSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EntrepriseContext $entrepriseContext,
        private readonly CustomerEntrepriseContext $customerEntrepriseContext,
        private readonly Security $security,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 10],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $filters = $this->entityManager->getFilters();
        if (!$filters->has('entreprise')) {
            return;
        }

        $user = $this->security->getUser();
        if ($user instanceof User && $user->is17bStaff()) {
            if ($filters->isEnabled('entreprise')) {
                $filters->disable('entreprise');
            }

            return;
        }

        if ($user instanceof User && $user->isCustomerActor() && $this->customerEntrepriseContext->isAllScope($user)) {
            $ids = $user->getCustomerAccessibleEntrepriseIds();
            if ($ids === []) {
                $ids = [0];
            }

            if (!$filters->isEnabled('entreprise')) {
                $filters->enable('entreprise');
            }

            /** @var EntrepriseFilter $filter */
            $filter = $filters->getFilter('entreprise');
            $filter->setParameterList(EntrepriseFilter::PARAM_IDS_NAME, $ids, Types::INTEGER);

            return;
        }

        $entreprise = $this->entrepriseContext->getCurrentEntreprise();
        if ($entreprise === null || $entreprise->getId() === null) {
            // Pas de contexte tenant (ex: pages publiques, login, fixtures),
            // on désactive pour éviter les erreurs et un filtre mal-paramétré.
            if ($filters->isEnabled('entreprise')) {
                $filters->disable('entreprise');
            }

            return;
        }

        if (!$filters->isEnabled('entreprise')) {
            $filters->enable('entreprise');
        }

        $filters->getFilter('entreprise')->setParameter(EntrepriseFilter::PARAM_NAME, (string) $entreprise->getId());
    }
}
