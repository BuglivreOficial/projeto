<?php

/**
 * Search settings for the public catalog.
 *
 * The search uses Meilisearch when the driver is "meilisearch" and the server answers a health
 * check; otherwise the catalog falls back to the MySQL LIKE query, so the API never depends on
 * the search service being up. Every value can be overridden through the SEARCH_* / MEILISEARCH_*
 * environment variables.
 */
return [
    'driver' => $_ENV['SEARCH_DRIVER'] ?? 'mysql',
    'host' => rtrim($_ENV['MEILISEARCH_HOST'] ?? 'http://127.0.0.1:7700', '/'),
    'key' => $_ENV['MEILISEARCH_KEY'] ?? '',
    'index' => $_ENV['SEARCH_INDEX'] ?? 'mangas',
    'timeout' => (int) ($_ENV['SEARCH_TIMEOUT'] ?? 3),
    // Global synonym groups as a JSON object, e.g. {"aot": ["attack on titan", "shingeki no kyojin"]}:
    // a hit on any term of a group also matches the other terms. Set through SEARCH_SYNONYMS.
    'synonyms' => json_decode($_ENV['SEARCH_SYNONYMS'] ?? '[]', true) ?: [],
];
