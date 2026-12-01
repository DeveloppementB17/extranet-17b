<?php

namespace App\Entity;

use App\Repository\SeoInterventionTypeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SeoInterventionTypeRepository::class)]
#[ORM\Table(name: 'seo_intervention_type')]
#[ORM\UniqueConstraint(name: 'uniq_seo_intervention_type_name', columns: ['name'])]
class SeoInterventionType
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    private string $name = '';

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    /** Développeur référent du sujet (ex. robots.txt, sitemap…). */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $developerReferent = null;

    /** Guide détaillé : quoi faire, outils, méthode de contrôle. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    /**
     * @var Collection<int, SeoIntervention>
     */
    #[ORM\OneToMany(mappedBy: 'type', targetEntity: SeoIntervention::class)]
    private Collection $interventions;

    public function __construct()
    {
        $this->interventions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = trim($name);

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): self
    {
        $this->position = $position;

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

    public function hasDescription(): bool
    {
        return $this->description !== null && $this->description !== '';
    }

    /**
     * @return Collection<int, SeoIntervention>
     */
    public function getInterventions(): Collection
    {
        return $this->interventions;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
