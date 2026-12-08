<?php
namespace App\Models;

final class Notification
{
    /** A new chapter was published on a manga the user follows. */
    public const TYPE_CHAPTER_PUBLISHED = 'chapter_published';

    /**
     * @param int $id Primary key
     * @param int $userId Recipient
     * @param int $mangaId Manga the notification refers to
     * @param int|null $chapterId Chapter that triggered the notification, or null when unknown
     * @param string $type Notification kind, one of the TYPE_* constants
     * @param string|null $readAt Timestamp the user read it, or null while unread
     * @param string|null $createdAt Creation timestamp
     * @param string|null $mangaName Display name of the manga, resolved when listed
     * @param string|null $mangaSlug Slug of the manga, resolved when listed
     * @param string|null $mangaCover Public cover path of the manga, resolved when listed
     * @param string|null $chapterNumber Chapter number, resolved when listed
     */
    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly int $mangaId,
        public readonly ?int $chapterId,
        public readonly string $type,
        public readonly ?string $readAt = null,
        public readonly ?string $createdAt = null,
        public readonly ?string $mangaName = null,
        public readonly ?string $mangaSlug = null,
        public readonly ?string $mangaCover = null,
        public readonly ?string $chapterNumber = null
    ) {}

    /**
     * Build a notification from a row joined with its manga and chapter.
     * @param array $row Row of the notifications table, optionally carrying the manga/chapter columns
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['user_id'],
            (int) $row['manga_id'],
            $row['chapter_id'] === null ? null : (int) $row['chapter_id'],
            (string) $row['type'],
            isset($row['read_at']) ? (string) $row['read_at'] : null,
            isset($row['created_at']) ? (string) $row['created_at'] : null,
            isset($row['manga_name']) ? (string) $row['manga_name'] : null,
            isset($row['manga_slug']) ? (string) $row['manga_slug'] : null,
            isset($row['manga_cover']) ? (string) $row['manga_cover'] : null,
            isset($row['chapter_number']) ? (string) $row['chapter_number'] : null
        );
    }

    /**
     * Whether the user already read the notification.
     */
    public function isRead(): bool
    {
        return $this->readAt !== null;
    }

    /**
     * Public representation of the notification, with its manga preview.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'manga_id' => $this->mangaId,
            'chapter_id' => $this->chapterId,
            'chapter_number' => $this->chapterNumber,
            'read' => $this->isRead(),
            'read_at' => $this->readAt,
            'created_at' => $this->createdAt,
            'manga' => [
                'name' => $this->mangaName,
                'slug' => $this->mangaSlug,
                'cover' => $this->mangaCover,
            ],
        ];
    }
}
