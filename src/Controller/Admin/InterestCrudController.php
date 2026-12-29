<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\TranslatedNameField;
use App\Entity\Interest;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Interests aren't deleted, because profiles use them: switch them off instead.
 *
 * @extends AbstractCrudController<Interest>
 */
final class InterestCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Interest::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Interest')
            ->setEntityLabelInPlural('Interests')
            ->setSearchFields(['name'])
            ->setDefaultSort(['name' => 'ASC'])
            ->setPaginatorPageSize(50);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name')->setHelp('In English');
        yield TranslatedNameField::new('translations', 'In other languages');
        yield BooleanField::new('active', 'Can be chosen')->renderAsSwitch(false);
    }
}
