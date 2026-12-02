<?php

namespace App\Doctrine\Filter;

use App\Entity\User;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\JoinColumnMapping;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * Filtre multi-tenant appliqué automatiquement.
 *
 * Stratégie: toute entité qui possède une association ManyToOne nommée "entreprise"
 * est automatiquement filtrée par entreprise_id (égalité ou IN).
 */
final class EntrepriseFilter extends SQLFilter
{
    public const PARAM_NAME = 'entreprise_id';

    public const PARAM_IDS_NAME = 'entreprise_ids';

    public function addFilterConstraint(ClassMetadata $targetEntity, $targetTableAlias): string
    {
        if ($targetEntity->getName() === User::class) {
            return '';
        }

        if (!$targetEntity->hasAssociation('entreprise')) {
            return '';
        }

        $mapping = $targetEntity->getAssociationMapping('entreprise');
        if (($mapping['type'] ?? null) !== ClassMetadata::MANY_TO_ONE) {
            return '';
        }

        $joinColumns = $mapping['joinColumns'] ?? [];
        $firstJoinColumn = $joinColumns[0] ?? null;
        $column = match (true) {
            $firstJoinColumn instanceof JoinColumnMapping => $firstJoinColumn->name,
            \is_array($firstJoinColumn) => $firstJoinColumn['name'] ?? 'entreprise_id',
            default => 'entreprise_id',
        };

        try {
            $entrepriseIds = $this->getParameterList(self::PARAM_IDS_NAME);

            return sprintf('%s.%s IN (%s)', $targetTableAlias, $column, $entrepriseIds);
        } catch (\InvalidArgumentException) {
            // Pas de liste : on tombe sur l’égalité simple.
        }

        // Si le paramètre n'est pas défini, on refuse d'appliquer un filtre "ouvert"
        // (le subscriber désactive le filtre quand on n'a pas de contexte entreprise).
        try {
            $entrepriseId = $this->getParameter(self::PARAM_NAME);
        } catch (\InvalidArgumentException) {
            return '';
        }

        return sprintf('%s.%s = %s', $targetTableAlias, $column, $entrepriseId);
    }
}
