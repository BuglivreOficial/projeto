<?php
namespace App\Models;

/**
 * Catalog author. Shares its whole shape with the other taxonomy entities through Taxonomy;
 * only the slug fallback is specific to this entity.
 */
final class Author extends Taxonomy
{
    protected static function slugFallback(): string
    {
        return 'autor';
    }
}
