<?php
namespace App\Models;

final class Chapter
{
    /**
     * @param int $id Primary key
     * @param int $mangaId Manga the chapter belongs to
     * @param string $number Chapter number, unique within the manga
     * @param string|null $title Optional chapter title
     * @param int $pagesCount Number of numbered images extracted from the uploaded .cbz
     */
    public function __construct(
        public readonly int $id,
        public readonly int $mangaId,
        public readonly string $number,
        public readonly ?string $title,
        public readonly int $pagesCount = 0
    ) {}

    /**
     * Build a chapter from a row of the chapters table.
     * @param array $row Row of the chapters table
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['manga_id'],
            (string) $row['number'],
            $row['title'] === null ? null : (string) $row['title'],
            (int) $row['pages_count']
        );
    }

    /**
     * Public representation of the chapter.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'manga_id' => $this->mangaId,
            'number' => $this->number,
            'title' => $this->title,
            'pages_count' => $this->pagesCount,
        ];
    }
}
