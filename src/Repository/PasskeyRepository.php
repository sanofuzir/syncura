<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Passkey;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Webauthn\Bundle\Repository\CredentialRecordRepositoryInterface;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredentialUserEntity;

/** @extends ServiceEntityRepository<Passkey> */
class PasskeyRepository extends ServiceEntityRepository implements CredentialRecordRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Passkey::class);
    }

    /** @return list<Passkey> */
    public function findOf(User $user): array
    {
        return $this->findBy(['user' => $user], ['id' => 'ASC']);
    }

    public function findOneByRecord(CredentialRecord $record): ?Passkey
    {
        return $this->findOneBy(['hash' => Passkey::hash($record->publicKeyCredentialId)]);
    }

    /** @return list<CredentialRecord> */
    public function findAllForUserEntity(PublicKeyCredentialUserEntity $publicKeyCredentialUserEntity): array
    {
        return array_map(
            static fn (Passkey $passkey): CredentialRecord => $passkey->toRecord(),
            $this->findBy(['userHandle' => base64_encode($publicKeyCredentialUserEntity->id)]),
        );
    }

    public function findOneByCredentialId(string $publicKeyCredentialId): ?CredentialRecord
    {
        return $this->findOneBy(['hash' => Passkey::hash($publicKeyCredentialId)])?->toRecord();
    }
}
