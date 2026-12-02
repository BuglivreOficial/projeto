<?php
namespace App\Models;

/**
 * Catalog category. Shares its whole shape with the other taxonomy entities through Taxonomy;
 * only the slug fallback is specific to this entity.
 */
final class Category extends Taxonomy
{
    protected static function slugFallback(): string
    {
        return 'categoria';
    }
}
