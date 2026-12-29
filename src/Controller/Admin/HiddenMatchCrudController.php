<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\HiddenMatch;
use App\Enum\MatchStatus;
use App\Enum\Side;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/**
 * Read only: nobody makes or ends a match by hand.
 *
 * @extends AbstractCrudController<HiddenMatch>
 */
class HiddenMatchCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return HiddenMatch::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Match')
            ->setEntityLabelInPlural('Matches')
            ->setHelp(Crud::PAGE_INDEX, 'Secret: the two people don’t know about each other. Never tell them.')
            ->setSearchFields(['first.email', 'second.email'])
            ->setDefaultSort(['foundAt' => 'DESC'])
            ->hideNullValues();
    }

    public function configureActions(Actions $actions): Actions
    {
        $suggestions = Action::new('suggestions', 'Suggestions')->linkToRoute('admin_attempt_index', static fn (HiddenMatch $match): array => ['filters' => ['match' => $match->getId()]]);

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, $suggestions)->add(Crud::PAGE_DETAIL, $suggestions);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status')->setChoices(array_combine(array_map(static fn (MatchStatus $status): string => $status->label(), MatchStatus::cases()), array_column(MatchStatus::cases(), 'value'))))
            ->add(ChoiceFilter::new('side')->setChoices(array_combine(array_map(static fn (Side $side): string => $side->label(), Side::cases()), array_column(Side::cases(), 'value'))))
            ->add('city');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('first', 'Person');
        yield AssociationField::new('second', 'Person');
        yield TextField::new('sideLabel', 'Side')->setSortable(false);
        yield AssociationField::new('city');
        yield IntegerField::new('score');
        yield TextField::new('statusLabel', 'Status')->setSortable(false);
        yield DateTimeField::new('foundAt', 'Found');
        yield DateTimeField::new('closedAt', 'Closed');
    }
}
