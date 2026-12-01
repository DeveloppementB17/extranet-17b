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
     * @param list<int>|null $entrepriseIds
     *
     * @return list<SeoIntervention>
     */
    public function findFiltered(
        ?Entreprise $entreprise = null,
        ?SeoInterventionType $type = null,
        ?string $status = null,
        int $limit = 0,
        ?array $entrepriseIds = null,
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
        } elseif ($entrepriseIds !== null) {
            if ($entrepriseIds === []) {
                $qb->andWhere('1 = 0');
            } else {
                $qb->andWhere('e.id IN (:entrepriseIds)')
                    ->setParameter('entrepriseIds', $entrepriseIds);
            }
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

    /**
     * Interventions d’une entreprise positionnées sur l’année (réalisées via doneAt, planifiées via plannedAt).
     *
     * @return list<SeoIntervention>
     */
    public function findForEntrepriseInYear(Entreprise $entreprise, int $year): array
    {
        $from = new \DateTimeImmutable(sprintf('%d-01-01 00:00:00', $year));
        $to = $from->modify('+1 year');

        return $this->createQueryBuilder('i')
            ->innerJoin('i.type', 't')
            ->addSelect('t')
            ->leftJoin('i.createdBy', 'u')
            ->addSelect('u')
            ->andWhere('i.entreprise = :entreprise')
            ->andWhere('(
                (i.status = :done AND i.doneAt >= :from AND i.doneAt < :to)
                OR
                (i.status = :planned AND i.plannedAt >= :from AND i.plannedAt < :to)
            )')
            ->setParameter('entreprise', $entreprise)
            ->setParameter('done', SeoIntervention::STATUS_DONE)
            ->setParameter('planned', SeoIntervention::STATUS_PLANNED)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->addOrderBy('i.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
