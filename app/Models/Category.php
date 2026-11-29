<?php
namespace App\Models;

final class Category
{
    /**
     * @param int $id Primary key
     * @param string $name Display name
     * @param string $slug Unique URL friendly identifier
     * @param bool $active Whether the category is currently enabled
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $slug,
        public readonly bool $active = true
    ) {}

    /**
     * Build a category from a row of the categories table.
     * @param array $row Row of the categories table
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
     * Whether the category is currently enabled.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Public representation of the category.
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
