<?php

declare(strict_types=1);

namespace App\Mailer;

/**
 * Santé de la clé API Brevo (MAILER_DSN brevo+api).
 */
final class BrevoApiHealthStatus
{
    public const OK = 'ok';
    public const AUTH_ERROR = 'auth_error';
    public const UNREACHABLE = 'unreachable';
    public const SKIPPED = 'skipped';

    public function __construct(
        public readonly string $status,
        public readonly ?string $detail = null,
    ) {
    }

    public function isAuthError(): bool
    {
        return $this->status === self::AUTH_ERROR;
    }

    public function isUnreachable(): bool
    {
        return $this->status === self::UNREACHABLE;
    }

    public function shouldShowAdminBanner(): bool
    {
        return $this->status === self::AUTH_ERROR || $this->status === self::UNREACHABLE;
    }
}
