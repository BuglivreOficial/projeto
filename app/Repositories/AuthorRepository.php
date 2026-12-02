<?php
namespace App\Repositories;

use App\Models\Author;

/**
 * Persistence for catalog authors. The behaviour is fully inherited from TaxonomyRepository,
 * which parameterizes the table and the model.
 *
 * @extends TaxonomyRepository<\App\Models\Author>
 */
final class AuthorRepository extends TaxonomyRepository
{
    protected function model(): string
    {
        return Author::class;
    }

    protected function table(): string
    {
        return 'authors';
    }
}
