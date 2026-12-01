<?php
namespace App\Requests;

use Core\Attributes\In;
use Core\Attributes\Required;

final class RateMangaRequest
{
    /** Rating from 1 to 5 stars; rating again replaces the previous score. */
    #[Required]
    #[In([1, 2, 3, 4, 5], message: 'The score field must be between 1 and 5.')]
    public ?int $score = null;
}
