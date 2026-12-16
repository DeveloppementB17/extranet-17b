<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\EntrepriseAlertConfig;
use App\Entity\EntrepriseAlertDispatch;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EntrepriseAlertDispatch>
 */
class EntrepriseAlertDispatchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EntrepriseAlertDispatch::class);
    }

    public function findActive(
        EntrepriseAlertConfig $config,
        string $referenceKey,
        string $fingerprint,
    ): ?EntrepriseAlertDispatch {
        return $this->createQueryBuilder('d')
            ->andWhere('d.config = :config')
            ->andWhere('d.referenceKey = :referenceKey')
            ->andWhere('d.fingerprint = :fingerprint')
            ->andWhere('d.resolvedAt IS NULL')
            ->setParameter('config', $config)
            ->setParameter('referenceKey', $referenceKey)
            ->setParameter('fingerprint', $fingerprint)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<EntrepriseAlertDispatch>
     */
    public function findActiveByConfigAndReference(EntrepriseAlertConfig $config, string $referenceKey): array
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.config = :config')
            ->andWhere('d.referenceKey = :referenceKey')
            ->andWhere('d.resolvedAt IS NULL')
            ->setParameter('config', $config)
            ->setParameter('referenceKey', $referenceKey)
            ->getQuery()
            ->getResult();
    }
}
