<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EntrepriseAlertDispatchRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Suivi d’envoi d’une alerte (déduplication email tant que le seuil reste franchi).
 */
#[ORM\Entity(repositoryClass: EntrepriseAlertDispatchRepository::class)]
#[ORM\Table(name: 'entreprise_alert_dispatch')]
#[ORM\Index(name: 'idx_alert_dispatch_lookup', columns: ['config_id', 'reference_key', 'fingerprint'])]
class EntrepriseAlertDispatch
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: EntrepriseAlertConfig::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?EntrepriseAlertConfig $config = null;

    /** Ex. time_credit:42 */
    #[ORM\Column(length: 120)]
    private string $referenceKey = '';

    /** Ex. threshold:75 */
    #[ORM\Column(length: 64)]
    private string $fingerprint = '';

    #[ORM\Column]
    private \DateTimeImmutable $emailSentAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resolvedAt = null;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(type: 'json')]
    private array $payload = [];

    public function __construct()
    {
        $this->emailSentAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConfig(): ?EntrepriseAlertConfig
    {
        return $this->config;
    }

    public function setConfig(?EntrepriseAlertConfig $config): self
    {
        $this->config = $config;

        return $this;
    }

    public function getReferenceKey(): string
    {
        return $this->referenceKey;
    }

    public function setReferenceKey(string $referenceKey): self
    {
        $this->referenceKey = $referenceKey;

        return $this;
    }

    public function getFingerprint(): string
    {
        return $this->fingerprint;
    }

    public function setFingerprint(string $fingerprint): self
    {
        $this->fingerprint = $fingerprint;

        return $this;
    }

    public function getEmailSentAt(): \DateTimeImmutable
    {
        return $this->emailSentAt;
    }

    public function setEmailSentAt(\DateTimeImmutable $emailSentAt): self
    {
        $this->emailSentAt = $emailSentAt;

        return $this;
    }

    public function getResolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    public function setResolvedAt(?\DateTimeImmutable $resolvedAt): self
    {
        $this->resolvedAt = $resolvedAt;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->resolvedAt === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function setPayload(array $payload): self
    {
        $this->payload = $payload;

        return $this;
    }
}
