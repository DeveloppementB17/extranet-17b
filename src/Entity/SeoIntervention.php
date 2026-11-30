<?php

namespace App\Entity;

use App\Repository\SeoInterventionRepository;
use App\Tenant\EntrepriseOwnedInterface;
use App\Tenant\EntrepriseOwnedTrait;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SeoInterventionRepository::class)]
#[ORM\Table(name: 'seo_intervention')]
#[ORM\Index(name: 'idx_seo_intervention_status', columns: ['status'])]
#[ORM\Index(name: 'idx_seo_intervention_done_at', columns: ['done_at'])]
class SeoIntervention implements EntrepriseOwnedInterface
{
    use EntrepriseOwnedTrait;

    public const STATUS_PLANNED = 'planned';
    public const STATUS_DONE = 'done';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: SeoInterventionType::class, inversedBy: 'interventions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?SeoInterventionType $type = null;

    #[ORM\Column(length: 20)]
    private string $status = self::STATUS_PLANNED;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(nullable: true)]
    private ?int $durationMinutes = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $gain = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $plannedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $doneAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?User $createdBy = null;

    #[ORM\Column(options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    /**
     * @return list<string>
     */
    public static function statusValues(): array
    {
        return [self::STATUS_PLANNED, self::STATUS_DONE];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): ?SeoInterventionType
    {
        return $this->type;
    }

    public function setType(?SeoInterventionType $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): self
    {
        if (!\in_array($status, self::statusValues(), true)) {
            throw new \InvalidArgumentException(sprintf('Statut SEO invalide : %s', $status));
        }
        $this->status = $status;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): self
    {
        $title = $title !== null ? trim($title) : null;
        $this->title = $title === '' ? null : $title;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $description = $description !== null ? trim($description) : null;
        $this->description = $description === '' ? null : $description;

        return $this;
    }

    public function getDurationMinutes(): ?int
    {
        return $this->durationMinutes;
    }

    public function setDurationMinutes(?int $durationMinutes): self
    {
        $this->durationMinutes = $durationMinutes !== null ? max(0, $durationMinutes) : null;

        return $this;
    }

    public function getGain(): ?string
    {
        return $this->gain;
    }

    public function setGain(?string $gain): self
    {
        $gain = $gain !== null ? trim($gain) : null;
        $this->gain = $gain === '' ? null : $gain;

        return $this;
    }

    public function getPlannedAt(): ?\DateTimeImmutable
    {
        return $this->plannedAt;
    }

    public function setPlannedAt(?\DateTimeImmutable $plannedAt): self
    {
        $this->plannedAt = $plannedAt;

        return $this;
    }

    public function getDoneAt(): ?\DateTimeImmutable
    {
        return $this->doneAt;
    }

    public function setDoneAt(?\DateTimeImmutable $doneAt): self
    {
        $this->doneAt = $doneAt;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): self
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDisplayTitle(): string
    {
        if ($this->title !== null && $this->title !== '') {
            return $this->title;
        }

        return $this->type?->getName() ?? 'Intervention SEO';
    }
}
