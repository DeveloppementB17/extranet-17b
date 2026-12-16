<?php

declare(strict_types=1);

namespace App\Alert;

/**
 * Types d’alertes entreprise (extensible).
 */
final class AlertType
{
    public const TIME_CREDIT_USAGE = 'time_credit_usage';

    /** Réservé pour une alerte future « nouveau document disponible ». */
    public const NEW_DOCUMENT = 'new_document';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::TIME_CREDIT_USAGE,
            // self::NEW_DOCUMENT,
        ];
    }

    public static function label(string $type): string
    {
        return match ($type) {
            self::TIME_CREDIT_USAGE => 'Utilisation des crédits temps',
            self::NEW_DOCUMENT => 'Nouveau document disponible',
            default => $type,
        };
    }
}
