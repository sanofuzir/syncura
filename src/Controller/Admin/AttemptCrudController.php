<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\MatchFilter;
use App\Entity\Attempt;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Read only.
 *
 * @extends AbstractCrudController<Attempt>
 */
final class AttemptCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Attempt::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Suggestion')
            ->setEntityLabelInPlural('Suggestions')
            ->setHelp(Crud::PAGE_INDEX, 'Secret, like the matches.')
            ->setSearchFields(['event.title', 'match.id'])
            ->setDefaultSort(['sendAt' => 'DESC'])
            ->overrideTemplate('crud/index', 'admin/suggestions.html.twig')
            ->hideNullValues();
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(MatchFilter::new());
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('match');
        yield AssociationField::new('event');
        yield TextField::new('statusLabel', 'Status')->setSortable(false);
        yield DateTimeField::new('sendAt', 'Planned for');
        yield DateTimeField::new('sentAt', 'Sent');
        yield DateTimeField::new('finishedAt', 'Finished');
        yield DateTimeField::new('fellThroughAt', 'Told the one who is going')->onlyOnDetail();
    }
}
