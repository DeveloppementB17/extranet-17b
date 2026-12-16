<?php

declare(strict_types=1);

namespace App\Mailer;

use App\Repository\UserRepository;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class BrevoApiHealthChecker
{
    private const CACHE_KEY_STATUS = 'brevo.api_health';
    private const CACHE_KEY_ALERT_SENT = 'brevo.api_alert_sent';
    private const TTL_OK = 3600;
    private const TTL_KO = 900;
    private const TTL_SKIPPED = 3600;
    private const HTTP_TIMEOUT = 5.0;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheItemPoolInterface $cache,
        private readonly UserRepository $userRepository,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(MAILER_DSN)%')]
        private readonly string $mailerDsn,
        #[Autowire('%env(bool:MAILER_PHP_MAIL)%')]
        private readonly bool $usePhpMail,
        #[Autowire('%app.mailer_from%')]
        private readonly string $fromAddress,
    ) {
    }

    /**
     * Statut courant (cache, ou check si expiré / forcé).
     */
    public function getStatus(bool $forceRefresh = false): BrevoApiHealthStatus
    {
        if (!$forceRefresh) {
            $cached = $this->readCachedStatus();
            if ($cached !== null) {
                return $cached;
            }
        }

        return $this->checkAndStore();
    }

    /**
     * Force un check API et notifie les admins si transition vers auth_error.
     */
    public function checkAndStore(): BrevoApiHealthStatus
    {
        $previous = $this->readCachedStatus();
        $status = $this->performCheck();
        $this->writeCachedStatus($status);

        if ($status->isAuthError() && ($previous === null || !$previous->isAuthError())) {
            $this->notifyAdminsIfNeeded($status);
        }

        if ($status->status === BrevoApiHealthStatus::OK) {
            $this->cache->deleteItem(self::CACHE_KEY_ALERT_SENT);
        }

        return $status;
    }

    /**
     * Marquage réactif après échec d’envoi (auth Brevo).
     */
    public function recordAuthFailureFromSend(?string $detail = null): void
    {
        $previous = $this->readCachedStatus();
        $status = new BrevoApiHealthStatus(
            BrevoApiHealthStatus::AUTH_ERROR,
            $detail ?? 'Échec d’authentification Brevo lors de l’envoi d’un email.',
        );
        $this->writeCachedStatus($status);

        if ($previous === null || !$previous->isAuthError()) {
            $this->notifyAdminsIfNeeded($status);
        }
    }

    public function isAuthFailureException(\Throwable $exception): bool
    {
        $haystack = mb_strtolower($exception->getMessage());
        $needles = [
            '401',
            '403',
            'unauthorized',
            'invalid api',
            'invalid api-key',
            'invalid api key',
            'api-key',
            'api key',
            'authentication',
            'forbidden',
            'key is not valid',
            'unrecognised api key',
            'unrecognized api key',
        ];

        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        $code = (int) $exception->getCode();

        return $code === 401 || $code === 403;
    }

    private function performCheck(): BrevoApiHealthStatus
    {
        if ($this->usePhpMail) {
            return new BrevoApiHealthStatus(
                BrevoApiHealthStatus::SKIPPED,
                'MAILER_PHP_MAIL actif — contrôle Brevo non applicable.',
            );
        }

        $apiKey = $this->extractApiKey($this->mailerDsn);
        if ($apiKey === null) {
            return new BrevoApiHealthStatus(
                BrevoApiHealthStatus::SKIPPED,
                'MAILER_DSN n’utilise pas brevo+api.',
            );
        }

        try {
            $response = $this->httpClient->request('GET', 'https://api.brevo.com/v3/account', [
                'headers' => [
                    'api-key' => $apiKey,
                    'accept' => 'application/json',
                ],
                'timeout' => self::HTTP_TIMEOUT,
                'max_duration' => self::HTTP_TIMEOUT,
            ]);

            $statusCode = $response->getStatusCode();
            if ($statusCode === 200) {
                return new BrevoApiHealthStatus(BrevoApiHealthStatus::OK);
            }
            if ($statusCode === 401 || $statusCode === 403) {
                return new BrevoApiHealthStatus(
                    BrevoApiHealthStatus::AUTH_ERROR,
                    sprintf('API Brevo a répondu HTTP %d.', $statusCode),
                );
            }

            return new BrevoApiHealthStatus(
                BrevoApiHealthStatus::UNREACHABLE,
                sprintf('API Brevo a répondu HTTP %d.', $statusCode),
            );
        } catch (ClientExceptionInterface $exception) {
            $code = $exception->getResponse()->getStatusCode();
            if ($code === 401 || $code === 403) {
                return new BrevoApiHealthStatus(
                    BrevoApiHealthStatus::AUTH_ERROR,
                    sprintf('API Brevo a répondu HTTP %d.', $code),
                );
            }

            return new BrevoApiHealthStatus(
                BrevoApiHealthStatus::UNREACHABLE,
                $exception->getMessage(),
            );
        } catch (TransportExceptionInterface $exception) {
            $this->logger->warning('Brevo API injoignable.', ['exception' => $exception]);

            return new BrevoApiHealthStatus(
                BrevoApiHealthStatus::UNREACHABLE,
                $exception->getMessage(),
            );
        } catch (\Throwable $exception) {
            $this->logger->warning('Contrôle Brevo API en échec.', ['exception' => $exception]);

            return new BrevoApiHealthStatus(
                BrevoApiHealthStatus::UNREACHABLE,
                $exception->getMessage(),
            );
        }
    }

    private function extractApiKey(string $dsn): ?string
    {
        $dsn = trim($dsn);
        if ($dsn === '' || !str_starts_with(mb_strtolower($dsn), 'brevo+api://')) {
            return null;
        }

        // brevo+api://API_KEY@default
        if (preg_match('#^brevo\+api://([^@/\s]+)@#i', $dsn, $matches) !== 1) {
            return null;
        }

        $key = rawurldecode($matches[1]);

        return $key !== '' ? $key : null;
    }

    private function readCachedStatus(): ?BrevoApiHealthStatus
    {
        $item = $this->cache->getItem(self::CACHE_KEY_STATUS);
        if (!$item->isHit()) {
            return null;
        }

        $payload = $item->get();
        if (!\is_array($payload) || !isset($payload['status']) || !\is_string($payload['status'])) {
            return null;
        }

        return new BrevoApiHealthStatus(
            $payload['status'],
            isset($payload['detail']) && \is_string($payload['detail']) ? $payload['detail'] : null,
        );
    }

    private function writeCachedStatus(BrevoApiHealthStatus $status): void
    {
        $ttl = match ($status->status) {
            BrevoApiHealthStatus::OK => self::TTL_OK,
            BrevoApiHealthStatus::SKIPPED => self::TTL_SKIPPED,
            default => self::TTL_KO,
        };

        $item = $this->cache->getItem(self::CACHE_KEY_STATUS);
        $item->set([
            'status' => $status->status,
            'detail' => $status->detail,
            'checked_at' => time(),
        ]);
        $item->expiresAfter($ttl);
        $this->cache->save($item);
    }

    private function notifyAdminsIfNeeded(BrevoApiHealthStatus $status): void
    {
        if (!$status->isAuthError()) {
            return;
        }

        $alertItem = $this->cache->getItem(self::CACHE_KEY_ALERT_SENT);
        if ($alertItem->isHit() && $alertItem->get() === true) {
            return;
        }

        $admins = $this->userRepository->find17bAdmins();
        if ($admins === []) {
            $this->logger->warning('Alerte Brevo : aucun admin 17b à notifier.');

            return;
        }

        $subject = '[Extranet 17b] Clé API Brevo inactive ou expirée';
        $body = "La clé API Brevo (MAILER_DSN) semble inactive ou expirée.\n\n"
            ."Les emails de l’extranet (réinitialisation de mot de passe, codes de connexion, etc.) peuvent échouer.\n\n"
            .'Détail : '.($status->detail ?? 'authentification refusée')."\n\n"
            ."Action : mettre à jour MAILER_DSN dans .env.local puis vider le cache / relancer app:brevo:check-api-key.\n";

        $sent = 0;
        foreach ($admins as $admin) {
            $email = trim($admin->getEmail());
            if ($email === '') {
                continue;
            }
            if ($this->sendAlertViaPhpMail($email, $subject, $body)) {
                ++$sent;
            }
        }

        if ($sent > 0) {
            $alertItem->set(true);
            $alertItem->expiresAfter(86400 * 7);
            $this->cache->save($alertItem);
            $this->logger->error('Alerte Brevo envoyée aux admins.', [
                'recipients' => $sent,
                'detail' => $status->detail,
            ]);
        }
    }

    /**
     * Envoi forcé via mail() pour ne pas dépendre de Brevo.
     */
    private function sendAlertViaPhpMail(string $to, string $subject, string $body): bool
    {
        $encodedSubject = '=?UTF-8?B?'.base64_encode($subject).'?=';
        $headers = implode("\r\n", [
            'From: '.$this->fromAddress,
            'Reply-To: '.$this->fromAddress,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'X-Mailer: extranet-17b-brevo-alert',
        ]);

        $ok = @mail($to, $encodedSubject, $body, $headers);
        if (!$ok) {
            $this->logger->error('Échec mail() alerte Brevo.', ['to' => $to]);
        }

        return $ok;
    }
}
