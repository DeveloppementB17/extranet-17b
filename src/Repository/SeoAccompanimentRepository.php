<?php

namespace App\Repository;

use App\Entity\Entreprise;
use App\Entity\SeoAccompaniment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SeoAccompaniment>
 */
class SeoAccompanimentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SeoAccompaniment::class);
    }

    public function findOneByEntreprise(Entreprise $entreprise): ?SeoAccompaniment
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.entreprise = :entreprise')
            ->setParameter('entreprise', $entreprise)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param list<int>|null $entrepriseIds
     *
     * @return list<SeoAccompaniment>
     */
    public function findEnabledOrdered(?Entreprise $entreprise = null, ?array $entrepriseIds = null): array
    {
        $qb = $this->createQueryBuilder('a')
            ->innerJoin('a.entreprise', 'e')
            ->addSelect('e')
            ->leftJoin('a.projectManager', 'pm')
            ->addSelect('pm')
            ->leftJoin('a.developerReferent', 'dr')
            ->addSelect('dr')
            ->andWhere('a.enabled = true')
            ->andWhere('e.agency = false')
            ->orderBy('a.priority', 'DESC')
            ->addOrderBy('e.name', 'ASC');

        $this->applyEntrepriseScope($qb, $entreprise, $entrepriseIds);

        return $qb->getQuery()->getResult();
    }

    /**
     * @param list<int>|null $entrepriseIds
     *
     * @return list<SeoAccompaniment>
     */
    public function findAllWithEntrepriseOrdered(?Entreprise $entreprise = null, ?array $entrepriseIds = null): array
    {
        $qb = $this->createQueryBuilder('a')
            ->innerJoin('a.entreprise', 'e')
            ->addSelect('e')
            ->leftJoin('a.projectManager', 'pm')
            ->addSelect('pm')
            ->leftJoin('a.developerReferent', 'dr')
            ->addSelect('dr')
            ->andWhere('e.agency = false')
            ->orderBy('a.enabled', 'DESC')
            ->addOrderBy('a.priority', 'DESC')
            ->addOrderBy('e.name', 'ASC');

        $this->applyEntrepriseScope($qb, $entreprise, $entrepriseIds);

        return $qb->getQuery()->getResult();
    }

    /**
     * @param \Doctrine\ORM\QueryBuilder $qb
     * @param list<int>|null             $entrepriseIds
     */
    private function applyEntrepriseScope($qb, ?Entreprise $entreprise, ?array $entrepriseIds): void
    {
        if ($entreprise !== null) {
            $qb->andWhere('a.entreprise = :entreprise')
                ->setParameter('entreprise', $entreprise);

            return;
        }

        if ($entrepriseIds !== null) {
            if ($entrepriseIds === []) {
                $qb->andWhere('1 = 0');

                return;
            }

            $qb->andWhere('e.id IN (:entrepriseIds)')
                ->setParameter('entrepriseIds', $entrepriseIds);
        }
    }
}
