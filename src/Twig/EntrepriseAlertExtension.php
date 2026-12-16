<?php

declare(strict_types=1);

namespace App\Twig;

use App\Alert\Dto\AlertBannerItem;
use App\Alert\EntrepriseAlertBannerProvider;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class EntrepriseAlertExtension extends AbstractExtension
{
    public function __construct(
        private readonly EntrepriseAlertBannerProvider $bannerProvider,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('entreprise_alert_banners', $this->getBanners(...)),
        ];
    }

    /**
     * @return list<AlertBannerItem>
     */
    public function getBanners(): array
    {
        return $this->bannerProvider->getBannersForCurrentUser();
    }
}
