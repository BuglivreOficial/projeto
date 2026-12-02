<?php
namespace App\Repositories;

use App\Models\Category;

/**
 * Persistence for catalog categories. The behaviour is fully inherited from TaxonomyRepository,
 * which parameterizes the table and the model.
 *
 * @extends TaxonomyRepository<\App\Models\Category>
 */
final class CategoryRepository extends TaxonomyRepository
{
    protected function model(): string
    {
        return Category::class;
    }

    protected function table(): string
    {
        return 'categories';
    }
}
