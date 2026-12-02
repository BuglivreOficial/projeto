<?php
namespace App\Controllers\Catalog;

use App\Models\Taxonomy;
use App\Repositories\TaxonomyRepository;
use Core\Http\Response;

/**
 * Shared behaviour of the public taxonomy catalogs (categories, types and authors). They expose the
 * same list of active entities, so only the route and the label differ between the concrete
 * controllers.
 */
abstract class TaxonomyController
{
    public function __construct(protected TaxonomyRepository $repository) {}

    /**
     * List every active entity as its public representation.
     */
    protected function activeList(): Response
    {
        return Response::json(array_map(
            static fn (Taxonomy $model): array => $model->toArray(),
            $this->repository->allActive()
        ));
    }
}
