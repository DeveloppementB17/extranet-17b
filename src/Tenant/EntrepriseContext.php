<?php

namespace App\Tenant;

use App\Entity\Entreprise;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Source unique de vérité pour l'entreprise "courante".
 *
 * - Compte client : entreprise sélectionnée en session (sinon rattachement principal).
 *   En vue « toutes les entreprises », retourne null (filtre Doctrine multi-ids via subscriber).
 * - Staff 17b : entreprise de rattachement (agence) ; le client actif passe par ManagedClientContext.
 */
final class EntrepriseContext
{
    public function __construct(
        private readonly Security $security,
        private readonly CustomerEntrepriseContext $customerEntrepriseContext,
    ) {
    }

    public function getCurrentEntreprise(): ?Entreprise
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return null;
        }

        if ($user->isCustomerActor()) {
            return $this->customerEntrepriseContext->getSelectedEntreprise($user);
        }

        return $user->getEntreprise();
    }
}
