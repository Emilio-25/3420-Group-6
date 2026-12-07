-- Select the StatTrax database when invoking mysql or mariadb.
-- Safe to rerun on an existing database or a fresh install.
SET @community_ddl = IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Media' AND COLUMN_NAME = 'SharedMatchID'
    ),
    'DO 0',
    'ALTER TABLE `Media` ADD COLUMN SharedMatchID INT NULL'
);
PREPARE community_upgrade FROM @community_ddl;
EXECUTE community_upgrade;
DEALLOCATE PREPARE community_upgrade;

SET @community_ddl = IF(
    EXISTS (
        SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'Media' AND CONSTRAINT_NAME = 'fk_media_shared_match'
    ),
    'DO 0',
    'ALTER TABLE `Media` ADD CONSTRAINT fk_media_shared_match FOREIGN KEY (SharedMatchID)
     REFERENCES `Match` (MatchID) ON UPDATE CASCADE ON DELETE SET NULL'
);
PREPARE community_upgrade FROM @community_ddl;
EXECUTE community_upgrade;
DEALLOCATE PREPARE community_upgrade;
