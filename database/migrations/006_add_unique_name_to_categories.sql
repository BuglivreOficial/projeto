-- A category name must be unique too: the column collation is case-insensitive, so
-- "Ação" and "AÇÃO" are treated as the same name and cannot coexist.
ALTER TABLE categories ADD UNIQUE KEY categories_name_unique (name);
