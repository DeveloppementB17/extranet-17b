<?php

namespace App\Repository;

use App\Entity\Entreprise;
use App\Entity\TimeCredit;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TimeCredit>
 */
class TimeCreditRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TimeCredit::class);
    }

    /**
     * @param list<int>|null $forcedEntrepriseIds Filtre multi-entreprises (ex. scope « mes clients » admin)
     *
     * @return list<TimeCredit>
     */
    public function findAccessibleForUser(
        User $user,
        ?Entreprise $forcedEntreprise = null,
        ?array $forcedEntrepriseIds = null,
    ): array {
        $qb = $this->createQueryBuilder('tc')
            ->join('tc.entreprise', 'e')
            ->leftJoin('tc.category', 'cat')
            ->addSelect('e', 'cat')
            ->andWhere('e.agency = :fa')
            ->setParameter('fa', false)
            ->orderBy('tc.archived', 'ASC')
            ->addOrderBy('tc.createdAt', 'DESC');

        if ($user->is17bAdmin()) {
            if ($forcedEntreprise !== null) {
                $qb->andWhere('tc.entreprise = :forced')
                    ->setParameter('forced', $forcedEntreprise);
            } elseif ($forcedEntrepriseIds !== null) {
                if ($forcedEntrepriseIds === []) {
                    return [];
                }
                $qb->andWhere('tc.entreprise IN (:forcedIds)')
                    ->setParameter('forcedIds', $forcedEntrepriseIds);
            }

            return $qb->getQuery()->getResult();
        }

        if ($user->is17bUser()) {
            if ($forcedEntreprise !== null) {
                if (!$user->managesEntreprise($forcedEntreprise)) {
                    return [];
                }
                $qb->andWhere('tc.entreprise = :forced')
                    ->setParameter('forced', $forcedEntreprise);

                return $qb->getQuery()->getResult();
            }

            $ids = $user->getManagedEntrepriseIds();
            if ($ids === []) {
                return [];
            }
            $qb->andWhere('tc.entreprise IN (:ids)')
                ->setParameter('ids', $ids);

            return $qb->getQuery()->getResult();
        }

        if ($user->isCustomerActor()) {
            if ($forcedEntreprise instanceof Entreprise) {
                if (!$user->canAccessEntreprise($forcedEntreprise)) {
                    return [];
                }

                $qb->andWhere('tc.entreprise = :e')
                    ->setParameter('e', $forcedEntreprise);

                return $qb->getQuery()->getResult();
            }

            $ids = $forcedEntrepriseIds ?? $user->getCustomerAccessibleEntrepriseIds();
            if ($ids === []) {
                return [];
            }

            $qb->andWhere('tc.entreprise IN (:ids)')
                ->setParameter('ids', $ids);

            return $qb->getQuery()->getResult();
        }

        return [];
    }

    /**
     * @return list<TimeCredit>
     */
    public function findActiveByEntreprise(Entreprise $entreprise): array
    {
        return $this->createQueryBuilder('tc')
            ->leftJoin('tc.category', 'cat')
            ->addSelect('cat')
            ->andWhere('tc.entreprise = :e')
            ->andWhere('tc.archived = :archived')
            ->andWhere('tc.remainingMinutes > 0')
            ->setParameter('e', $entreprise)
            ->setParameter('archived', false)
            ->orderBy('tc.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Crédits non archivés (tous clients), pour saisie groupée d’interventions.
     *
     * @return list<TimeCredit>
     */
    public function findNonArchivedWithEntrepriseOrdered(): array
    {
        return $this->createQueryBuilder('tc')
            ->leftJoin('tc.category', 'cat')
            ->addSelect('cat')
            ->leftJoin('tc.entreprise', 'e')
            ->addSelect('e')
            ->andWhere('tc.archived = :archived')
            ->setParameter('archived', false)
            ->orderBy('e.name', 'ASC')
            ->addOrderBy('tc.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<TimeCredit>
     */
    public function findByEntrepriseOrdered(Entreprise $entreprise): array
    {
        return $this->createQueryBuilder('tc')
            ->leftJoin('tc.category', 'cat')
            ->addSelect('cat')
            ->andWhere('tc.entreprise = :e')
            ->setParameter('e', $entreprise)
            ->orderBy('tc.archived', 'ASC')
            ->addOrderBy('tc.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByLegacySourceId(int $legacySourceId): ?TimeCredit
    {
        return $this->createQueryBuilder('tc')
            ->andWhere('tc.legacySourceId = :legacySourceId')
            ->setParameter('legacySourceId', $legacySourceId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countWithLegacySource(): int
    {
        return (int) $this->createQueryBuilder('tc')
            ->select('COUNT(tc.id)')
            ->andWhere('tc.legacySourceId IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
