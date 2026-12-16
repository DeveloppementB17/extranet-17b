<?php

declare(strict_types=1);

namespace App\Entity;

use App\Alert\AlertType;
use App\Repository\EntrepriseAlertConfigRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EntrepriseAlertConfigRepository::class)]
#[ORM\Table(name: 'entreprise_alert_config')]
#[ORM\UniqueConstraint(name: 'uniq_entreprise_alert_type', columns: ['entreprise_id', 'type'])]
class EntrepriseAlertConfig
{
    public const DEFAULT_TIME_CREDIT_THRESHOLD_PERCENT = 75;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Entreprise::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Entreprise $entreprise = null;

    #[ORM\Column(length: 64)]
    private string $type = AlertType::TIME_CREDIT_USAGE;

    #[ORM\Column(options: ['default' => false])]
    private bool $enabled = false;

    /**
     * Paramètres spécifiques au type (ex. threshold_percent pour time_credit_usage).
     *
     * @var array<string, mixed>
     */
    #[ORM\Column(type: 'json')]
    private array $settings = [];

    /**
     * Destinataires des emails d’alerte.
     *
     * @var list<string>
     */
    #[ORM\Column(type: 'json')]
    private array $recipientEmails = [];

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->settings = [
            'threshold_percent' => self::DEFAULT_TIME_CREDIT_THRESHOLD_PERCENT,
        ];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntreprise(): ?Entreprise
    {
        return $this->entreprise;
    }

    public function setEntreprise(?Entreprise $entreprise): self
    {
        $this->entreprise = $entreprise;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;
        $this->touch();

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getSettings(): array
    {
        return $this->settings;
    }

    /**
     * @param array<string, mixed> $settings
     */
    public function setSettings(array $settings): self
    {
        $this->settings = $settings;
        $this->touch();

        return $this;
    }

    public function getThresholdPercent(): int
    {
        $value = $this->settings['threshold_percent'] ?? self::DEFAULT_TIME_CREDIT_THRESHOLD_PERCENT;

        return max(1, min(100, (int) $value));
    }

    public function setThresholdPercent(int $thresholdPercent): self
    {
        $this->settings['threshold_percent'] = max(1, min(100, $thresholdPercent));
        $this->touch();

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getRecipientEmails(): array
    {
        return array_values($this->recipientEmails);
    }

    /**
     * @param list<string> $recipientEmails
     */
    public function setRecipientEmails(array $recipientEmails): self
    {
        $normalized = [];
        foreach ($recipientEmails as $email) {
            $email = strtolower(trim((string) $email));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $normalized[$email] = $email;
        }
        $this->recipientEmails = array_values($normalized);
        $this->touch();

        return $this;
    }

    /**
     * Texte formulaire : un email par ligne.
     */
    public function getRecipientEmailsAsText(): string
    {
        return implode("\n", $this->getRecipientEmails());
    }

    public function setRecipientEmailsAsText(?string $text): self
    {
        $lines = preg_split('/[\r\n,;]+/', (string) $text) ?: [];

        return $this->setRecipientEmails(array_map('strval', $lines));
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
