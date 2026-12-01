<?php
namespace App\Models;

use Core\Support\Str;

final class Manga
{
    public const STATUS_IN_PROGRESS = 'andamento';
    public const STATUS_COMPLETED = 'completo';
    public const STATUS_HIATUS = 'hiato';
    public const STATUS_CANCELLED = 'cancelado';

    /** Statuses accepted by the administration endpoints. */
    public const STATUSES = [
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_HIATUS,
        self::STATUS_CANCELLED,
    ];

    /**
     * @param int $id Primary key
     * @param string $name Display name
     * @param string $slug Unique URL friendly identifier, derived from the name
     * @param string $cover Public path of the uploaded cover image
     * @param string $synopsis Short description
     * @param string $status Publication status, one of STATUSES
     * @param int $authorId Author the manga belongs to
     * @param bool $active Whether the manga is currently enabled
     * @param list<int> $categoryIds Categories the manga is associated with
     * @param list<MangaTitle> $titles Alternative titles used to broaden the search
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly string $cover,
        public readonly string $synopsis,
        public readonly string $status,
        public readonly int $authorId,
        public readonly bool $active = true,
        public readonly array $categoryIds = [],
        public readonly array $titles = []
    ) {}

    /**
     * Build a manga from a row of the mangas table.
     * @param array $row Row of the mangas table
     * @param list<int> $categoryIds Associated category ids
     * @param list<MangaTitle> $titles Alternative titles
     */
    public static function fromRow(array $row, array $categoryIds = [], array $titles = []): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['name'],
            (string) $row['slug'],
            (string) $row['cover'],
            (string) $row['synopsis'],
            (string) $row['status'],
            (int) $row['author_id'],
            (bool) $row['is_active'],
            array_values(array_map('intval', $categoryIds)),
            array_values($titles)
        );
    }

    /**
     * Derive the manga slug from its name, falling back to "manga" when the name has no slug-able characters.
     * @param string $name Manga name
     */
    public static function slugify(string $name): string
    {
        return Str::slug($name) ?: 'manga';
    }

    /**
     * Whether the manga is currently enabled.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Public representation of the manga.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'cover' => $this->cover,
            'synopsis' => $this->synopsis,
            'status' => $this->status,
            'author_id' => $this->authorId,
            'active' => $this->active,
            'category_ids' => $this->categoryIds,
            'titles' => array_map(static fn (MangaTitle $title): array => $title->toArray(), $this->titles),
        ];
    }
}
