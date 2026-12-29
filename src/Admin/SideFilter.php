<?php

declare(strict_types=1);

namespace App\Admin;

use App\Enum\Side;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;

/** Soulmate, Orbit, or "Both sides", which is saved as null. */
final class SideFilter implements FilterInterface
{
    use FilterTrait;

    private const BOTH = 'both';

    public static function new(string $property, string $label): self
    {
        return (new self())
            ->setFilterFqcn(self::class)
            ->setProperty($property)
            ->setLabel($label)
            ->setFormType(ChoiceType::class)
            ->setFormTypeOption('expanded', true)
            ->setFormTypeOption('choices', ['Both sides' => self::BOTH, Side::Soulmate->label() => Side::Soulmate->value, Side::Orbit->label() => Side::Orbit->value]);
    }

    public function apply(QueryBuilder $queryBuilder, FilterDataDto $filterDataDto, ?FieldDto $fieldDto, EntityDto $entityDto): void
    {
        $field = $filterDataDto->getEntityAlias().'.'.$filterDataDto->getProperty();
        if (self::BOTH === $filterDataDto->getValue()) {
            $queryBuilder->andWhere("$field IS NULL");
        } elseif (null !== $filterDataDto->getValue()) {
            $queryBuilder->andWhere("$field = :side")->setParameter('side', $filterDataDto->getValue());
        }
    }
}
