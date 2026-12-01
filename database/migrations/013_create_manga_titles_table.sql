-- Alternative titles of a manga: romaji, native, english, synonyms and abbreviations.
-- The display name lives in mangas.name; these extra titles broaden the search so the
-- same work is found from "Shingeki no Kyojin", "Attack on Titan", "進撃の巨人" or "AoT".
-- Removing a manga drops its titles automatically.
CREATE TABLE IF NOT EXISTS manga_titles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    manga_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    type VARCHAR(20) NOT NULL DEFAULT 'synonym',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY manga_titles_manga_id_title_unique (manga_id, title),
    KEY manga_titles_title_index (title),
    CONSTRAINT manga_titles_manga_id_foreign FOREIGN KEY (manga_id) REFERENCES mangas (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
