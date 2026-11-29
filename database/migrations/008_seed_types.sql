-- Default manga types. INSERT IGNORE keeps the migration idempotent on re-application.
INSERT IGNORE INTO types (name, slug) VALUES
    ('Mangá', 'manga'),
    ('Manhua', 'manhua'),
    ('Manhwa', 'manhwa'),
    ('Webtoon', 'webtoon'),
    ('Comic', 'comic'),
    ('HQ', 'hq'),
    ('Pornhwa', 'pornhwa');
