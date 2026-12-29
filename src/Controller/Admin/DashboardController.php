<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\ReportStatus;
use App\Enum\UserStatus;
use App\Repository\ReportRepository;
use App\Repository\UserRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

/** Only for ROLE_ADMIN (security.yaml: access_control). */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(private readonly UserRepository $users, private readonly ReportRepository $reports)
    {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', ['counts' => [
            'Users' => $this->users->count(),
            'Email not confirmed' => $this->users->count(['emailVerified' => false]),
            'Blocked' => $this->users->count(['status' => UserStatus::Blocked]),
        ]]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('SynCura');
    }

    public function configureCrud(): Crud
    {
        return parent::configureCrud()->setTimezone('Europe/Ljubljana')->setDefaultRowAction(Action::DETAIL);
    }

    /** Every section has a Show page, and a click on a row opens it (configureCrud). Sections only take away what they don't allow. */
    public function configureActions(): Actions
    {
        return parent::configureActions()->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Dashboard', 'fa fa-gauge');
        yield MenuItem::linkTo(UserCrudController::class, 'Users', 'fa fa-users');
        $open = $this->reports->count(['status' => ReportStatus::Open]);
        yield MenuItem::linkTo(ReportCrudController::class, 'Reports', 'fa fa-flag')->setBadge($open ?: null, 'danger');
        yield MenuItem::linkTo(HiddenMatchCrudController::class, 'Matches', 'fa fa-link');
        yield MenuItem::linkTo(MatchWithoutEventCrudController::class, 'Matches without an event', 'fa fa-link-slash');
        yield MenuItem::linkTo(AttemptCrudController::class, 'Suggestions', 'fa fa-paper-plane');
        yield MenuItem::linkTo(EventCrudController::class, 'Events', 'fa fa-calendar');
        yield MenuItem::linkTo(VenueCrudController::class, 'Venues', 'fa fa-location-dot');
        yield MenuItem::linkTo(CityCrudController::class, 'Cities', 'fa fa-city');
        yield MenuItem::linkTo(InterestCrudController::class, 'Interests', 'fa fa-heart');
        yield MenuItem::linkTo(ChallengeCrudController::class, 'Challenges', 'fa fa-puzzle-piece');
        yield MenuItem::linkTo(VerificationCrudController::class, 'Verifications', 'fa fa-id-card');
        yield MenuItem::linkTo(AdminLogCrudController::class, 'Admin log', 'fa fa-clipboard-list');
        yield MenuItem::linkToRoute('System', 'fa fa-heart-pulse', 'admin_system');
        // Not linkToRoute(): that opens the page under /admin?routeName=…
        yield MenuItem::linkToUrl('Back to SynCura', 'fa fa-arrow-left', $this->generateUrl('app_dashboard'));
    }
}
