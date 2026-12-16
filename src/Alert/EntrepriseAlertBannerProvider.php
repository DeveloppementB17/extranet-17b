<?php

declare(strict_types=1);

namespace App\Alert;

use App\Alert\Dto\AlertBannerItem;
use App\Entity\Entreprise;
use App\Entity\User;
use App\Tenant\CustomerEntrepriseContext;
use App\Tenant\ManagedClientContext;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Agrège les bandeaux d’alerte visibles pour l’utilisateur connecté.
 * Extensible : brancher d’autres handlers (ex. new_document) ici.
 */
final class EntrepriseAlertBannerProvider
{
    public function __construct(
        private readonly Security $security,
        private readonly CustomerEntrepriseContext $customerEntrepriseContext,
        private readonly ManagedClientContext $managedClientContext,
        private readonly TimeCreditUsageAlertService $timeCreditUsageAlertService,
    ) {
    }

    /**
     * @return list<AlertBannerItem>
     */
    public function getBannersForCurrentUser(): array
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return [];
        }

        $entreprises = $this->resolveEntreprises($user);
        if ($entreprises === []) {
            return [];
        }

        return $this->timeCreditUsageAlertService->buildBannerItems($entreprises);
    }

    /**
     * @return list<Entreprise>
     */
    private function resolveEntreprises(User $user): array
    {
        if ($user->isCustomerActor()) {
            if ($this->customerEntrepriseContext->isAllScope($user)) {
                return $this->customerEntrepriseContext->getSwitchableEntreprises($user);
            }

            $selected = $this->customerEntrepriseContext->getSelectedEntreprise($user);
            if ($selected instanceof Entreprise && !$selected->isAgency()) {
                return [$selected];
            }

            $primary = $user->getEntreprise();
            if ($primary instanceof Entreprise && !$primary->isAgency()) {
                return [$primary];
            }

            return [];
        }

        // Staff 17b avec un client sélectionné : même bandeau que le client.
        if ($user->is17bStaff()) {
            $selected = $this->managedClientContext->getSelectedManagedEntreprise($user);
            if ($selected instanceof Entreprise && !$selected->isAgency()) {
                return [$selected];
            }
        }

        return [];
    }
}
