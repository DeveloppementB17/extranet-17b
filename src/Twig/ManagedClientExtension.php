<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Entreprise;
use App\Entity\User;
use App\Tenant\CustomerEntrepriseContext;
use App\Tenant\ManagedClientContext;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class ManagedClientExtension extends AbstractExtension
{
    public function __construct(
        private readonly ManagedClientContext $managedClientContext,
        private readonly CustomerEntrepriseContext $customerEntrepriseContext,
        private readonly Security $security,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('managed_selected_client', $this->getManagedSelectedClient(...)),
            new TwigFunction('staff_client_view_enabled', $this->isStaffClientViewEnabled(...)),
            new TwigFunction('customer_selected_entreprise', $this->getCustomerSelectedEntreprise(...)),
            new TwigFunction('customer_all_entreprises_scope', $this->isCustomerAllEntreprisesScope(...)),
        ];
    }

    public function getManagedSelectedClient(): ?Entreprise
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$user->is17bStaff()) {
            return null;
        }

        return $this->managedClientContext->getSelectedManagedEntreprise($user);
    }

    public function isStaffClientViewEnabled(): bool
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$user->is17bStaff()) {
            return false;
        }

        return $this->managedClientContext->isClientViewEnabled($user);
    }

    public function getCustomerSelectedEntreprise(): ?Entreprise
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$user->isCustomerActor()) {
            return null;
        }

        return $this->customerEntrepriseContext->getSelectedEntreprise($user);
    }

    public function isCustomerAllEntreprisesScope(): bool
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$user->isCustomerActor()) {
            return false;
        }

        return $this->customerEntrepriseContext->isAllScope($user);
    }
}
