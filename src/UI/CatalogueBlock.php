<?php

declare(strict_types=1);

namespace Cms89\Directory\UI;

use Cms89\Cms\Content\Contracts\BlockPresentation;
use Cms89\Cms\Content\Contracts\DynamicBlockRenderer;
use Cms89\Directory\Application\Catalogue;
use Cms89\Directory\Application\DirectoryQuery;
use Cms89\Directory\DirectoryPlugin;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AutoconfigureTag('app.document_block_renderer')]
final readonly class CatalogueBlock implements DynamicBlockRenderer
{
    public function __construct(
        private Catalogue $catalogue,
        private RequestStack $requests,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function name(): string
    {
        return DirectoryPlugin::ENTRIES_BLOCK;
    }

    public function present(array $settings, array $context): BlockPresentation
    {
        $request = $this->requests->getMainRequest();
        $parameters = $request?->query->all() ?? [];
        $query = new DirectoryQuery(
            is_string($search = $parameters['directory_q'] ?? null) ? mb_substr($search, 0, 160) : '',
            is_string($category = $parameters['directory_category'] ?? null) ? mb_substr($category, 0, 100) : '',
        );
        $action = $context['paginationUrl'] ?? $this->urls->generate('directory_index');

        return new BlockPresentation('@Cms89Directory/catalogue.html.twig', $this->catalogue->renderData($query, $action, $settings['showMap'] ?? true, $settings['categoryId'] ?? '')
            + ['pageSlug' => $context['pageSlug'] ?? null]);
    }
}
