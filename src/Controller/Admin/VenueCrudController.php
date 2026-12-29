<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Venue;
use App\Repository\EventRepository;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/** @extends AbstractCrudController<Venue> */
final class VenueCrudController extends AbstractCrudController
{
    public function __construct(private readonly EventRepository $events)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Venue::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Venue')
            ->setEntityLabelInPlural('Venues')
            ->setSearchFields(['name', 'address', 'city.name'])
            ->setDefaultSort(['name' => 'ASC'])
            ->setFormOptions(['attr' => ['novalidate' => 'novalidate']]);
    }

    public function configureActions(Actions $actions): Actions
    {
        // The database refuses to delete a venue with events too.
        $unused = fn (Action $action): Action => $action->displayIf(fn (Venue $venue): bool => 0 === $this->events->count(['venue' => $venue]));

        return $actions->disable(Action::BATCH_DELETE)->update(Crud::PAGE_INDEX, Action::DELETE, $unused)->update(Crud::PAGE_DETAIL, Action::DELETE, $unused);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('city')->add('public');
    }

    public function configureFields(string $pageName): iterable
    {
        // Moving a venue or making it private would change its events too.
        $venue = $this->getContext()?->getEntity()->getInstance();
        $used = $venue instanceof Venue && null !== $venue->getId() && 0 < $this->events->count(['venue' => $venue]);
        yield TextField::new('name');
        yield TextField::new('address')->setHelp('Street and number, without the city');
        yield AssociationField::new('city')->setRequired(true)->setFormTypeOption('placeholder', 'Choose a city')->setDisabled($used)->setHelp($used ? 'Can’t change: this venue has events.' : '');
        yield BooleanField::new('public', 'Public place')->renderAsSwitch(false)->setDisabled($used)->setHelp('Anybody can walk in and other people are around. Only public places can be used for events.');
    }
}
