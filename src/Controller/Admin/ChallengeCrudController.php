<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\SideFilter;
use App\Admin\TranslatedNameField;
use App\Challenge\ChallengeManager;
use App\Entity\Challenge;
use App\Entity\Event;
use App\Entity\User;
use App\Enum\ChallengeStage;
use App\Enum\ChallengeType;
use App\Enum\Side;
use App\Form\ChallengeSendType;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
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
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Challenges aren't deleted, because people may have had them: switch them off instead.
 *
 * @extends AbstractCrudController<Challenge>
 */
final class ChallengeCrudController extends AbstractCrudController
{
    public function __construct(private readonly ChallengeManager $challenges)
    {
    }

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
        $send = Action::new('send', 'Send')->linkToRoute('admin_challenge_send', static fn (Challenge $challenge): array => ['id' => $challenge->getId()])
            ->displayIf(static fn (Challenge $challenge): bool => $challenge->isActive());

        return $actions
            ->disable(Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, $send)->add(Crud::PAGE_DETAIL, $send);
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
        yield IntegerField::new('difficulty')->setHelp('From 1 (easy) to 5 (hard)')
            ->formatValue(static fn (?int $value): string => $value.' of '.Challenge::MAX_DIFFICULTY)->setFormTypeOption('attr', ['min' => 1, 'max' => Challenge::MAX_DIFFICULTY]);
        yield ChoiceField::new('type')->setChoices(array_combine(array_map(static fn (ChallengeType $type): string => $type->label(), ChallengeType::cases()), ChallengeType::cases()));
        yield TextareaField::new('text')->setHelp('In English, up to '.Challenge::MAX_LENGTH.' characters');
        yield TranslatedNameField::new('translations', 'In other languages')->setRequired(true)->setFormTypeOption('long', true)->setHelp('Up to '.Challenge::MAX_LENGTH.' characters');
        yield ChoiceField::new('side', 'For')->setChoices(['Soulmate' => Side::Soulmate, 'Orbit' => Side::Orbit])->setRequired(false)
            ->setFormTypeOption('placeholder', 'Both sides')->setEmptyData(null)
            ->formatValue(static fn (mixed $value, Challenge $challenge): string => $challenge->getSide()?->label() ?? 'Both sides');
        yield BooleanField::new('active')->renderAsSwitch(false);
    }

    /** Two steps: choose who, then confirm the number of people. Nothing is sent before that. */
    #[AdminRoute('/{id}/send', name: 'send', options: ['methods' => ['GET', 'POST']])]
    public function send(Challenge $challenge, Request $request, #[CurrentUser] User $admin): Response
    {
        if (!$challenge->isActive()) {
            throw $this->createNotFoundException();
        }
        $form = $this->createForm(ChallengeSendType::class, options: ['challenge' => $challenge])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $target = $form->get('target')->getData();
            $people = $this->challenges->countReceivers($challenge, $target);
            // Somebody else can say "going" in the meantime: then the new number has to be confirmed.
            if (0 === $people || $request->request->getString('people') !== (string) $people) {
                return $this->render('admin/challenge_send.html.twig', [
                    'form' => $form, 'challenge' => $challenge, 'target' => ChallengeSendType::label($target), 'people' => $people,
                    'changed' => $request->request->has('people'), 'later' => ChallengeStage::AtEvent === $challenge->getStage(),
                    'back' => $this->generateUrl('admin_challenge_send', ['id' => $challenge->getId()]),
                ]);
            }
            $people = $target instanceof Event ? $this->challenges->sendToEvent($challenge, $target, $admin) : $this->challenges->sendToMatch($challenge, $target, $admin);
            $this->addFlash($people ? 'success' : 'warning', $people ? "Sent. People who got it: $people." : 'Nobody got it: nobody is going, or they had it before or don’t want challenges.');

            return $this->redirectToRoute('admin_challenge_detail', ['entityId' => $challenge->getId()]);
        }
        $text = match ($challenge->getStage()) {
            ChallengeStage::BeforeEvent => 'Everybody who is going gets it at once.',
            ChallengeStage::AtEvent => 'Everybody who is going gets it. They see it when the event starts.',
            ChallengeStage::AfterMatch => 'Both people get it at once. You can choose only a confirmed match.',
        };

        return $this->render('admin/action.html.twig', [
            'form' => $form, 'heading' => 'Send a challenge', 'title' => 'Continue', 'text' => $challenge.' '.$text.' Who had it before or doesn’t want challenges is left out. You see the number of people before it is sent.',
            'style' => 'primary', 'back' => $this->generateUrl('admin_challenge_detail', ['entityId' => $challenge->getId()]),
        ]);
    }
}
