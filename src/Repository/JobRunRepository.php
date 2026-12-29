<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\JobRun;
use App\Enum\Job;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;

/** @extends ServiceEntityRepository<JobRun> */
class JobRunRepository extends ServiceEntityRepository
{
    private const KEPT = '-3 months';

    public function __construct(ManagerRegistry $registry, private readonly ClockInterface $clock)
    {
        parent::__construct($registry, JobRun::class);
    }

    /** @return int the id, for finishPart() */
    public function start(Job $job, int $parts = 1): int
    {
        $now = $this->clock->now();
        $this->getEntityManager()->createQuery('DELETE FROM '.JobRun::class.' r WHERE r.startedAt < :old')->execute(['old' => $now->modify(self::KEPT)]);
        // Not flush(): that would also save what the caller has not finished yet.
        $connection = $this->getEntityManager()->getConnection();
        $connection->insert('job_run', ['job' => $job->value, 'parts' => $parts, 'done' => 0, 'started_at' => $now], ['started_at' => Types::DATETIME_IMMUTABLE]);
        $id = (int) $connection->lastInsertId();
        if (0 === $parts) {
            $this->finishIfDone($id);
        }

        return $id;
    }

    public function finishPart(int $id): void
    {
        $this->getEntityManager()->createQuery('UPDATE '.JobRun::class.' r SET r.done = r.done + 1 WHERE r.id = :id AND r.done < r.parts')->execute(['id' => $id]);
        $this->finishIfDone($id);
    }

    public function findLast(Job $job): ?JobRun
    {
        return $this->findOneBy(['job' => $job], ['startedAt' => 'DESC', 'id' => 'DESC']);
    }

    /** When the job was last finished. */
    public function findLastFinish(Job $job): ?\DateTimeImmutable
    {
        return $this->createQueryBuilder('r')->select('r.finishedAt')->where('r.job = :job AND r.finishedAt IS NOT NULL')->setParameter('job', $job)
            ->orderBy('r.finishedAt', \SortDirection::Descending)->setMaxResults(1)->getQuery()->getOneOrNullResult()['finishedAt'] ?? null;
    }

    /** @return list<JobRun> */
    public function findNewest(int $limit): array
    {
        return $this->findBy([], ['startedAt' => 'DESC', 'id' => 'DESC'], $limit);
    }

    private function finishIfDone(int $id): void
    {
        $this->getEntityManager()->createQuery('UPDATE '.JobRun::class.' r SET r.finishedAt = :now WHERE r.id = :id AND r.done >= r.parts AND r.finishedAt IS NULL')
            ->execute(['id' => $id, 'now' => $this->clock->now()]);
    }
}
