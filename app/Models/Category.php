<?php
namespace App\Models;

final class Category
{
    /** Common Latin accented characters mapped to their ASCII counterpart, for slug generation. */
    private const TRANSLITERATION = [
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a', 'å' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n', 'ý' => 'y', 'ÿ' => 'y',
    ];

    /**
     * @param int $id Primary key
     * @param string $name Display name
     * @param string $slug Unique URL friendly identifier, derived from the name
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
     * Derive a URL friendly slug from a category name: lowercase ASCII, digits and single hyphens.
     * @param string $name Category name
     */
    public static function slugify(string $name): string
    {
        $transliterated = strtr(mb_strtolower($name), self::TRANSLITERATION);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $transliterated), '-');

        return $slug === '' ? 'categoria' : $slug;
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
