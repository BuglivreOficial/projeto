<?php
namespace App\Models;

use Core\Support\Str;

final class Author
{
    /**
     * @param int $id Primary key
     * @param string $name Display name
     * @param string $slug Unique URL friendly identifier, derived from the name
     * @param bool $active Whether the author is currently enabled
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly bool $active = true
    ) {}

    /**
     * Build an author from a row of the authors table.
     * @param array $row Row of the authors table
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['name'],
            (string) $row['slug'],
            (bool) $row['is_active']
        );
    }

    /**
     * Derive the author slug from its name, falling back to "autor" when the name has no slug-able characters.
     * @param string $name Author name
     */
    public static function slugify(string $name): string
    {
        return Str::slug($name) ?: 'autor';
    }

    /**
     * Whether the author is currently enabled.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Public representation of the author.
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
}
