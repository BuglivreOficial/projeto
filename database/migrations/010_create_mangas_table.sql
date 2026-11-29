-- Mangas managed through the administration endpoints.
-- Both name and slug are unique; every manga belongs to one author.
CREATE TABLE IF NOT EXISTS mangas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(180) NOT NULL,
    slug VARCHAR(180) NOT NULL,
    cover VARCHAR(255) NOT NULL,
    synopsis TEXT NOT NULL,
    status VARCHAR(20) NOT NULL,
    author_id BIGINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY mangas_slug_unique (slug),
    UNIQUE KEY mangas_name_unique (name),
    KEY mangas_author_id_index (author_id),
    CONSTRAINT mangas_author_id_foreign FOREIGN KEY (author_id) REFERENCES authors (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
