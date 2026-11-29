-- Chapters of a manga, published by uploading a .cbz archive.
-- The numbered images of the archive become the chapter pages; pages_count records how many were kept.
-- Removing a manga drops its chapters automatically.
CREATE TABLE IF NOT EXISTS chapters (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    manga_id BIGINT UNSIGNED NOT NULL,
    number VARCHAR(50) NOT NULL,
    title VARCHAR(180) NULL,
    pages_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY chapters_manga_id_number_unique (manga_id, number),
    CONSTRAINT chapters_manga_id_foreign FOREIGN KEY (manga_id) REFERENCES mangas (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
