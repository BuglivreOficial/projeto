<?php
namespace Tests\Controllers;

use App\Controllers\Catalog\CommentController;
use App\Models\Manga;
use App\Repositories\CommentRepository;
use App\Repositories\MangaRepository;
use App\Requests\CreateCommentRequest;
use Core\Exceptions\ForbiddenException;
use Core\Exceptions\NotFoundException;
use Core\Exceptions\ValidationException;
use Core\Http\Request;
use Core\Security\AuthenticatedUser;
use PDO;
use PHPUnit\Framework\TestCase;

final class CommentControllerTest extends TestCase
{
    private PDO $pdo;
    private MangaRepository $mangas;
    private CommentController $controller;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (self::schema() as $statement) {
            $this->pdo->exec($statement);
        }

        $this->mangas = new MangaRepository($this->pdo);
        $this->controller = new CommentController($this->mangas, new CommentRepository($this->pdo));
    }

    public function testStorePostsAComment(): void
    {
        $manga = $this->create('One Piece');
        $this->createUser(1, 'Ana');

        $response = $this->controller->store($this->user(1), $this->request('Great manga!'), $manga->slug);

        $this->assertSame(201, $response->status());
        $this->assertSame('Great manga!', $response->data()['body']);
        $this->assertSame('Ana', $response->data()['author']['name']);
    }

    public function testIndexListsTheComments(): void
    {
        $manga = $this->create('One Piece');
        $this->createUser(1, 'Ana');
        $this->controller->store($this->user(1), $this->request('First!'), $manga->slug);

        $response = $this->controller->index(new Request('GET', '/mangas/' . $manga->slug . '/comments', '127.0.0.1'), $manga->slug);

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $response->data()['items']);
        $this->assertSame(1, $response->data()['meta']['total']);
    }

    public function testDestroyRemovesTheAuthorsOwnComment(): void
    {
        $manga = $this->create('One Piece');
        $this->createUser(1, 'Ana');
        $comment = $this->controller->store($this->user(1), $this->request('Mine'), $manga->slug)->data();

        $response = $this->controller->destroy($this->user(1), (string) $comment['id']);

        $this->assertSame(200, $response->status());
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM comments')->fetchColumn());
    }

    public function testDestroyRejectsAnotherRegularUser(): void
    {
        $manga = $this->create('One Piece');
        $this->createUser(1, 'Ana');
        $this->createUser(2, 'Bob');
        $comment = $this->controller->store($this->user(1), $this->request('Mine'), $manga->slug)->data();

        $this->expectException(ForbiddenException::class);

        $this->controller->destroy($this->user(2), (string) $comment['id']);
    }

    public function testDestroyAllowsAModerator(): void
    {
        $manga = $this->create('One Piece');
        $this->createUser(1, 'Ana');
        $this->createUser(2, 'Mod');
        $comment = $this->controller->store($this->user(1), $this->request('Spam'), $manga->slug)->data();

        $response = $this->controller->destroy($this->user(2, 'moderador'), (string) $comment['id']);

        $this->assertSame(200, $response->status());
    }

    public function testIndexRejectsAnUnknownManga(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->index(new Request('GET', '/mangas/missing/comments', '127.0.0.1'), 'missing');
    }

    public function testReplyPostsAReplyToAnotherUsersComment(): void
    {
        $manga = $this->create('One Piece');
        $this->createUser(1, 'Ana');
        $this->createUser(2, 'Bob');
        $comment = $this->controller->store($this->user(1), $this->request('Great manga!'), $manga->slug)->data();

        $response = $this->controller->reply($this->user(2), $this->request('I agree!'), (string) $comment['id']);

        $this->assertSame(201, $response->status());
        $this->assertSame('I agree!', $response->data()['body']);
        $this->assertSame('Bob', $response->data()['author']['name']);
        $this->assertSame($comment['id'], $response->data()['parent_id']);
    }

    public function testIndexNestsTheRepliesUnderTheirParent(): void
    {
        $manga = $this->create('One Piece');
        $this->createUser(1, 'Ana');
        $this->createUser(2, 'Bob');
        $comment = $this->controller->store($this->user(1), $this->request('Great manga!'), $manga->slug)->data();
        $this->controller->reply($this->user(2), $this->request('I agree!'), (string) $comment['id']);

        $response = $this->controller->index(new Request('GET', '/mangas/' . $manga->slug . '/comments', '127.0.0.1'), $manga->slug);

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $response->data()['items']);
        $this->assertSame(1, $response->data()['meta']['total']);
        $this->assertCount(1, $response->data()['items'][0]['replies']);
        $this->assertSame('I agree!', $response->data()['items'][0]['replies'][0]['body']);
    }

    public function testReplyRejectsAReplyAsItsParent(): void
    {
        $manga = $this->create('One Piece');
        $this->createUser(1, 'Ana');
        $this->createUser(2, 'Bob');
        $comment = $this->controller->store($this->user(1), $this->request('Great manga!'), $manga->slug)->data();
        $reply = $this->controller->reply($this->user(2), $this->request('I agree!'), (string) $comment['id'])->data();

        $this->expectException(ValidationException::class);

        $this->controller->reply($this->user(1), $this->request('Nested'), (string) $reply['id']);
    }

    public function testReplyRejectsAnUnknownComment(): void
    {
        $this->createUser(1, 'Ana');

        $this->expectException(NotFoundException::class);

        $this->controller->reply($this->user(1), $this->request('Ghost'), '999');
    }

    private function user(int $id, string $role = 'user'): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'user' . $id . '@example.com', $role);
    }

    private function request(string $body): CreateCommentRequest
    {
        $request = new CreateCommentRequest();
        $request->body = $body;

        return $request;
    }

    private function create(string $name): Manga
    {
        return $this->mangas->create($name, '/uploads/covers/' . Manga::slugify($name) . '.png', 'Synopsis', Manga::STATUS_IN_PROGRESS, 1, []);
    }

    private function createUser(int $id, string $name): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO users (id, name, username, email) VALUES (:id, :name, :username, :email)'
        );
        $statement->execute([
            'id' => $id,
            'name' => $name,
            'username' => 'user' . $id,
            'email' => 'user' . $id . '@example.com',
        ]);
    }

    /**
     * @return list<string>
     */
    private static function schema(): array
    {
        return [
            'CREATE TABLE mangas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                cover TEXT NOT NULL,
                synopsis TEXT NOT NULL,
                status TEXT NOT NULL,
                author_id INTEGER NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1
            )',
            'CREATE TABLE manga_categories (
                manga_id INTEGER NOT NULL,
                category_id INTEGER NOT NULL,
                PRIMARY KEY (manga_id, category_id)
            )',
            'CREATE TABLE manga_titles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                type TEXT NOT NULL DEFAULT \'synonym\',
                UNIQUE (manga_id, title)
            )',
            'CREATE TABLE search_outbox (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                operation TEXT NOT NULL
            )',
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                username TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL UNIQUE
            )',
            'CREATE TABLE comments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                manga_id INTEGER NOT NULL,
                parent_id INTEGER NULL,
                body TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
        ];
    }
}
