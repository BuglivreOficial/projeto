<?php
namespace App\Controllers\Admin;

use App\Models\Taxonomy;
use App\Models\User;
use App\Repositories\TaxonomyRepository;
use Core\Exceptions\ConflictException;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Support\Pagination;

/**
 * Shared behaviour of the catalog taxonomy administration (categories, types and authors), whose
 * endpoints differ only by route, DTO and label. The concrete controllers declare just the routes
 * and the label; pagination, the 404 resolution and the name uniqueness rule live here so they are
 * written once.
 */
abstract class AdminTaxonomyController
{
    /** Roles allowed to manage taxonomy entities: moderators and admins. */
    protected const MANAGERS = [User::ROLE_MODERATOR, User::ROLE_ADMIN];

    public function __construct(protected TaxonomyRepository $repository) {}

    /**
     * Singular label used in the messages, e.g. "Category".
     */
    abstract protected function label(): string;

    /**
     * Paginated listing of every entity, active and inactive.
     */
    protected function respondPage(Request $request): Response
    {
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->repository->paginate($page, $perPage);

        return Response::json(Pagination::wrap(
            array_map(static fn (Taxonomy $model): array => $model->toArray(), $result['items']),
            $result['total'],
            $page,
            $perPage
        ));
    }

    /**
     * Create an entity from its name, rejecting a name already in use.
     */
    protected function respondCreated(string $name): Response
    {
        $this->assertNameIsAvailable($name);

        return Response::json($this->repository->create($name)->toArray(), 201, $this->label() . ' created.');
    }

    /**
     * Rename the addressed entity; a missing name keeps the current one.
     */
    protected function respondUpdated(string $id, ?string $name): Response
    {
        $target = $this->find($id);
        $name ??= $target->name;

        $this->assertNameIsAvailable($name, $target->id);

        return Response::json($this->repository->update($target->id, $name)->toArray(), 200, $this->label() . ' updated.');
    }

    /**
     * Enable the addressed entity.
     */
    protected function respondActivated(string $id): Response
    {
        $target = $this->find($id);

        return Response::json($this->repository->activate($target->id)->toArray(), 200, $this->label() . ' activated.');
    }

    /**
     * Disable the addressed entity.
     */
    protected function respondDeactivated(string $id): Response
    {
        $target = $this->find($id);

        return Response::json($this->repository->deactivate($target->id)->toArray(), 200, $this->label() . ' deactivated.');
    }

    /**
     * Permanently remove the addressed entity.
     */
    protected function respondDeleted(string $id): Response
    {
        $target = $this->find($id);

        $this->repository->delete($target->id);

        return Response::json(null, 200, $this->label() . ' deleted.');
    }

    /**
     * Resolve the addressed entity or fail with 404.
     */
    protected function find(string $id): Taxonomy
    {
        $entity = ctype_digit($id) ? $this->repository->findById((int) $id) : null;

        if ($entity === null) {
            throw new NotFoundException($this->label() . ' not found.');
        }

        return $entity;
    }

    /**
     * Reject a name already used by another entity. The generated slug is the normalized key, so
     * names that normalize alike collide. The addressed entity is ignored so an update keeps its name.
     */
    private function assertNameIsAvailable(string $name, ?int $ignoreId = null): void
    {
        $existing = $this->repository->findByName($name);

        if ($existing !== null && $existing->id !== $ignoreId) {
            throw new ConflictException('The ' . strtolower($this->label()) . ' name is already taken.');
        }
    }
}
