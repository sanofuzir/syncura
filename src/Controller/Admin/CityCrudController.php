<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\TranslatedNameField;
use App\City\CityManager;
use App\Entity\City;
use App\Repository\ProfileRepository;
use App\Repository\VenueRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CountryField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TimezoneField;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cities are closed when they are added and opened with their own button.
 *
 * @extends AbstractCrudController<City>
 */
final class CityCrudController extends AbstractCrudController
{
    public function __construct(private readonly CityManager $cities, private readonly ProfileRepository $profiles, private readonly VenueRepository $venues)
    {
    }

    public static function getEntityFqcn(): string
    {
        return City::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('City')
            ->setEntityLabelInPlural('Cities')
            ->setSearchFields(['name'])
            ->setDefaultSort(['name' => 'ASC'])
            // The browser check of EasyAdmin only draws red borders. Without it our own messages are shown.
            ->setFormOptions(['attr' => ['novalidate' => 'novalidate']]);
    }

    public function configureActions(Actions $actions): Actions
    {
        $id = static fn (City $city): array => ['id' => $city->getId()];
        // A city with users or venues can only be closed. The database refuses to delete it too.
        $unused = fn (Action $action): Action => $action->displayIf(fn (City $city): bool => 0 === $this->profiles->count(['city' => $city]) + $this->venues->count(['city' => $city]));

        return $actions
            ->disable(Action::BATCH_DELETE)
            ->update(Crud::PAGE_INDEX, Action::DELETE, $unused)->update(Crud::PAGE_DETAIL, Action::DELETE, $unused)
            ->add(Crud::PAGE_INDEX, Action::new('open', 'Open')->linkToRoute('admin_city_open', $id)->displayIf(static fn (City $city): bool => !$city->isOpen()))
            ->add(Crud::PAGE_INDEX, Action::new('close', 'Close')->linkToRoute('admin_city_close', $id)->displayIf(static fn (City $city): bool => $city->isOpen()));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('open');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name')->setHelp('In English');
        yield TranslatedNameField::new('translations', 'In other languages');
        yield CountryField::new('country')->setRequired(true)->setFormTypeOption('placeholder', 'Choose a country');
        yield TimezoneField::new('timezone', 'Time zone')->setRequired(true)->setFormTypeOption('placeholder', 'Choose a time zone');
        yield NumberField::new('latitude')->setRequired(true)->setNumDecimals(5)->hideOnIndex();
        yield NumberField::new('longitude')->setRequired(true)->setNumDecimals(5)->hideOnIndex();
        yield BooleanField::new('open')->renderAsSwitch(false)->hideOnForm();
    }

    #[AdminRoute('/{id}/open', name: 'open', options: ['methods' => ['GET', 'POST']])]
    public function open(City $city, Request $request): Response
    {
        return $this->ask($request, $city, 'Open', 'Matching starts in this city. Everybody who waits for it gets an email.', $this->cities->open(...));
    }

    #[AdminRoute('/{id}/close', name: 'close', options: ['methods' => ['GET', 'POST']])]
    public function close(City $city, Request $request): Response
    {
        return $this->ask($request, $city, 'Close', 'Matching stops in this city. Users keep their profiles.', $this->cities->close(...));
    }

    /** @param \Closure(City): void $do */
    private function ask(Request $request, City $city, string $title, string $text, \Closure $do): Response
    {
        $form = $this->createForm(FormType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $do($city);
            $this->addFlash('success', $city->getName().($city->isOpen() ? ' is open.' : ' is closed.'));

            return $this->redirectToRoute('admin_city_index');
        }

        return $this->render('admin/action.html.twig', [
            'form' => $form, 'heading' => $title.': '.$city->getName(), 'title' => $title, 'text' => $text,
            'style' => 'primary', 'back' => $this->generateUrl('admin_city_index'),
        ]);
    }
}
