<?php

/**
 * Uploaded file storage settings.
 */
return [
    'covers_directory' => $_ENV['UPLOAD_COVERS_DIRECTORY'] ?? dirname(__DIR__) . '/public/uploads/covers',
    'covers_url' => '/uploads/covers',
    'chapters_directory' => $_ENV['UPLOAD_CHAPTERS_DIRECTORY'] ?? dirname(__DIR__) . '/public/uploads/chapters',
    'chapters_url' => '/uploads/chapters',
];
