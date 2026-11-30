<?php

namespace App\Entity;

use App\Repository\SeoAccompanimentRepository;
use App\Tenant\EntrepriseOwnedInterface;
use App\Tenant\EntrepriseOwnedTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SeoAccompanimentRepository::class)]
#[ORM\Table(name: 'seo_accompaniment')]
#[ORM\UniqueConstraint(name: 'uniq_seo_accompaniment_entreprise', columns: ['entreprise_id'])]
class SeoAccompaniment implements EntrepriseOwnedInterface
{
    use EntrepriseOwnedTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $enabled = false;

    /** Enveloppe minutes par année civile. */
    #[ORM\Column(options: ['default' => 0])]
    private int $yearlyMinutes = 0;

    /** Enveloppe minutes par mois civil. */
    #[ORM\Column(options: ['default' => 0])]
    private int $monthlyMinutes = 0;

    #[ORM\Column(options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getYearlyMinutes(): int
    {
        return $this->yearlyMinutes;
    }

    public function setYearlyMinutes(int $yearlyMinutes): self
    {
        $this->yearlyMinutes = max(0, $yearlyMinutes);

        return $this;
    }

    public function getMonthlyMinutes(): int
    {
        return $this->monthlyMinutes;
    }

    public function setMonthlyMinutes(int $monthlyMinutes): self
    {
        $this->monthlyMinutes = max(0, $monthlyMinutes);

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(): self
    {
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }
}
