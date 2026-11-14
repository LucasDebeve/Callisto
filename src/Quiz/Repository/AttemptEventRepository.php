<?php

declare(strict_types=1);

namespace App\Quiz\Repository;

use App\Quiz\Entity\Attempt;
use App\Quiz\Entity\AttemptEvent;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AttemptEvent>
 */
class AttemptEventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AttemptEvent::class);
    }

    /** @return list<AttemptEvent> dans l'ordre chronologique du serveur */
    public function findForAttempt(Attempt $attempt): array
    {
        return $this->findBy(['attempt' => $attempt], ['occurredMs' => 'ASC', 'id' => 'ASC']);
    }

    public function countFromClient(Attempt $attempt): int
    {
        return $this->count(['attempt' => $attempt, 'fromClient' => true]);
    }

    /**
     * @param list<Attempt> $attempts
     *
     * @return array<string, list<AttemptEvent>> identifiant de tentative => événements
     */
    public function findForAttempts(array $attempts): array
    {
        if ([] === $attempts) {
            return [];
        }
        /** @var list<AttemptEvent> $rows */
        $rows = $this->createQueryBuilder('e')
            ->where('e.attempt IN (:attempts)')
            ->setParameter('attempts', $attempts)
            ->orderBy('e.occurredMs', 'ASC')
            ->addOrderBy('e.id', 'ASC')
            ->getQuery()
            ->getResult();
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row->getAttempt()->getId()][] = $row;
        }

        return $result;
    }
}
