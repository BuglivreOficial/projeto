<?php
namespace App\Models;

final class Comment
{
    /** Maximum length of the comment body, shared by the validation rule and the schema. */
    public const MAX_LENGTH = 2000;

    /**
     * @param int $id Primary key
     * @param int $mangaId Manga the comment belongs to
     * @param int $userId Author of the comment
     * @param string $body Comment text
     * @param string|null $createdAt Creation timestamp
     * @param string|null $authorName Display name of the author, resolved when listed
     * @param string|null $authorUsername Handle of the author, resolved when listed
     */
    public function __construct(
        public readonly int $id,
        public readonly int $mangaId,
        public readonly int $userId,
        public readonly string $body,
        public readonly ?string $createdAt = null,
        public readonly ?string $authorName = null,
        public readonly ?string $authorUsername = null
    ) {}

    /**
     * Build a comment from a row joined with its author.
     * @param array $row Row of the comments table, optionally carrying the author columns
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['manga_id'],
            (int) $row['user_id'],
            (string) $row['body'],
            isset($row['created_at']) ? (string) $row['created_at'] : null,
            isset($row['author_name']) ? (string) $row['author_name'] : null,
            isset($row['author_username']) ? (string) $row['author_username'] : null
        );
    }

    /**
     * Public representation of the comment, with its author.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'manga_id' => $this->mangaId,
            'user_id' => $this->userId,
            'body' => $this->body,
            'created_at' => $this->createdAt,
            'author' => [
                'name' => $this->authorName,
                'username' => $this->authorUsername,
            ],
        ];
    }
}
