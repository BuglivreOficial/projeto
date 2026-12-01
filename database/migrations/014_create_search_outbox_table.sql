-- Outbox feeding the search index. Every manga write enqueues an operation that the
-- "search:sync" command drains into Meilisearch, so indexing never runs inside an admin request.
-- There is no foreign key: a "delete" operation must survive after the manga row is gone.
CREATE TABLE IF NOT EXISTS search_outbox (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    manga_id BIGINT UNSIGNED NOT NULL,
    operation VARCHAR(10) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY search_outbox_manga_id_index (manga_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
