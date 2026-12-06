<?php
namespace App\Controllers\Library;

use App\Repositories\CommentRepository;
use App\Repositories\FavoriteRepository;
use App\Repositories\RatingRepository;
use App\Repositories\ReadingHistoryRepository;
use Core\Attributes\Auth;
use Core\Attributes\Router;
use Core\Database\Database;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;

/**
 * Personal statistics of the authenticated user: how many mangas they favorite, read, rate and comment.
 */
final class StatsController
{
    private FavoriteRepository $favorites;
    private ReadingHistoryRepository $history;
    private CommentRepository $comments;
    private RatingRepository $ratings;

    /**
     * The dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(
        ?FavoriteRepository $favorites = null,
        ?ReadingHistoryRepository $history = null,
        ?CommentRepository $comments = null,
        ?RatingRepository $ratings = null
    ) {
        $this->favorites = $favorites ?? new FavoriteRepository(Database::connection());
        $this->history = $history ?? new ReadingHistoryRepository(Database::connection());
        $this->comments = $comments ?? new CommentRepository(Database::connection());
        $this->ratings = $ratings ?? new RatingRepository(Database::connection());
    }

    #[Router('/stats', methods: ['GET'])]
    #[Auth]
    public function index(AuthenticatedUser $user): Response
    {
        return Response::json([
            'favorites' => $this->favorites->countForUser($user->id),
            'history' => $this->history->countForUser($user->id),
            'comments' => $this->comments->countByUser($user->id),
            'ratings' => $this->ratings->countByUser($user->id),
        ]);
    }
}
