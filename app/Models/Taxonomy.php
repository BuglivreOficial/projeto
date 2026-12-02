<?php
namespace App\Models;

use Core\Support\Str;

/**
 * Shared shape of the catalog taxonomy entities (category, type, author): a unique display name,
 * a system-generated slug and an active flag. Concrete models only declare their slug fallback, so
 * the identical behaviour lives here instead of being copied by every entity.
 */
abstract class Taxonomy
{
    /**
     * @param int $id Primary key
     * @param string $name Display name
     * @param string $slug Unique URL friendly identifier, derived from the name
     * @param bool $active Whether the entity is currently enabled
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly bool $active = true
    ) {}

    /**
     * Build an entity from a row of its table.
     * @param array $row Row of the taxonomy table
     */
    public static function fromRow(array $row): static
    {
        return new static(
            (int) $row['id'],
            (string) $row['name'],
            (string) $row['slug'],
            (bool) $row['is_active']
        );
    }

    /**
     * Derive the slug from the name, falling back to the entity default when nothing slug-able remains.
     * @param string $name Display name
     */
    public static function slugify(string $name): string
    {
        return Str::slug($name) ?: static::slugFallback();
    }

    /**
     * Whether the entity is currently enabled.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Public representation of the entity.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'active' => $this->active,
        ];
    }

    /**
     * Fallback slug used when the name has no slug-able characters.
     */
    abstract protected static function slugFallback(): string;
}
