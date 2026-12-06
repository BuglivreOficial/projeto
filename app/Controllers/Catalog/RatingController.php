<?php
namespace App\Controllers\Catalog;

use App\Models\Manga;
use App\Repositories\MangaRepository;
use App\Repositories\RatingRepository;
use App\Requests\RateMangaRequest;
use Core\Attributes\Auth;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use Core\Database\Database;
use Core\Exceptions\NotFoundException;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;

/**
 * Ratings on a manga: one score per user, replaced on every cast.
 */
final class RatingController
{
    private MangaRepository $mangas;
    private RatingRepository $ratings;

    /**
     * The dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(?MangaRepository $mangas = null, ?RatingRepository $ratings = null)
    {
        $this->mangas = $mangas ?? new MangaRepository(Database::connection());
        $this->ratings = $ratings ?? new RatingRepository(Database::connection());
    }

    #[Router('/mangas/{slug}/rating', methods: ['POST'])]
    #[Auth]
    #[RateLimit(maxAttempts: 20, window: 60)]
    #[Validate(RateMangaRequest::class)]
    public function rate(AuthenticatedUser $user, RateMangaRequest $data, string $slug): Response
    {
        $manga = $this->manga($slug);

        $this->ratings->rate($user->id, $manga->id, (int) $data->score);
        $summary = $this->ratings->summary($manga->id);

        return Response::json([
            'score' => (int) $data->score,
            'average' => $summary['average'],
            'count' => $summary['count'],
        ], 200, 'Rating saved.');
    }

    /**
     * The score of the authenticated user on a manga and the aggregate of all ratings.
     */
    #[Router('/mangas/{slug}/rating', methods: ['GET'])]
    #[Auth]
    public function show(AuthenticatedUser $user, string $slug): Response
    {
        $manga = $this->manga($slug);
        $summary = $this->ratings->summary($manga->id);

        return Response::json([
            'score' => $this->ratings->scoreFor($user->id, $manga->id),
            'average' => $summary['average'],
            'count' => $summary['count'],
        ]);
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
