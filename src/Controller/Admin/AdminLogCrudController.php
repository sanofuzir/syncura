<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AdminLog;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Read only.
 *
 * @extends AbstractCrudController<AdminLog>
 */
final class AdminLogCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return AdminLog::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Entry')
            ->setEntityLabelInPlural('Admin log')
            ->setSearchFields(['user.email', 'admin.email', 'reason'])
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->hideNullValues();
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        yield DateTimeField::new('createdAt', 'When');
        yield AssociationField::new('user', 'Account');
        yield TextField::new('actionLabel', 'What')->setSortable(false);
        yield TextField::new('reason');
        yield AssociationField::new('admin', 'By');
    }
}
