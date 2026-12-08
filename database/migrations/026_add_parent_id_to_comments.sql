-- Threaded replies: a comment may answer a top-level comment through parent_id.
-- Removing the parent comment drops its replies automatically.
ALTER TABLE comments
    ADD COLUMN parent_id BIGINT UNSIGNED NULL AFTER manga_id,
    ADD KEY comments_parent_id_index (parent_id),
    ADD CONSTRAINT comments_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES comments (id) ON DELETE CASCADE;
