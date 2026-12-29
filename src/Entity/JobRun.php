<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Job;
use App\Repository\JobRunRepository;
use Doctrine\ORM\Mapping as ORM;

/** One nightly run: when it started and whether all its parts are done. Only numbers, nothing about people. */
#[ORM\Entity(repositoryClass: JobRunRepository::class, readOnly: true)]
#[ORM\Index(fields: ['job', 'startedAt'])]
class JobRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Changed only in the database (JobRunRepository), because several workers can finish parts at once. */
    #[ORM\Column]
    private int $done = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    public function __construct(
        #[ORM\Column(length: 20)]
        private Job $job,
        /** Matching: one for each city and side. */
        #[ORM\Column]
        private int $parts,
        #[ORM\Column]
        private \DateTimeImmutable $startedAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getJob(): Job
    {
        return $this->job;
    }

    public function getParts(): int
    {
        return $this->parts;
    }

    public function getDone(): int
    {
        return $this->done;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }
}
