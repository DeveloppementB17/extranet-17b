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

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $dossierNumber = null;

    /** Mois de renouvellement (1–12), issu de « Date RDV -1 ». */
    #[ORM\Column(nullable: true)]
    private ?int $renewalMonth = null;

    /** Année de renouvellement, issue de « Date RDV -1 ». */
    #[ORM\Column(nullable: true)]
    private ?int $renewalYear = null;

    /** Enveloppe indicative en heures par année civile (dépassement autorisé). */
    #[ORM\Column(options: ['default' => 0])]
    private int $yearlyHours = 0;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $projectManager = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $developerReferent = null;

    /** Site prioritaire identifié avec / par une cheffe de projet. */
    #[ORM\Column(options: ['default' => false])]
    private bool $priority = false;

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

    public function getDossierNumber(): ?string
    {
        return $this->dossierNumber;
    }

    public function setDossierNumber(?string $dossierNumber): self
    {
        $dossierNumber = $dossierNumber !== null ? trim($dossierNumber) : null;
        if ($dossierNumber === '' || $dossierNumber === '???') {
            $dossierNumber = null;
        }
        $this->dossierNumber = $dossierNumber;

        return $this;
    }

    public function getRenewalMonth(): ?int
    {
        return $this->renewalMonth;
    }

    public function setRenewalMonth(?int $renewalMonth): self
    {
        if ($renewalMonth === null || $renewalMonth < 1 || $renewalMonth > 12) {
            $this->renewalMonth = null;

            return $this;
        }

        $this->renewalMonth = $renewalMonth;

        return $this;
    }

    public function getRenewalYear(): ?int
    {
        return $this->renewalYear;
    }

    public function setRenewalYear(?int $renewalYear): self
    {
        if ($renewalYear === null || $renewalYear < 2000 || $renewalYear > 2100) {
            $this->renewalYear = null;

            return $this;
        }

        $this->renewalYear = $renewalYear;

        return $this;
    }

    public function getRenewalLabel(): ?string
    {
        if ($this->renewalMonth === null || $this->renewalYear === null) {
            return null;
        }

        $months = [
            1 => 'janvier',
            2 => 'février',
            3 => 'mars',
            4 => 'avril',
            5 => 'mai',
            6 => 'juin',
            7 => 'juillet',
            8 => 'août',
            9 => 'septembre',
            10 => 'octobre',
            11 => 'novembre',
            12 => 'décembre',
        ];

        return sprintf('%s %d', $months[$this->renewalMonth], $this->renewalYear);
    }

    public function getYearlyHours(): int
    {
        return $this->yearlyHours;
    }

    public function setYearlyHours(int $yearlyHours): self
    {
        $this->yearlyHours = max(0, $yearlyHours);

        return $this;
    }

    /** Équivalent minutes pour comparer à la durée des interventions. */
    public function getYearlyMinutesBudget(): int
    {
        return $this->yearlyHours * 60;
    }

    public function getProjectManager(): ?User
    {
        return $this->projectManager;
    }

    public function setProjectManager(?User $projectManager): self
    {
        $this->projectManager = $projectManager;

        return $this;
    }

    public function getDeveloperReferent(): ?User
    {
        return $this->developerReferent;
    }

    public function setDeveloperReferent(?User $developerReferent): self
    {
        $this->developerReferent = $developerReferent;

        return $this;
    }

    public function isPriority(): bool
    {
        return $this->priority;
    }

    public function setPriority(bool $priority): self
    {
        $this->priority = $priority;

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
