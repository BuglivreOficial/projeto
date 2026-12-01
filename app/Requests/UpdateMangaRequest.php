<?php
namespace App\Requests;

use App\Models\Manga;
use Core\Attributes\In;
use Core\Attributes\IsArray;
use Core\Attributes\Length;
use Core\Attributes\Regex;

/**
 * Partial update: every field defaults to null and is left untouched when omitted from the body.
 * The slug is never accepted from the client; it is derived from the name.
 */
final class UpdateMangaRequest
{
    #[Length(1, 180)]
    public ?string $name = null;

    #[Length(1)]
    public ?string $synopsis = null;

    #[In(Manga::STATUSES)]
    public ?string $status = null;

    #[Regex('/^\d+$/')]
    public ?string $author_id = null;

    #[IsArray]
    public ?array $categories = null;

    /** @var list<array{title?: string, type?: string}>|null Alternative titles, or null to leave them unchanged */
    #[IsArray]
    public ?array $titles = null;
}
