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
     * @return list<SeoAccompaniment>
     */
    public function findEnabledOrdered(): array
    {
        return $this->createQueryBuilder('a')
            ->innerJoin('a.entreprise', 'e')
            ->addSelect('e')
            ->leftJoin('a.projectManager', 'pm')
            ->addSelect('pm')
            ->leftJoin('a.developerReferent', 'dr')
            ->addSelect('dr')
            ->andWhere('a.enabled = true')
            ->andWhere('e.agency = false')
            ->orderBy('a.priority', 'DESC')
            ->addOrderBy('e.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<SeoAccompaniment>
     */
    public function findAllWithEntrepriseOrdered(): array
    {
        return $this->createQueryBuilder('a')
            ->innerJoin('a.entreprise', 'e')
            ->addSelect('e')
            ->leftJoin('a.projectManager', 'pm')
            ->addSelect('pm')
            ->leftJoin('a.developerReferent', 'dr')
            ->addSelect('dr')
            ->andWhere('e.agency = false')
            ->orderBy('a.enabled', 'DESC')
            ->addOrderBy('a.priority', 'DESC')
            ->addOrderBy('e.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
