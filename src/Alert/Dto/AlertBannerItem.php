<?php

declare(strict_types=1);

namespace App\Alert\Dto;

/**
 * Élément de bandeau d’alerte affiché aux clients connectés.
 */
final readonly class AlertBannerItem
{
    public function __construct(
        public string $type,
        public string $title,
        public string $message,
        public string $severity = 'warning',
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
    ) {
    }
}
