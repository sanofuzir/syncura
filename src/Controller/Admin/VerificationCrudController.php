<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Verification;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Psr\Clock\ClockInterface;

/**
 * Every try of every user. Read only: nobody can set "verified" by hand.
 *
 * @extends AbstractCrudController<Verification>
 */
final class VerificationCrudController extends AbstractCrudController
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Verification::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Verification')
            ->setEntityLabelInPlural('Verifications')
            ->setSearchFields(['user.email'])
            ->setDefaultSort(['startedAt' => 'DESC'])
            ->hideNullValues();
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('user', 'Account');
        // Not the reference: that stays between us and the provider, and EasyAdmin prints the real value in the page too.
        yield TextField::new('user', 'Status')->setSortable(false)
            ->formatValue(fn (mixed $value, Verification $verification): string => $verification->getStatusAt($this->clock->now())->label());
        yield DateTimeField::new('startedAt', 'Started');
        yield DateTimeField::new('finishedAt', 'Finished');
        yield DateTimeField::new('validUntil', 'Valid until');
    }
}
