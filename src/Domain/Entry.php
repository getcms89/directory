<?php

declare(strict_types=1);

namespace Cms89\Directory\Domain;

use App\Shared\Error\UserFacingError;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'plugin_directory_entries')]
#[ORM\Index(name: 'directory_published_name', columns: ['published', 'name'])]
#[ORM\Index(name: 'directory_owner', columns: ['owner_id'])]
#[ORM\Index(name: 'directory_category_entries', columns: ['category_id'])]
#[ORM\UniqueConstraint(name: 'directory_navigation_id', columns: ['navigation_id'])]
class Entry
{
    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(length: 32)]
    private readonly string $navigationId;

    #[ORM\Column(length: 160)]
    private string $name;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Category $category;

    #[ORM\Column(length: 255)]
    private string $address;

    #[ORM\Column(type: 'text')]
    private string $description;

    /** @var array<string, ?string> */
    #[ORM\Column]
    private array $links;

    #[ORM\Column(nullable: true)]
    private ?float $latitude;

    #[ORM\Column(nullable: true)]
    private ?float $longitude;

    /** @var Collection<int, Photo> */
    #[ORM\OneToMany(targetEntity: Photo::class, mappedBy: 'entry', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    private Collection $photos;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $ownerId = null;

    #[ORM\Column]
    private bool $published = false;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 120)]
        private readonly string $slug,
        EntryData $data,
        Category $category,
    ) {
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) || strlen($slug) > 120) {
            throw new UserFacingError('Use a lowercase, URL-friendly identifier.');
        }
        $this->navigationId = bin2hex(random_bytes(16));
        $this->photos = new ArrayCollection();
        $this->revise($data, $category);
    }

    public function revise(EntryData $data, Category $category): void
    {
        $this->touch();
        $this->name = $data->name;
        $this->category = $category;
        $this->address = $data->address;
        $this->description = $data->description;
        $this->links = [
            'website' => $data->website, 'source' => $data->source, 'instagram' => $data->instagram, 'facebook' => $data->facebook,
            'phone' => $data->phone, 'hours' => $data->hours, 'descriptionDocument' => $data->descriptionDocument,
        ];
        $this->latitude = $data->latitude;
        $this->longitude = $data->longitude;
    }

    public function data(): EntryData
    {
        return new EntryData($this->name, $this->category(), $this->address, $this->description,
            $this->links['website'] ?? null, $this->links['source'] ?? null, $this->links['instagram'] ?? null,
            $this->links['facebook'] ?? null, $this->latitude, $this->longitude, $this->phone(), $this->hours(), $this->descriptionDocumentJson());
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function navigationId(): string
    {
        return $this->navigationId;
    }

    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function category(): string
    {
        return $this->category->name();
    }

    public function categoryDefinition(): Category
    {
        return $this->category;
    }

    public function address(): string
    {
        return $this->address;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function descriptionDocumentJson(): ?string
    {
        return $this->links['descriptionDocument'] ?? null;
    }

    public function descriptionDocument(): ?array
    {
        $json = $this->descriptionDocumentJson();

        return null === $json ? null : json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
    }

    public function latitude(): ?float
    {
        return $this->latitude;
    }

    public function longitude(): ?float
    {
        return $this->longitude;
    }

    public function ownerId(): ?string
    {
        return $this->ownerId;
    }

    public function published(): bool
    {
        return $this->published;
    }

    public function version(): int
    {
        return $this->version;
    }

    /** @return array<string, ?string> */
    public function links(): array
    {
        return array_intersect_key($this->links, ['website' => true, 'source' => true, 'instagram' => true, 'facebook' => true]);
    }

    public function phone(): ?string
    {
        return $this->links['phone'] ?? null;
    }

    public function telephoneHref(): ?string
    {
        $phone = $this->phone();
        if (null === $phone || '' === $phone) {
            return null;
        }
        if (str_starts_with($phone, '+')) {
            $phone = str_replace('(0)', '', $phone);
        }

        return 'tel:'.preg_replace('/[^+0-9]/', '', $phone);
    }

    public function hours(): ?string
    {
        return $this->links['hours'] ?? null;
    }

    public function administer(?string $ownerId, bool $published): void
    {
        $this->ownerId = $ownerId;
        $this->published = $published;
    }

    /** @return list<Photo> */
    public function photos(): array
    {
        return array_values($this->photos->toArray());
    }

    public function addPhoto(string $assetId, string $alt, string $credit = '', ?string $creditUrl = null): void
    {
        if ($this->photos->count() >= 4) {
            throw new UserFacingError('An entry can have up to four photos.');
        }
        if ($this->photos->exists(static fn (int $key, Photo $photo): bool => $assetId === $photo->assetId())) {
            throw new UserFacingError('This photo is already attached.');
        }
        $position = max([0, ...array_map(static fn (Photo $photo): int => $photo->position(), $this->photos())]) + 1;
        $this->photos->add(new Photo($this, $assetId, $alt, $position, $credit, $creditUrl));
    }

    /** @param array<string, array{alt: string, position: int}> $updates */
    public function arrangePhotos(array $updates): void
    {
        $photos = $this->photos();
        usort($photos, static fn (Photo $a, Photo $b): int => [
            $updates[$a->id()]['position'] ?? $a->position(), $a->position(),
        ] <=> [
            $updates[$b->id()]['position'] ?? $b->position(), $b->position(),
        ]);
        foreach ($photos as $index => $photo) {
            $photo->reviseDisplay($updates[$photo->id()]['alt'] ?? $photo->alt(), $index + 1);
        }
    }

    public function removePhoto(string $photoId): void
    {
        foreach ($this->photos as $photo) {
            if ($photoId === $photo->id()) {
                $this->photos->removeElement($photo);
            }
        }
    }
}
