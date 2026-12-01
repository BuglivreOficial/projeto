<?php
namespace App\Models;

/**
 * An alternative title of a manga. The display name lives in Manga::$name; this carries the
 * extra spellings (romaji, native, english, synonyms, abbreviations) that broaden the search.
 */
final class MangaTitle
{
    public const TYPE_ROMAJI = 'romaji';
    public const TYPE_NATIVE = 'native';
    public const TYPE_ENGLISH = 'english';
    public const TYPE_SYNONYM = 'synonym';
    public const TYPE_ABBREVIATION = 'abbreviation';

    /** Title types accepted by the administration endpoints. */
    public const TYPES = [
        self::TYPE_ROMAJI,
        self::TYPE_NATIVE,
        self::TYPE_ENGLISH,
        self::TYPE_SYNONYM,
        self::TYPE_ABBREVIATION,
    ];

    /**
     * @param string $title Alternative title text
     * @param string $type One of TYPES
     */
    public function __construct(
        public readonly string $title,
        public readonly string $type = self::TYPE_SYNONYM
    ) {}

    /**
     * Build a title from a row of the manga_titles table.
     * @param array $row Row of the manga_titles table
     */
    public static function fromRow(array $row): self
    {
        return new self((string) $row['title'], (string) $row['type']);
    }

    /**
     * Whether the given type is one of the accepted title types.
     * @param string $type Title type
     */
    public static function isValidType(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    /**
     * Public representation of the title.
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'type' => $this->type,
        ];
    }
}
