<?php

declare(strict_types=1);

namespace App\Repository;

use App\Alert\AlertType;
use App\Entity\Entreprise;
use App\Entity\EntrepriseAlertConfig;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<EntrepriseAlertConfig>
 */
class EntrepriseAlertConfigRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EntrepriseAlertConfig::class);
    }

    public function findOneByEntrepriseAndType(Entreprise $entreprise, string $type): ?EntrepriseAlertConfig
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.entreprise = :entreprise')
            ->andWhere('c.type = :type')
            ->setParameter('entreprise', $entreprise)
            ->setParameter('type', $type)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Charge la config ou en crée une désactivée (seuil 75 %, sans emails).
     */
    public function getOrCreate(Entreprise $entreprise, string $type = AlertType::TIME_CREDIT_USAGE): EntrepriseAlertConfig
    {
        $existing = $this->findOneByEntrepriseAndType($entreprise, $type);
        if ($existing instanceof EntrepriseAlertConfig) {
            return $existing;
        }

        return (new EntrepriseAlertConfig())
            ->setEntreprise($entreprise)
            ->setType($type)
            ->setEnabled(false)
            ->setThresholdPercent(EntrepriseAlertConfig::DEFAULT_TIME_CREDIT_THRESHOLD_PERCENT)
            ->setRecipientEmails([]);
    }

    /**
     * @return list<EntrepriseAlertConfig>
     */
    public function findEnabledByType(string $type): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.type = :type')
            ->andWhere('c.enabled = :enabled')
            ->setParameter('type', $type)
            ->setParameter('enabled', true)
            ->getQuery()
            ->getResult();
    }
}
