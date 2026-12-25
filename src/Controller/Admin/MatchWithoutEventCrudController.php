<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\MatchStatus;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;

/** Matches that wait because no event fits them, so an admin knows which events to add. */
final class MatchWithoutEventCrudController extends HiddenMatchCrudController
{
    public function configureCrud(Crud $crud): Crud
    {
        return parent::configureCrud($crud)
            ->setEntityLabelInPlural('Matches without an event')
            ->setHelp(Crud::PAGE_INDEX, 'No event in the next 30 days fits them. Add events in these cities.')
            ->setDefaultSort(['noEventSince' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield from parent::configureFields($pageName);
        yield DateTimeField::new('noEventSince', 'Without an event since');
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->andWhere('entity.noEventSince IS NOT NULL')->andWhere('entity.status IN (:active)')->setParameter('active', MatchStatus::active());
    }
}
