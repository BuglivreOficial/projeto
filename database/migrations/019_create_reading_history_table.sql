-- Reading progress behind "continue reading": one row per user and manga, refreshed on every read.
-- Removing a manga drops its rows; deleting a chapter keeps the row and clears the chapter reference.
CREATE TABLE IF NOT EXISTS reading_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    manga_id BIGINT UNSIGNED NOT NULL,
    chapter_id BIGINT UNSIGNED NULL,
    chapter_number VARCHAR(50) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY reading_history_user_id_manga_id_unique (user_id, manga_id),
    KEY reading_history_user_id_updated_at_index (user_id, updated_at),
    CONSTRAINT reading_history_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT reading_history_manga_id_foreign FOREIGN KEY (manga_id) REFERENCES mangas (id) ON DELETE CASCADE,
    CONSTRAINT reading_history_chapter_id_foreign FOREIGN KEY (chapter_id) REFERENCES chapters (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
