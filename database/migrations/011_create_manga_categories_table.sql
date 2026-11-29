-- Many-to-many association between mangas and categories.
-- Removing a manga or a category drops the association automatically.
CREATE TABLE IF NOT EXISTS manga_categories (
    manga_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (manga_id, category_id),
    KEY manga_categories_category_id_index (category_id),
    CONSTRAINT manga_categories_manga_id_foreign FOREIGN KEY (manga_id) REFERENCES mangas (id) ON DELETE CASCADE,
    CONSTRAINT manga_categories_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
