<?php

declare(strict_types=1);

namespace Cms89\Directory\UI\Http;

use Cms89\Cms\Content\Contracts\BlockPage;
use Cms89\Cms\Content\Contracts\BlockPages;
use Cms89\Cms\Identity\Contracts\CurrentIdentity;
use Cms89\Cms\Plugins\Contracts\PluginManager;
use Cms89\Directory\Application\Catalogue;
use Cms89\Directory\Application\DirectoryQuery;
use Cms89\Directory\DirectoryPlugin;
use Cms89\Directory\Domain\Entries;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class PublicDirectoryController extends AbstractController
{
    public const string SLUG = '[a-z0-9]+(?:-[a-z0-9]+)*';

    #[Route('/features/directory', name: 'directory_index', methods: ['GET'])]
    public function index(
        Catalogue $catalogue,
        PluginManager $plugins,
        #[MapQueryString(validationFailedStatusCode: Response::HTTP_BAD_REQUEST)] DirectoryQuery $query = new DirectoryQuery(),
    ): Response {
        if (!$plugins->isEnabled('directory')) {
            throw $this->createNotFoundException();
        }

        return $this->render('@Cms89Directory/index.html.twig', $catalogue->renderData($query, $this->generateUrl('directory_index')) + ['heading' => $catalogue->heading()]);
    }

    #[Route('/directory/{slug}', name: 'directory_entry', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    #[Route('/{pageSlug}/entries/{slug}', name: 'directory_page_entry', requirements: ['pageSlug' => BlockPage::SLUG, 'slug' => self::SLUG], methods: ['GET'])]
    public function entry(
        string $slug,
        Entries $entries,
        PluginManager $plugins,
        CurrentIdentity $identity,
        Catalogue $catalogue,
        BlockPages $pages,
        ?string $pageSlug = null,
    ): Response {
        if (!$plugins->isEnabled('directory')) {
            throw $this->createNotFoundException();
        }
        $entry = $entries->find($slug);
        if (null === $entry || !$entry->published()) {
            throw $this->createNotFoundException();
        }

        $mount = null === $pageSlug ? null : ($pages->mount($pageSlug, DirectoryPlugin::ENTRIES_BLOCK) ?? throw $this->createNotFoundException());
        $categoryId = $mount->settings['categoryId'] ?? '';
        if ('' !== $categoryId && $entry->categoryDefinition()->id() !== $categoryId) {
            throw $this->createNotFoundException();
        }

        $viewer = $identity->id();
        $route = null === $mount ? 'directory_entry' : 'directory_page_entry';
        $parameters = ['slug' => $entry->slug()] + (null === $mount ? [] : ['pageSlug' => $mount->page->slug]);

        return $this->render('@Cms89Directory/entry.html.twig', [
            'entry' => $entry,
            'language' => $catalogue->locale(),
            'owner' => null !== $viewer && $entry->ownerId() === $viewer,
            'directoryUrl' => $mount->url ?? $this->generateUrl('directory_index'),
            'directoryLabel' => $mount->page->title ?? $catalogue->heading(),
            'detailLayout' => $mount->settings['detailLayout'] ?? 'editorial',
            'hasDirectoryMap' => $mount->settings['showMap'] ?? true,
            'canonical' => $this->generateUrl($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL),
            'noIndex' => $mount->page->seo['noIndex'] ?? false,
        ], new Response(headers: ['Cache-Control' => 'private, no-store']));
    }
}
