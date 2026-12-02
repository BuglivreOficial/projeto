<?php
namespace App\Repositories;

use App\Models\Type;

/**
 * Persistence for catalog types. The behaviour is fully inherited from TaxonomyRepository,
 * which parameterizes the table and the model.
 *
 * @extends TaxonomyRepository<\App\Models\Type>
 */
final class TypeRepository extends TaxonomyRepository
{
    protected function model(): string
    {
        return Type::class;
    }

    protected function table(): string
    {
        return 'types';
    }
}
