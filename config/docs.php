<?php

/**
 * API documentation (OpenAPI / Swagger UI) settings, exposed at /docs.
 */
return [
    'title' => $_ENV['DOCS_TITLE'] ?? 'Projeto API',
    'version' => $_ENV['DOCS_VERSION'] ?? '1.0.0',
    'description' => $_ENV['DOCS_DESCRIPTION'] ?? '',
];
