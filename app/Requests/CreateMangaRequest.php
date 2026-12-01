<?php
namespace App\Requests;

use App\Models\Manga;
use Core\Attributes\In;
use Core\Attributes\IsArray;
use Core\Attributes\Length;
use Core\Attributes\Regex;
use Core\Attributes\Required;

final class CreateMangaRequest
{
    #[Required]
    #[Length(1, 180)]
    public string $name = '';

    #[Required]
    #[Length(1)]
    public string $synopsis = '';

    #[Required]
    #[In(Manga::STATUSES)]
    public string $status = '';

    #[Required]
    #[Regex('/^\d+$/')]
    public string $author_id = '';

    #[Required]
    #[IsArray]
    public array $categories = [];

    /** @var list<array{title?: string, type?: string}> Alternative titles (romaji, native, english, synonyms) */
    #[IsArray]
    public array $titles = [];
}
