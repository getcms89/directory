<?php

declare(strict_types=1);

namespace Cms89\Directory\UI\Http;

use App\Content\Contracts\BlockPages;
use App\Identity\Contracts\ActiveAccounts;
use App\Identity\Contracts\CurrentIdentity;
use App\Media\Contracts\MediaLibrary;
use App\Plugins\Contracts\PluginConflict;
use App\Plugins\Contracts\PluginListContext;
use App\Plugins\Contracts\PluginManager;
use App\Shared\Error\UserFacingError;
use Cms89\Directory\Application\DeleteEntry;
use Cms89\Directory\Application\InvalidFormattedDescription;
use Cms89\Directory\Application\SaveEntry;
use Cms89\Directory\Domain\Entry;
use Cms89\Directory\Domain\EntryData;
use Cms89\Directory\Infrastructure\Categories;
use Cms89\Directory\Infrastructure\DirectoryBlock;
use Cms89\Directory\Infrastructure\Entries;
use Cms89\Directory\Infrastructure\OwnershipInvitations;
use Cms89\Directory\UI\Catalogue;
use Cms89\Directory\UI\EntryForm;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ManageDirectoryController extends AbstractController
{
    public function __construct(
        private readonly Entries $entries,
        private readonly Categories $categories,
        private readonly PluginListContext $list,
        private readonly TranslatorInterface $translator,
        private readonly PluginManager $plugins,
        private readonly CurrentIdentity $identity,
        private readonly ActiveAccounts $accounts,
        private readonly Catalogue $catalogue,
        private readonly SaveEntry $saveEntry,
        private readonly OwnershipInvitations $invitations,
    ) {
    }

    #[Route('/admin/plugins/directory', name: 'admin_directory', alias: 'admin_directory_index', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function admin(Request $request, BlockPages $pages): Response
    {
        $plugin = $this->plugins->get('directory');
        $label = fn (string $key): string => $this->translator->trans($key, domain: 'directory', locale: $plugin->settings['language']);
        $settings = $this->createFormBuilder([...$plugin->settings, 'version' => (string) $plugin->version], ['csrf_token_id' => 'directory_settings', 'translation_domain' => false])
            ->add('heading', TextType::class, ['label' => $label('Directory title'), 'required' => false, 'empty_data' => '', 'constraints' => [new Assert\Length(max: 120)]])
            ->add('language', ChoiceType::class, ['label' => $label('Language'), 'choices' => ['English' => 'en', 'Français' => 'fr']])
            ->add('version', HiddenType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Regex('/\A\d{1,9}\z/')]])
            ->getForm()->handleRequest($request);

        if ($settings->isSubmitted() && $settings->isValid()) {
            try {
                $values = $settings->getData();
                $this->plugins->configure('directory', (int) $values['version'], array_diff_key($values, ['version' => true]));
                $this->addFlash('success', $this->translator->trans('Directory settings saved.', domain: 'directory', locale: $values['language']));

                return $this->redirectToRoute('admin_directory', $this->list->parameters(), status: Response::HTTP_SEE_OTHER);
            } catch (PluginConflict|UserFacingError $error) {
                $settings->addError(new FormError($error->getMessage()));
            }
        }

        return $this->render('@Cms89Directory/admin.html.twig', [
            'plugin' => $plugin, 'plugin_context' => $this->list->parameters(), 'placements' => $pages->placements(DirectoryBlock::NAME), 'entries' => $this->entries->forAdministration(), 'categoryCount' => count($this->categories->all()), 'settingsForm' => $settings->createView(),
        ], new Response(status: $settings->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/admin/plugins/directory/new', name: 'admin_directory_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function createEntry(Request $request): Response
    {
        return $this->edit($request, null, true);
    }

    #[Route('/admin/plugins/directory/{slug}/edit', name: 'admin_directory_edit', requirements: ['slug' => PublicDirectoryController::SLUG], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function adminEdit(Request $request, string $slug): Response
    {
        return $this->edit($request, $this->entries->find($slug) ?? throw $this->createNotFoundException(), true);
    }

    #[Route('/admin/plugins/directory/{slug}/delete', name: 'admin_directory_delete', requirements: ['slug' => PublicDirectoryController::SLUG], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function adminDelete(Request $request, string $slug, DeleteEntry $delete): Response
    {
        $entry = $this->entries->find($slug) ?? throw $this->createNotFoundException();
        $language = $this->catalogue->locale();
        $form = $this->createFormBuilder(['version' => (string) $entry->version()], [
            'csrf_token_id' => 'delete_directory_entry:'.$entry->navigationId(),
        ])->add('version', HiddenType::class, [
            'constraints' => [new Assert\NotBlank(), new Assert\Regex('/\A[1-9]\d{0,8}\z/')],
        ])->getForm()->handleRequest($request);

        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $delete($entry, (int) $form->get('version')->getData());
                $this->addFlash('success', $this->translator->trans('Directory entry deleted.', domain: 'directory', locale: $language));

                return $this->redirectToRoute('admin_directory', $this->list->parameters(), status: Response::HTTP_SEE_OTHER);
            } catch (OptimisticLockException|RetryableException) {
                $status = Response::HTTP_CONFLICT;
                $form->addError(new FormError($this->translator->trans('The entry changed. Reload before deleting it.', domain: 'directory', locale: $language)));
            }
        }

        return $this->render('@Cms89Directory/delete.html.twig', [
            'entry' => $entry, 'deleteForm' => $form->createView(), 'language' => $language, 'plugin_context' => $this->list->parameters(),
        ], new Response(status: $status, headers: ['Cache-Control' => 'private, no-store']));
    }

    #[Route('/account/directory', name: 'directory_mine', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function mine(): Response
    {
        return $this->render('@Cms89Directory/mine.html.twig', [
            'entries' => $this->entries->forAdministration($this->ownerId()), 'language' => $this->catalogue->locale(),
        ], new Response(headers: ['Cache-Control' => 'private, no-store']));
    }

    #[Route('/account/directory/{slug}/edit', name: 'directory_edit', requirements: ['slug' => PublicDirectoryController::SLUG], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function editOwned(Request $request, string $slug): Response
    {
        return $this->edit($request, $this->owned($slug), false);
    }

    #[Route('/account/directory/{slug}/photos/{id}', name: 'directory_private_photo', requirements: ['slug' => PublicDirectoryController::SLUG, 'id' => '[a-f0-9]{32}'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function photo(string $slug, string $id, MediaLibrary $media): BinaryFileResponse
    {
        $entry = $this->isGranted('ROLE_ADMIN') ? $this->entries->find($slug) ?? throw $this->createNotFoundException() : $this->owned($slug);
        foreach ($entry->photos() as $photo) {
            if ($id === $photo->id() && null !== $image = $media->binary($photo->assetId())) {
                return new BinaryFileResponse($image->path, headers: [
                    'Content-Type' => $image->mimeType,
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'private, no-store',
                ], public: false);
            }
        }
        throw $this->createNotFoundException();
    }

    #[Route('/account/directory/{slug}/preview', name: 'directory_preview', requirements: ['slug' => PublicDirectoryController::SLUG], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function preview(string $slug): Response
    {
        $entry = $this->isGranted('ROLE_ADMIN') ? $this->entries->find($slug) ?? throw $this->createNotFoundException() : $this->owned($slug);

        return $this->render('@Cms89Directory/entry.html.twig', [
            'entry' => $entry, 'owner' => true, 'ownerPreview' => true, 'language' => $this->catalogue->locale(),
            'detailLayout' => 'editorial', 'hasDirectoryMap' => false,
        ], new Response(headers: ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']));
    }

    private function edit(Request $request, ?Entry $entry, bool $administrator): Response
    {
        $data = $entry?->data() ?? new EntryData();
        $ownerId = $entry?->ownerId();
        $ownerEmail = null !== $ownerId ? $this->accounts->emailById($ownerId) : null;
        $photos = [];
        foreach ($entry?->photos() ?? [] as $photo) {
            $photos[$photo->id()] = $photo->alt();
        }
        $categories = [];
        foreach ($this->categories->all() as $category) {
            $categories[$category->name()] = $category->id();
        }
        $form = $this->createForm(EntryForm::class, $data, [
            'csrf_token_id' => 'directory_entry:'.($entry?->navigationId() ?? 'new'), 'is_new' => null === $entry,
            'version' => $entry?->version() ?? 1, 'administrator' => $administrator, 'owner_email' => $ownerEmail,
            'published' => $entry?->published() ?? false, 'photos' => $photos,
            'language' => $this->catalogue->locale(), 'categories' => $categories,
        ])->handleRequest($request);

        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $published = null;
                $clearOwner = false;
                $inviteEmail = null;
                if ($administrator) {
                    $email = $form->get('ownerEmail')->getData();
                    $clearOwner = $form->get('clearOwner')->getData();
                    if ($clearOwner) {
                        $ownerId = null;
                    } elseif (null !== $email && '' !== $email) {
                        $linkedOwner = $this->accounts->idByEmail($email);
                        if (null === $linkedOwner) {
                            $inviteEmail = $email;
                        } else {
                            $ownerId = $linkedOwner;
                        }
                    }
                    $published = (bool) $form->get('published')->getData();
                }
                $category = $this->categories->find($categories[$data->category] ?? '')
                    ?? throw new UserFacingError($this->translator->trans('Choose an existing category.', domain: 'directory', locale: $this->catalogue->locale()));
                $version = $form->has('version') ? (int) $form->get('version')->getData() : null;
                if (null === $entry) {
                    $slug = $form->get('slug')->getData();
                    if (null !== $this->entries->find($slug)) {
                        throw new UserFacingError('This URL identifier is already in use.');
                    }
                    $entry = new Entry($slug, $data, $category);
                }
                $photoDetails = [];
                foreach (array_keys($photos) as $photoId) {
                    $photoDetails[$photoId] = [
                        'alt' => $form->get('photo_alt_'.$photoId)->getData() ?? '',
                        'position' => $form->get('photo_position_'.$photoId)->getData(),
                    ];
                }
                ($this->saveEntry)($entry, $data, $category, $version, $ownerId, $published, $form->get('photo')->getData(),
                    $form->get('photoAlt')->getData() ?? '', $form->has('removePhotos') ? $form->get('removePhotos')->getData() : [], $photoDetails, $clearOwner);
                $this->addFlash('success', $this->translator->trans('Directory entry saved.', domain: 'directory', locale: $this->catalogue->locale()));

                if (null !== $inviteEmail) {
                    $request->getSession()->set('directory_invite_email:'.$entry->slug(), $inviteEmail);

                    return $this->redirectToRoute('admin_directory_invite_owner', ['slug' => $entry->slug()] + $this->list->parameters(), status: Response::HTTP_SEE_OTHER);
                }

                return $this->redirectToRoute($administrator ? 'admin_directory' : 'directory_mine', $administrator ? $this->list->parameters() : [], status: Response::HTTP_SEE_OTHER);
            } catch (OptimisticLockException|RetryableException) {
                $status = Response::HTTP_CONFLICT;
                $form->addError(new FormError('The entry changed. Reload before editing again.'));
            } catch (UniqueConstraintViolationException) {
                $status = Response::HTTP_CONFLICT;
                $form->addError(new FormError('This URL identifier is already in use.'));
            } catch (InvalidFormattedDescription $error) {
                $form->get('descriptionDocument')->addError(new FormError($this->translator->trans($error->getMessage(), domain: 'directory', locale: $this->catalogue->locale())));
            } catch (UserFacingError $error) {
                $form->addError(new FormError($this->translator->trans($error->getMessage(), domain: 'directory', locale: $this->catalogue->locale())));
            }
        }

        return $this->render('@Cms89Directory/edit.html.twig', [
            'entry' => $entry, 'plugin_context' => $administrator ? $this->list->parameters() : [], 'administrator' => $administrator,
            'has_invitation' => $administrator && null !== $entry && null !== $this->invitations->forEntry($entry),
            'has_categories' => [] !== $categories, 'entryForm' => $form->createView(), 'language' => $this->catalogue->locale(),
        ], new Response(status: $status, headers: ['Cache-Control' => 'private, no-store']));
    }

    private function owned(string $slug): Entry
    {
        $ownerId = $this->ownerId();
        $entry = $this->entries->find($slug);
        if (null === $entry || $entry->ownerId() !== $ownerId) {
            throw $this->createNotFoundException();
        }

        return $entry;
    }

    private function ownerId(): string
    {
        if (!$this->plugins->isEnabled('directory') || null === $id = $this->identity->id()) {
            throw $this->createNotFoundException();
        }

        return $id;
    }
}
