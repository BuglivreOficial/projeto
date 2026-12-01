<?php
namespace Core\Search;

/**
 * Builds the search backend described by config/search.php. When the driver is not "meilisearch"
 * (the default) it returns null, which makes the catalog use the MySQL fallback: the API then works
 * even without the search service installed.
 */
final class SearchEngineFactory
{
    /**
     * @return SearchEngine|null Configured engine, or null to fall back to MySQL
     */
    public static function fromConfig(): ?SearchEngine
    {
        $config = require dirname(__DIR__, 2) . '/config/search.php';

        if ((string) ($config['driver'] ?? 'mysql') !== 'meilisearch') {
            return null;
        }

        return new MeilisearchEngine(
            (string) $config['host'],
            (string) $config['index'],
            (string) $config['key'],
            (int) $config['timeout'],
            (array) ($config['synonyms'] ?? [])
        );
    }
}
