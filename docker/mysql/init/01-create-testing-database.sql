-- Runs automatically the first time the MySQL container starts with an empty volume.
-- Automated tests use this database, never the development database `metalindex`.
CREATE DATABASE IF NOT EXISTS `metalindex_testing`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
