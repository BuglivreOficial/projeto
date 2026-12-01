<?php
namespace App\Requests;

use App\Models\Comment;
use Core\Attributes\Length;
use Core\Attributes\Required;

final class CreateCommentRequest
{
    /** Comment text left on a manga. */
    #[Required]
    #[Length(1, Comment::MAX_LENGTH)]
    public string $body = '';
}
