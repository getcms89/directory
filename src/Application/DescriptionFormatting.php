<?php

declare(strict_types=1);

namespace Cms89\Directory\Application;

use Cms89\Cms\Content\Contracts\DocumentFormat;
use Cms89\Cms\Shared\Error\UserFacingError;
use Cms89\Directory\Domain\Entry;
use Cms89\Directory\Domain\EntryData;

final readonly class DescriptionFormatting
{
    private const array NODES = ['doc', 'paragraph', 'text', 'hardBreak', 'bulletList', 'listItem'];

    public function __construct(private DocumentFormat $documents)
    {
    }

    public function normalize(Entry $entry, EntryData $data, bool $isNew): void
    {
        $json = $data->descriptionDocument;
        if (null === $json || '' === $json) {
            $data->descriptionDocument = null;

            return;
        }
        // The text field remains editable without JavaScript. Replacing it removes the old formatting.
        if (!$isNew && $json === $entry->descriptionDocumentJson() && $data->description !== $entry->description()) {
            $data->descriptionDocument = null;

            return;
        }

        $error = 'Use paragraphs, bold, italics, bullet lists or links to an HTTP or HTTPS address.';
        if (strlen($json) > 20000) {
            throw new InvalidFormattedDescription($error);
        }
        try {
            $document = json_decode($json, true, depth: 16, flags: \JSON_THROW_ON_ERROR);
            if (!is_array($document)) {
                throw new InvalidFormattedDescription($error);
            }
            $this->check($document, $error);
            $document = $this->documents->normalize($document);
            $description = trim($this->documents->plainText($document));
        } catch (\JsonException|UserFacingError) {
            throw new InvalidFormattedDescription($error);
        }
        if ('' === $description || mb_strlen($description) > 3000) {
            throw new InvalidFormattedDescription('Enter a description of up to 3,000 characters.');
        }
        $data->description = $description;
        $data->descriptionDocument = json_encode($document, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    private function check(array $node, string $error): void
    {
        if (!in_array($node['type'] ?? null, self::NODES, true) || array_key_exists('attrs', $node)) {
            throw new InvalidFormattedDescription($error);
        }
        $marks = $node['marks'] ?? [];
        if (!is_array($marks)) {
            throw new InvalidFormattedDescription($error);
        }
        foreach ($marks as $mark) {
            if (!is_array($mark) || !in_array($mark['type'] ?? null, ['bold', 'italic', 'link'], true)) {
                throw new InvalidFormattedDescription($error);
            }
            if ('link' === $mark['type']) {
                $url = $mark['attrs']['href'] ?? null;
                if (!is_string($url) || !preg_match('~\Ahttps?://~i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
                    throw new InvalidFormattedDescription($error);
                }
            }
        }
        $children = $node['content'] ?? [];
        if (!is_array($children)) {
            throw new InvalidFormattedDescription($error);
        }
        foreach ($children as $child) {
            if (!is_array($child)) {
                throw new InvalidFormattedDescription($error);
            }
            $this->check($child, $error);
        }
    }
}
