<?php

declare(strict_types=1);

namespace App\Twig;

use App\Mailer\BrevoApiHealthChecker;
use App\Mailer\BrevoApiHealthStatus;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class BrevoHealthExtension extends AbstractExtension
{
    public function __construct(
        private readonly BrevoApiHealthChecker $brevoApiHealthChecker,
        private readonly Security $security,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('brevo_api_health', $this->getHealthForAdmin(...)),
        ];
    }

    /**
     * Statut Brevo pour bandeau admin uniquement (null sinon).
     */
    public function getHealthForAdmin(): ?BrevoApiHealthStatus
    {
        if (!$this->security->isGranted('ROLE_17B_ADMIN')) {
            return null;
        }

        return $this->brevoApiHealthChecker->getStatus();
    }
}
