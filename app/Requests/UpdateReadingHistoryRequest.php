<?php
namespace App\Requests;

use Core\Attributes\Regex;
use Core\Attributes\Required;

final class UpdateReadingHistoryRequest
{
    /** Number of the chapter the reader is at, used to build the "continue reading" entry. */
    #[Required]
    #[Regex('/^\d+(\.\d+)?$/', message: 'The chapter_number field must be a chapter number, e.g. 12 or 12.5.')]
    public string $chapter_number = '';
}
