<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\SideFilter;
use App\Admin\TranslatedNameField;
use App\Entity\Challenge;
use App\Enum\ChallengeStage;
use App\Enum\ChallengeType;
use App\Enum\Side;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

/**
 * Challenges aren't deleted, because people may have had them: switch them off instead.
 *
 * @extends AbstractCrudController<Challenge>
 */
final class ChallengeCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Challenge::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Challenge')
            ->setEntityLabelInPlural('Challenges')
            ->setHelp(Crud::PAGE_INDEX, 'Everybody who is going to an event gets one, matched or not. Never write anything that suggests there is a match. Nothing sexual, dangerous, illegal or humiliating, no alcohol, no money, no contact details.')
            ->setSearchFields(['text', 'translations'])
            ->setDefaultSort(['stage' => 'ASC', 'difficulty' => 'ASC', 'id' => 'ASC'])
            ->setPaginatorPageSize(100)
            ->setFormOptions(['attr' => ['novalidate' => 'novalidate']]);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('type')->setChoices(array_combine(array_map(static fn (ChallengeType $type): string => $type->label(), ChallengeType::cases()), array_column(ChallengeType::cases(), 'value'))))
            ->add(ChoiceFilter::new('difficulty')->setChoices(array_combine(range(1, Challenge::MAX_DIFFICULTY), range(1, Challenge::MAX_DIFFICULTY))))
            ->add(ChoiceFilter::new('stage')->setChoices(array_combine(array_map(static fn (ChallengeStage $stage): string => $stage->label(), ChallengeStage::cases()), array_column(ChallengeStage::cases(), 'value'))))
            ->add(SideFilter::new('side', 'For'))
            ->add('active');
    }

    public function configureFields(string $pageName): iterable
    {
        yield ChoiceField::new('stage')->setChoices(array_combine(array_map(static fn (ChallengeStage $stage): string => $stage->label(), ChallengeStage::cases()), ChallengeStage::cases()));
        yield IntegerField::new('difficulty')->setHelp('From 1 (easy) to 5 (hard)')->setFormTypeOption('attr', ['min' => 1, 'max' => Challenge::MAX_DIFFICULTY]);
        yield ChoiceField::new('type')->setChoices(array_combine(array_map(static fn (ChallengeType $type): string => $type->label(), ChallengeType::cases()), ChallengeType::cases()));
        yield TextareaField::new('text')->setHelp('In English');
        yield TranslatedNameField::new('translations', 'In other languages')->setRequired(true)->setFormTypeOption('long', true);
        yield ChoiceField::new('side', 'For')->setChoices(['Soulmate' => Side::Soulmate, 'Orbit' => Side::Orbit])->setRequired(false)
            ->setFormTypeOption('placeholder', 'Both sides')->setEmptyData(null)
            ->formatValue(static fn (mixed $value, Challenge $challenge): string => $challenge->getSide()?->label() ?? 'Both sides');
        yield BooleanField::new('active')->renderAsSwitch(false);
    }
}
