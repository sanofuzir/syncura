<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Report;
use App\Enum\ReportStatus;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Psr\Clock\ClockInterface;

/**
 * Admins change only the status and their note.
 *
 * @extends AbstractCrudController<Report>
 */
final class ReportCrudController extends AbstractCrudController
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Report::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Report')
            ->setEntityLabelInPlural('Reports')
            ->setHelp(Crud::PAGE_INDEX, 'Open a user to pause matching or to block the account. Never tell the reporter who it was.')
            ->setSearchFields(['text', 'note', 'reporter.email', 'reported.email', 'event.title'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        \assert($entityInstance instanceof Report);
        $entityInstance->updateClosedAt($this->clock->now());
        parent::updateEntity($entityManager, $entityInstance);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('status')->setChoices(array_combine(array_map(static fn (ReportStatus $status): string => $status->label(), ReportStatus::cases()), array_column(ReportStatus::cases(), 'value'))));
    }

    public function configureFields(string $pageName): iterable
    {
        yield DateTimeField::new('createdAt', 'Sent')->hideOnForm();
        yield TextField::new('reasonLabel', 'Reason')->setSortable(false)->hideOnForm();
        yield ChoiceField::new('status')->setChoices(array_combine(array_map(static fn (ReportStatus $status): string => $status->label(), ReportStatus::cases()), ReportStatus::cases()))
            ->renderAsBadges([ReportStatus::Open->value => 'danger', ReportStatus::InReview->value => 'warning', ReportStatus::Closed->value => 'secondary']);
        yield AssociationField::new('reported', 'About')->hideOnForm();
        yield AssociationField::new('reporter', 'From')->hideOnForm();
        yield AssociationField::new('event')->hideOnForm();
        yield TextField::new('code', 'Code entered')->onlyOnDetail();
        yield TextareaField::new('text', 'What happened')->onlyOnDetail();
        yield TextareaField::new('note')->hideOnIndex();
    }
}
