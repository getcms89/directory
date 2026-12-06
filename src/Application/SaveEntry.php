<?php

declare(strict_types=1);

namespace Cms89\Directory\Application;

use App\Media\Contracts\MediaLibrary;
use App\Shared\Error\UserFacingError;
use Cms89\Directory\Domain\Category;
use Cms89\Directory\Domain\Entry;
use Cms89\Directory\Domain\EntryData;
use Cms89\Directory\Infrastructure\Categories;
use Cms89\Directory\Infrastructure\Entries;
use Cms89\Directory\Infrastructure\OwnershipInvitations;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class SaveEntry
{
    public function __construct(
        private EntityManagerInterface $entities,
        private MediaLibrary $media,
        private Categories $categories,
        private OwnershipInvitations $invitations,
        private DescriptionFormatting $formatting,
        private Entries $entries,
    ) {
    }

    /**
     * @param list<string>                                     $removedPhotos
     * @param array<string, array{alt: string, position: int}> $photoDetails
     */
    public function __invoke(
        Entry $entry,
        EntryData $data,
        Category $category,
        ?int $version,
        ?string $ownerId,
        ?bool $publish,
        ?UploadedFile $upload,
        string $alt,
        array $removedPhotos,
        array $photoDetails,
        bool $clearOwner = false,
    ): void {
        $this->entities->getConnection()->transactional(function () use ($entry, $data, $category, $version, $ownerId, $publish, $upload, $alt, $removedPhotos, $photoDetails, $clearOwner): void {
            $categories = array_unique([$entry->categoryDefinition()->id(), $category->id()]);
            sort($categories, \SORT_STRING);
            foreach ($categories as $id) {
                if (null === $this->categories->lockVersion($id)) {
                    throw OptimisticLockException::lockFailed(Category::class);
                }
            }
            if (null !== $version) {
                $this->entries->lock($entry, $version);
                if (null === $publish && $ownerId !== $entry->ownerId()) {
                    throw OptimisticLockException::lockFailed(Entry::class);
                }
            }
            $this->formatting->normalize($entry, $data, null === $version);
            if (null !== $upload) {
                $retained = array_filter($entry->photos(), static fn ($photo): bool => !in_array($photo->id(), $removedPhotos, true));
                if (count($retained) >= 4) {
                    throw new UserFacingError('An entry can have up to four photos.');
                }
                $file = $this->media->upload($upload->getPathname(), $upload->getClientOriginalName());
                if ('image' !== $file->kind) {
                    throw new UserFacingError('Choose an image.');
                }
            }

            $entry->revise($data, $category);
            if (null !== $publish) {
                if (null !== $version && ($clearOwner || $ownerId !== $entry->ownerId())) {
                    $this->invitations->revoke($entry);
                }
                $entry->administer($ownerId, $publish);
            }
            foreach ($removedPhotos as $photoId) {
                $entry->removePhoto($photoId);
            }
            $entry->arrangePhotos($photoDetails);
            if (isset($file)) {
                $entry->addPhoto($file->id, $alt);
            }
            $this->entities->persist($entry);
            $this->entities->flush();
        });
    }
}
