<?php

declare(strict_types=1);

namespace App\Tenant;

use App\Entity\Entreprise;
use App\Entity\User;
use App\Repository\EntrepriseRepository;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Entreprise « courante » pour un compte client multi-entreprises (session + fallback rattachement).
 */
final class CustomerEntrepriseContext
{
    public const SWITCHER_VALUE_ALL = '__all__';

    private const SESSION_KEY = 'customer_selected_entreprise_id';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly EntrepriseRepository $entrepriseRepository,
    ) {
    }

    public function isAllScope(User $actor): bool
    {
        if (!$actor->isCustomerActor()) {
            return false;
        }

        return $this->requestStack->getSession()->get(self::SESSION_KEY) === self::SWITCHER_VALUE_ALL;
    }

    public function getSelectedEntreprise(User $actor): ?Entreprise
    {
        if (!$actor->isCustomerActor()) {
            return null;
        }

        if ($this->isAllScope($actor)) {
            return null;
        }

        $primary = $actor->getEntreprise();
        $session = $this->requestStack->getSession();

        if (!$session->has(self::SESSION_KEY)) {
            return $primary;
        }

        $raw = $session->get(self::SESSION_KEY);
        $selectedId = (int) $raw;
        if ($selectedId <= 0) {
            $session->remove(self::SESSION_KEY);

            return $primary;
        }

        if ($primary !== null && $primary->getId() === $selectedId && $actor->canAccessEntreprise($primary)) {
            return $primary;
        }

        $entreprise = $this->entrepriseRepository->find($selectedId);
        if (!$entreprise instanceof Entreprise || !$actor->canAccessEntreprise($entreprise)) {
            $session->remove(self::SESSION_KEY);

            return $primary;
        }

        return $entreprise;
    }

    public function setSelectedEntreprise(User $actor, Entreprise $entreprise): void
    {
        if (!$actor->isCustomerActor() || !$actor->canAccessEntreprise($entreprise)) {
            throw new \InvalidArgumentException('Entreprise non autorisée pour ce compte client.');
        }

        $this->requestStack->getSession()->set(self::SESSION_KEY, $entreprise->getId());
    }

    public function setAllScope(User $actor): void
    {
        if (!$actor->isCustomerActor()) {
            throw new \InvalidArgumentException('Vue globale réservée aux comptes clients.');
        }

        if (\count($this->getSwitchableEntreprises($actor)) < 2) {
            throw new \InvalidArgumentException('La vue globale nécessite plusieurs entreprises accessibles.');
        }

        $this->requestStack->getSession()->set(self::SESSION_KEY, self::SWITCHER_VALUE_ALL);
    }

    public function clearSelectedEntreprise(User $actor): void
    {
        if (!$actor->isCustomerActor()) {
            return;
        }

        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }

    /**
     * IDs à forcer sur les listes en vue globale (null = une seule entreprise via getSelectedEntreprise).
     *
     * @return list<int>|null
     */
    public function getForcedEntrepriseIds(User $actor): ?array
    {
        if (!$this->isAllScope($actor)) {
            return null;
        }

        return $actor->getCustomerAccessibleEntrepriseIds();
    }

    /**
     * Entreprises proposées dans le sélecteur (rattachement + supplémentaires), hors agence.
     *
     * @return list<Entreprise>
     */
    public function getSwitchableEntreprises(User $actor): array
    {
        if (!$actor->isCustomerActor()) {
            return [];
        }

        $byId = [];
        $primary = $actor->getEntreprise();
        if ($primary instanceof Entreprise && !$primary->isAgency() && $primary->getId() !== null) {
            $byId[$primary->getId()] = $primary;
        }

        foreach ($actor->getAccessibleEntreprises() as $entreprise) {
            if ($entreprise->isAgency() || $entreprise->getId() === null) {
                continue;
            }
            $byId[$entreprise->getId()] = $entreprise;
        }

        $list = array_values($byId);
        usort(
            $list,
            static fn (Entreprise $a, Entreprise $b): int => strcasecmp($a->getName(), $b->getName()),
        );

        return $list;
    }
}
