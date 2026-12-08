<?php
namespace App\Controllers\Catalog;

use App\Models\Comment;
use App\Models\Manga;
use App\Models\User;
use App\Repositories\CommentRepository;
use App\Repositories\MangaRepository;
use App\Requests\CreateCommentRequest;
use Core\Attributes\Auth;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use Core\Database\Database;
use Core\Exceptions\ForbiddenException;
use Core\Exceptions\NotFoundException;
use Core\Exceptions\ValidationException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;
use Core\Support\Pagination;

/**
 * Comments on a manga: public reading, authenticated writing. Authors and moderators may delete.
 */
final class CommentController
{
    private MangaRepository $mangas;
    private CommentRepository $comments;

    /**
     * The dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(?MangaRepository $mangas = null, ?CommentRepository $comments = null)
    {
        $this->mangas = $mangas ?? new MangaRepository(Database::connection());
        $this->comments = $comments ?? new CommentRepository(Database::connection());
    }

    #[Router('/mangas/{slug}/comments', methods: ['GET'])]
    #[RateLimit(maxAttempts: 60, window: 60)]
    public function index(Request $request, string $slug): Response
    {
        $manga = $this->manga($slug);
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->comments->paginate($manga->id, $page, $perPage);

        return Response::json(Pagination::wrap(
            array_map(static fn (Comment $comment): array => $comment->toArray(), $result['items']),
            $result['total'],
            $page,
            $perPage
        ));
    }

    #[Router('/mangas/{slug}/comments', methods: ['POST'])]
    #[Auth]
    #[RateLimit(maxAttempts: 20, window: 60)]
    #[Validate(CreateCommentRequest::class)]
    public function store(AuthenticatedUser $user, CreateCommentRequest $data, string $slug): Response
    {
        $manga = $this->manga($slug);
        $comment = $this->comments->create($user->id, $manga->id, $data->body);

        return Response::json($comment->toArray(), 201, 'Comment posted.');
    }

    #[Router('/comments/{id}/replies', methods: ['POST'])]
    #[Auth]
    #[RateLimit(maxAttempts: 20, window: 60)]
    #[Validate(CreateCommentRequest::class)]
    public function reply(AuthenticatedUser $user, CreateCommentRequest $data, string $id): Response
    {
        $parent = ctype_digit($id) ? $this->comments->findById((int) $id) : null;

        if ($parent === null) {
            throw new NotFoundException('Comment not found.');
        }

        if ($parent->parentId !== null) {
            throw new ValidationException(['parent_id' => ['You can only reply to a top-level comment.']]);
        }

        $manga = $this->mangas->findById($parent->mangaId);

        if ($manga === null || !$manga->isActive()) {
            throw new NotFoundException('Manga not found.');
        }

        $reply = $this->comments->create($user->id, $manga->id, $data->body, $parent->id);

        return Response::json($reply->toArray(), 201, 'Reply posted.');
    }

    #[Router('/comments/{id}', methods: ['DELETE'])]
    #[Auth]
    #[RateLimit(maxAttempts: 30, window: 60)]
    public function destroy(AuthenticatedUser $user, string $id): Response
    {
        $comment = ctype_digit($id) ? $this->comments->findById((int) $id) : null;

        if ($comment === null) {
            throw new NotFoundException('Comment not found.');
        }

        if ($comment->userId !== $user->id && !in_array($user->role, [User::ROLE_MODERATOR, User::ROLE_ADMIN], true)) {
            throw new ForbiddenException('You cannot delete this comment.');
        }

        $this->comments->delete($comment->id);

        return Response::json(null, 200, 'Comment deleted.');
    }

    /**
     * Resolve the addressed active manga or fail with 404.
     */
    private function manga(string $slug): Manga
    {
        $manga = $this->mangas->findActiveBySlug($slug);

        if ($manga === null) {
            throw new NotFoundException('Manga not found.');
        }

        return $manga;
    }
}
