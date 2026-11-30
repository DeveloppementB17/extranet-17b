<?php

namespace App\Repository;

use App\Entity\Entreprise;
use App\Entity\SeoIntervention;
use App\Entity\SeoInterventionType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SeoIntervention>
 */
class SeoInterventionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SeoIntervention::class);
    }

    /**
     * @return list<SeoIntervention>
     */
    public function findFiltered(
        ?Entreprise $entreprise = null,
        ?SeoInterventionType $type = null,
        ?string $status = null,
        int $limit = 0,
    ): array {
        $qb = $this->createQueryBuilder('i')
            ->innerJoin('i.entreprise', 'e')
            ->addSelect('e')
            ->innerJoin('i.type', 't')
            ->addSelect('t')
            ->leftJoin('i.createdBy', 'u')
            ->addSelect('u')
            ->orderBy('i.createdAt', 'DESC')
            ->addOrderBy('i.id', 'DESC');

        if ($entreprise !== null) {
            $qb->andWhere('i.entreprise = :entreprise')
                ->setParameter('entreprise', $entreprise);
        }
        if ($type !== null) {
            $qb->andWhere('i.type = :type')
                ->setParameter('type', $type);
        }
        if ($status !== null && $status !== '') {
            $qb->andWhere('i.status = :status')
                ->setParameter('status', $status);
        }
        if ($limit > 0) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    public function sumDoneMinutesForEntrepriseBetween(
        Entreprise $entreprise,
        \DateTimeImmutable $from,
        \DateTimeImmutable $to,
    ): int {
        $result = $this->createQueryBuilder('i')
            ->select('COALESCE(SUM(i.durationMinutes), 0)')
            ->andWhere('i.entreprise = :entreprise')
            ->andWhere('i.status = :status')
            ->andWhere('i.doneAt >= :from')
            ->andWhere('i.doneAt < :to')
            ->setParameter('entreprise', $entreprise)
            ->setParameter('status', SeoIntervention::STATUS_DONE)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $result;
    }
}
