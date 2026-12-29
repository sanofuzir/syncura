<?php

declare(strict_types=1);

namespace App\Admin;

use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;

/** By the number of the match: ?filters[match]=5. The filter of EasyAdmin itself would load every match into a list. */
final class MatchFilter implements FilterInterface
{
    use FilterTrait;

    public static function new(): self
    {
        return (new self())->setFilterFqcn(self::class)->setProperty('match')->setFormType(IntegerType::class);
    }

    public function apply(QueryBuilder $queryBuilder, FilterDataDto $filterDataDto, ?FieldDto $fieldDto, EntityDto $entityDto): void
    {
        if (null !== $filterDataDto->getValue()) {
            $queryBuilder->andWhere('IDENTITY('.$filterDataDto->getEntityAlias().'.match) = :match')->setParameter('match', $filterDataDto->getValue());
        }
    }
}
