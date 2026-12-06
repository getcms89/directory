<?php

declare(strict_types=1);

namespace Cms89\Directory\UI\Http;

use App\Plugins\Contracts\PluginListContext;
use App\Shared\Error\UserFacingError;
use Cms89\Directory\Application\DeleteCategory;
use Cms89\Directory\Domain\Category;
use Cms89\Directory\Infrastructure\Categories;
use Cms89\Directory\Infrastructure\Entries;
use Cms89\Directory\UI\Catalogue;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_ADMIN')]
final class ManageCategoriesController extends AbstractController
{
    public function __construct(
        private readonly Categories $categories,
        private readonly EntityManagerInterface $entities,
        private readonly PluginListContext $list,
        private readonly Catalogue $catalogue,
        private readonly TranslatorInterface $translations,
    ) {
    }

    #[Route('/admin/plugins/directory/categories', name: 'admin_directory_categories', methods: ['GET', 'POST'])]
    public function create(Request $request): Response
    {
        return $this->edit($request, null);
    }

    #[Route('/admin/plugins/directory/categories/{id}/edit', name: 'admin_directory_category_edit', requirements: ['id' => '[a-f0-9]{32}'], methods: ['GET', 'POST'])]
    public function rename(Request $request, string $id): Response
    {
        return $this->edit($request, $this->categories->find($id) ?? throw $this->createNotFoundException());
    }

    #[Route('/admin/plugins/directory/categories/{id}/delete', name: 'admin_directory_category_delete', requirements: ['id' => '[a-f0-9]{32}'], methods: ['GET', 'POST'])]
    public function delete(Request $request, string $id, Entries $entries, DeleteCategory $delete): Response
    {
        $category = $this->categories->find($id) ?? throw $this->createNotFoundException();
        $language = $this->catalogue->locale();
        $label = fn (string $message): string => $this->translations->trans($message, domain: 'directory', locale: $language);
        $count = $entries->countIn($category);
        $replacements = array_values(array_filter($this->categories->all(), static fn (Category $item): bool => $item->id() !== $id));
        $form = $this->createFormBuilder(
            ['version' => (string) $category->version(), 'entryCount' => (string) $count],
            ['csrf_token_id' => 'delete_directory_category:'.$id, 'translation_domain' => false],
        )
            ->add('version', HiddenType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Regex('/\A[1-9]\d{0,8}\z/')]])
            ->add('entryCount', HiddenType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Regex('/\A(?:0|[1-9]\d{0,8})\z/')]])
            ->add('replacement', ChoiceType::class, [
                'required' => $count > 0, 'label' => $label('Replacement category'), 'placeholder' => $label('Choose a category'),
                'choices' => $replacements, 'choice_label' => static fn (Category $item): string => $item->name(),
                'choice_value' => static fn (?Category $item): string => $item?->id() ?? '',
                'choice_translation_domain' => false, 'invalid_message' => $label('Choose another category for these entries.'),
            ])
            ->getForm()->handleRequest($request);

        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $delete($category, (int) $form->get('version')->getData(), (int) $form->get('entryCount')->getData(), $form->get('replacement')->getData());
                $this->addFlash('success', $label('Directory category deleted.'));

                return $this->redirectToRoute('admin_directory_categories', $this->list->parameters(), status: Response::HTTP_SEE_OTHER);
            } catch (OptimisticLockException|RetryableException|ForeignKeyConstraintViolationException) {
                $status = Response::HTTP_CONFLICT;
                $form->addError(new FormError($label('The category or its entries changed. Review the confirmation before trying again.')));
            } catch (UserFacingError $error) {
                $form->get('replacement')->addError(new FormError($label($error->getMessage())));
            }
        }

        return $this->render('@Cms89Directory/category_delete.html.twig', [
            'category' => $category, 'entryCount' => $count, 'hasReplacements' => [] !== $replacements,
            'deleteForm' => $form->createView(), 'conflict' => Response::HTTP_CONFLICT === $status,
            'language' => $language, 'plugin_context' => $this->list->parameters(),
        ], new Response(status: $status, headers: ['Cache-Control' => 'private, no-store']));
    }

    private function edit(Request $request, ?Category $category): Response
    {
        $language = $this->catalogue->locale();
        $label = fn (string $message): string => $this->translations->trans($message, domain: 'directory', locale: $language);
        // Keep this list available to render an error even if a concurrent insert closes the entity manager.
        $categories = $this->categories->all();
        $entryCounts = $this->categories->entryCounts();
        $formBuilder = $this->createFormBuilder(
            ['name' => $category?->name(), 'version' => $category ? (string) $category->version() : null],
            ['csrf_token_id' => 'directory_category:'.($category?->id() ?? 'new'), 'translation_domain' => false],
        )->add('name', TextType::class, [
            'label' => $label('Category name'),
            'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 100)],
        ]);
        if (null !== $category) {
            $formBuilder->add('version', HiddenType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Regex('/\A[1-9]\d{0,8}\z/')]]);
        }
        $form = $formBuilder->getForm()->handleRequest($request);

        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        if ($form->isSubmitted() && $form->isValid()) {
            $name = $form->get('name')->getData();
            $existing = $this->categories->findByName($name);
            if (null !== $existing && $existing->id() !== $category?->id()) {
                $form->get('name')->addError(new FormError($label('This category already exists.')));
            } else {
                try {
                    if (null === $category) {
                        $this->entities->persist(new Category($name));
                    } else {
                        $this->entities->lock($category, LockMode::OPTIMISTIC, (int) $form->get('version')->getData());
                        $category->rename($name);
                    }
                    $this->entities->flush();
                    $this->addFlash('success', $label('Directory category saved.'));

                    return $this->redirectToRoute('admin_directory_categories', $this->list->parameters(), status: Response::HTTP_SEE_OTHER);
                } catch (OptimisticLockException) {
                    $status = Response::HTTP_CONFLICT;
                    $form->addError(new FormError($label('The category changed. Reload before editing it.')));
                } catch (UniqueConstraintViolationException) {
                    $status = Response::HTTP_CONFLICT;
                    $form->get('name')->addError(new FormError($label('This category already exists.')));
                }
            }
        }

        return $this->render('@Cms89Directory/categories.html.twig', [
            'categories' => $categories, 'entryCounts' => $entryCounts, 'category' => $category, 'categoryForm' => $form->createView(),
            'language' => $language, 'plugin_context' => $this->list->parameters(),
        ], new Response(status: $status));
    }
}
