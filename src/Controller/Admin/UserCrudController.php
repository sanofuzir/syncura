<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Account\AccountModerator;
use App\Entity\User;
use App\Enum\UserStatus;
use App\Form\BlockUserType;
use App\Form\DateOfBirthType;
use App\Verification\VerificationManager;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Accounts: look, block, unblock and correct the date of birth. No passwords, consents, roles or deleting here.
 *
 * @extends AbstractCrudController<User>
 */
final class UserCrudController extends AbstractCrudController
{
    public function __construct(private readonly AccountModerator $moderator, private readonly VerificationManager $verifications)
    {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('User')
            ->setEntityLabelInPlural('Users')
            ->setSearchFields(['email'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $id = static fn (User $user): array => ['id' => $user->getId()];
        $block = Action::new('block', 'Block')->linkToRoute('admin_user_block', $id)
            ->displayIf(fn (User $user): bool => !$user->isBlocked() && $user !== $this->getUser());
        $unblock = Action::new('unblock', 'Unblock')->linkToRoute('admin_user_unblock', $id)
            ->displayIf(static fn (User $user): bool => $user->isBlocked());
        $pause = Action::new('pauseMatching', 'Pause matching')->linkToRoute('admin_user_pause_matching', $id)
            ->displayIf(static fn (User $user): bool => !$user->isMatchingPaused());
        $resume = Action::new('resumeMatching', 'Resume matching')->linkToRoute('admin_user_resume_matching', $id)
            ->displayIf(static fn (User $user): bool => $user->isMatchingPaused());
        $birth = Action::new('dateOfBirth', 'Correct date of birth')->linkToRoute('admin_user_date_of_birth', $id);
        $verification = Action::new('allowVerification', 'Allow another verification')->linkToRoute('admin_user_allow_verification', $id)
            ->displayIf(fn (User $user): bool => $this->verifications->needsAdmin($user));

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $block)->add(Crud::PAGE_INDEX, $unblock)
            ->add(Crud::PAGE_DETAIL, $block)->add(Crud::PAGE_DETAIL, $unblock)->add(Crud::PAGE_DETAIL, $pause)->add(Crud::PAGE_DETAIL, $resume)->add(Crud::PAGE_DETAIL, $birth)->add(Crud::PAGE_DETAIL, $verification);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('status')->setChoices(['Active' => UserStatus::Active->value, 'Blocked' => UserStatus::Blocked->value]));
    }

    public function configureFields(string $pageName): iterable
    {
        yield EmailField::new('email');
        yield ChoiceField::new('status')->renderAsBadges([UserStatus::Active->value => 'success', UserStatus::Blocked->value => 'danger']);
        yield BooleanField::new('emailVerified', 'Email confirmed')->renderAsSwitch(false)->hideOnIndex();
        yield BooleanField::new('matchingPaused', 'Matching paused')->renderAsSwitch(false)->hideOnIndex();
        yield DateField::new('dateOfBirth', 'Date of birth')->hideOnIndex();
        yield TextField::new('userIdentifier', 'Verification')->onlyOnDetail()
            ->formatValue(fn (mixed $value, User $user): string => $this->verifications->getStatus($user)->label());
        yield DateTimeField::new('createdAt', 'Created');
        yield DateTimeField::new('lastLoginAt', 'Last login');
    }

    #[AdminRoute('/{id}/block', name: 'block', options: ['methods' => ['GET', 'POST']])]
    public function block(User $user, Request $request, #[CurrentUser] User $admin): Response
    {
        if ($user === $admin) {
            throw $this->createAccessDeniedException('Admins can’t block themselves.');
        }
        $form = $this->createForm(BlockUserType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->moderator->block($user, $admin, $form->get('reason')->getData());

            return $this->done($user, 'The account is blocked.');
        }

        return $this->page($user, $form, 'Block', 'The user is logged out at once and can’t log in any more.', 'danger');
    }

    #[AdminRoute('/{id}/unblock', name: 'unblock', options: ['methods' => ['GET', 'POST']])]
    public function unblock(User $user, Request $request, #[CurrentUser] User $admin): Response
    {
        $form = $this->createForm(FormType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->moderator->unblock($user, $admin);

            return $this->done($user, 'The account is active again.');
        }

        return $this->page($user, $form, 'Unblock', 'The user can log in again.');
    }

    #[AdminRoute('/{id}/pause-matching', name: 'pause_matching', options: ['methods' => ['GET', 'POST']])]
    public function pauseMatching(User $user, Request $request, #[CurrentUser] User $admin): Response
    {
        $form = $this->createForm(BlockUserType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->moderator->pauseMatching($user, $admin, $form->get('reason')->getData());

            return $this->done($user, 'Matching is paused.');
        }

        return $this->page($user, $form, 'Pause matching', 'The hidden matches of this user end quietly and there are no new ones. The user can still log in and gets no email.', 'danger');
    }

    #[AdminRoute('/{id}/resume-matching', name: 'resume_matching', options: ['methods' => ['GET', 'POST']])]
    public function resumeMatching(User $user, Request $request, #[CurrentUser] User $admin): Response
    {
        $form = $this->createForm(FormType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->moderator->resumeMatching($user, $admin);

            return $this->done($user, 'The user can be matched again.');
        }

        return $this->page($user, $form, 'Resume matching', 'The user can be matched again from the next night on.');
    }

    #[AdminRoute('/{id}/date-of-birth', name: 'date_of_birth', options: ['methods' => ['GET', 'POST']])]
    public function dateOfBirth(User $user, Request $request, #[CurrentUser] User $admin): Response
    {
        $form = $this->createForm(DateOfBirthType::class, ['dateOfBirth' => $user->getDateOfBirth()])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->moderator->changeDateOfBirth($user, $admin, $form->get('dateOfBirth')->getData());

            return $this->done($user, 'The date of birth is changed.');
        }

        return $this->page($user, $form, 'Correct date of birth', 'The admin log records who changed it and when, not the dates.');
    }

    #[AdminRoute('/{id}/allow-verification', name: 'allow_verification', options: ['methods' => ['GET', 'POST']])]
    public function allowVerification(User $user, Request $request, #[CurrentUser] User $admin): Response
    {
        if (!$this->verifications->needsAdmin($user)) {
            throw $this->createNotFoundException();
        }
        $form = $this->createForm(FormType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->verifications->allowAnotherTry($user, $admin);

            return $this->done($user, 'The user can try again.');
        }

        return $this->page($user, $form, 'Allow another verification', 'The user was rejected several times. They get new tries; you can’t verify them yourself.');
    }

    private function page(User $user, FormInterface $form, string $title, string $text, string $style = 'primary'): Response
    {
        return $this->render('admin/action.html.twig', [
            'form' => $form, 'heading' => $title.': '.$user->getEmail(), 'title' => $title, 'text' => $text,
            'style' => $style, 'back' => $this->generateUrl('admin_user_detail', ['entityId' => $user->getId()]),
        ]);
    }

    private function done(User $user, string $message): Response
    {
        $this->addFlash('success', $message);

        return $this->redirectToRoute('admin_user_detail', ['entityId' => $user->getId()]);
    }
}
