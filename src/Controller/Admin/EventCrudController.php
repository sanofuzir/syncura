<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Event;
use App\Entity\Interest;
use App\Enum\EventStatus;
use App\Enum\Side;
use App\Event\EventManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A new event is a draft. Publish and Cancel have their own buttons.
 *
 * @extends AbstractCrudController<Event>
 */
final class EventCrudController extends AbstractCrudController
{
    public function __construct(private readonly EventManager $events)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Event::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Event')
            ->setEntityLabelInPlural('Events')
            ->setSearchFields(['title', 'venue.name', 'venue.city.name'])
            ->setDefaultSort(['startsAt' => 'DESC'])
            ->setFormOptions(['attr' => ['novalidate' => 'novalidate']]);
    }

    public function configureActions(Actions $actions): Actions
    {
        $canEdit = fn (Action $action): Action => $action->displayIf($this->events->canEdit(...));
        $canDelete = fn (Action $action): Action => $action->displayIf($this->events->canDelete(...));
        $id = static fn (Event $event): array => ['id' => $event->getId()];

        return $actions
            ->disable(Action::BATCH_DELETE)
            ->update(Crud::PAGE_INDEX, Action::EDIT, $canEdit)->update(Crud::PAGE_DETAIL, Action::EDIT, $canEdit)
            ->update(Crud::PAGE_INDEX, Action::DELETE, $canDelete)->update(Crud::PAGE_DETAIL, Action::DELETE, $canDelete)
            ->add(Crud::PAGE_INDEX, Action::new('publish', 'Publish')->linkToRoute('admin_event_publish', $id)->displayIf($this->events->canPublish(...)))
            ->add(Crud::PAGE_INDEX, Action::new('cancel', 'Cancel the event')->linkToRoute('admin_event_cancel', $id)->displayIf($this->events->canCancel(...)));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status')->setChoices(array_combine(array_map(static fn (EventStatus $status): string => $status->label(), EventStatus::cases()), array_column(EventStatus::cases(), 'value'))))
            ->add('venue');
    }

    public function configureFields(string $pageName): iterable
    {
        $event = $this->getContext()?->getEntity()->getInstance();
        yield TextField::new('title');
        yield TextareaField::new('description')->hideOnIndex();
        yield AssociationField::new('venue')->setRequired(true)->setFormTypeOption('placeholder', 'Choose a venue')
            ->setHelp('Only public places')
            ->setQueryBuilder(static function (QueryBuilder $query) use ($event): void {
                $query->andWhere('entity.public = true')->orderBy('entity.name');
                // People in this city already see it, so it can't move to another one.
                if ($event instanceof Event && $event->isPublished()) {
                    $query->andWhere('entity.city = :city')->setParameter('city', $event->getCity());
                }
            });
        // As the clock in that city shows it, so EasyAdmin must not convert it.
        foreach (['localStart' => 'Start', 'localEnd' => 'End'] as $field => $label) {
            yield DateTimeField::new($field, $label)->setTimezone('UTC')->setHelp('Local time in the city of the venue')->setRequired(true);
        }
        yield ChoiceField::new('side', 'For')->setChoices(['Soulmate' => Side::Soulmate, 'Orbit' => Side::Orbit])->setRequired(false)
            ->setFormTypeOption('placeholder', 'Both sides')->setEmptyData(null)
            ->formatValue(static fn (mixed $value, Event $event): string => $event->getSide()?->label() ?? 'Both sides');
        // EasyAdmin shows only how many there are, and doesn't escape what a formatter returns.
        yield AssociationField::new('interests')->setFormTypeOption('by_reference', false)->hideOnIndex()->setTemplateName('crud/field/text')
            ->formatValue(static fn (mixed $value, Event $event): string => htmlspecialchars(implode(', ', $event->getInterests()->map(static fn (Interest $interest): string => $interest->getName())->toArray())) ?: '–');
        yield UrlField::new('ticketUrl', 'Tickets')->setHelp('The organiser’s page, starting with https://')->hideOnIndex();
        yield ChoiceField::new('status')->hideOnForm()->renderAsBadges([EventStatus::Draft->value => 'secondary', EventStatus::Published->value => 'success', EventStatus::Cancelled->value => 'danger']);
    }

    public function edit(AdminContext $context): KeyValueStore|Response
    {
        $this->allowIf($this->events->canEdit(...), $context);

        return parent::edit($context);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->events->update($entityInstance);
    }

    public function delete(AdminContext $context): KeyValueStore|Response
    {
        $this->allowIf($this->events->canDelete(...), $context);

        return parent::delete($context);
    }

    #[AdminRoute('/{id}/publish', name: 'publish', options: ['methods' => ['GET', 'POST']])]
    public function publish(Event $event, Request $request): Response
    {
        return $this->ask($request, $event, $this->events->canPublish($event), 'Publish', 'Everybody in this city sees it at once. A published event can’t be deleted or moved to another city.', $this->events->publish(...));
    }

    #[AdminRoute('/{id}/cancel', name: 'cancel', options: ['methods' => ['GET', 'POST']])]
    public function cancel(Event $event, Request $request): Response
    {
        return $this->ask($request, $event, $this->events->canCancel($event), 'Cancel the event', 'Everybody who is going or got it as a suggestion is told. This can’t be undone.', $this->events->cancel(...), 'danger');
    }

    /**
     * @param \Closure(Event): bool $rule
     * @param AdminContext<Event>   $context
     */
    private function allowIf(\Closure $rule, AdminContext $context): void
    {
        $event = $context->getEntity()->getInstance();
        if ($event instanceof Event && !$rule($event)) {
            throw $this->createAccessDeniedException('This event can’t be changed any more.');
        }
    }

    /** @param \Closure(Event): void $do */
    private function ask(Request $request, Event $event, bool $allowed, string $title, string $text, \Closure $do, string $style = 'primary'): Response
    {
        if (!$allowed) {
            throw $this->createNotFoundException();
        }
        $form = $this->createForm(FormType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $do($event);
            $this->addFlash('success', $event->getTitle().': '.lcfirst($event->getStatus()->label()).'.');

            return $this->redirectToRoute('admin_event_index');
        }

        return $this->render('admin/action.html.twig', [
            'form' => $form, 'heading' => $title.': '.$event->getTitle(), 'title' => $title, 'text' => $text,
            'style' => $style, 'back' => $this->generateUrl('admin_event_index'),
        ]);
    }
}
