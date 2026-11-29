<?php
namespace Core\Support;

final class Str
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
     * Turn a value into a URL friendly slug: lowercase ASCII letters, digits and single hyphens.
     * Accented Latin characters are transliterated ("Ação" → "acao"); the result may be empty
     * when the value holds no slug-able characters.
     * @param string $value Source value
     */
    public static function slug(string $value): string
    {
        $transliterated = strtr(mb_strtolower($value), self::TRANSLITERATION);

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', $transliterated), '-');
    }
}
