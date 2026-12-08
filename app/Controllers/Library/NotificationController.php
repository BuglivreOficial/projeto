<?php
namespace App\Controllers\Library;

use App\Models\Notification;
use App\Repositories\NotificationRepository;
use Core\Attributes\Auth;
use Core\Attributes\Router;
use Core\Database\Database;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;
use Core\Support\Pagination;

/**
 * Personal notifications of the authenticated user, such as new chapters of the mangas they follow.
 */
final class NotificationController
{
    private NotificationRepository $notifications;

    /**
     * The dependency defaults to the real one; the optional argument keeps the controller testable.
     */
    public function __construct(?NotificationRepository $notifications = null)
    {
        $this->notifications = $notifications ?? new NotificationRepository(Database::connection());
    }

    #[Router('/notifications', methods: ['GET'])]
    #[Auth]
    public function index(Request $request, AuthenticatedUser $user): Response
    {
        $page = Pagination::page($request);
        $perPage = Pagination::perPage($request);
        $result = $this->notifications->paginate($user->id, $page, $perPage);

        return Response::json(array_merge(
            Pagination::wrap(
                array_map(static fn (Notification $notification): array => $notification->toArray(), $result['items']),
                $result['total'],
                $page,
                $perPage
            ),
            ['unread' => $this->notifications->countUnread($user->id)]
        ));
    }

    #[Router('/notifications/read', methods: ['POST'])]
    #[Auth]
    public function readAll(AuthenticatedUser $user): Response
    {
        $marked = $this->notifications->markAllRead($user->id);

        return Response::json(['marked' => $marked], 200, 'Notifications marked as read.');
    }

    #[Router('/notifications/{id}/read', methods: ['POST'])]
    #[Auth]
    public function read(AuthenticatedUser $user, string $id): Response
    {
        if (!ctype_digit($id) || !$this->notifications->markRead($user->id, (int) $id)) {
            throw new NotFoundException('Notification not found.');
        }

        return Response::json(null, 200, 'Notification marked as read.');
    }
}
