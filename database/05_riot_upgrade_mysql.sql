-- Select the StatTrax database when invoking mysql.

SET @riot_ddl = IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'User' AND COLUMN_NAME = 'RiotPlatform'
    ),
    'DO 0',
    'ALTER TABLE `User` ADD COLUMN RiotPlatform VARCHAR(10) NOT NULL DEFAULT ''na1'' AFTER RiotTagLine'
);
PREPARE riot_upgrade FROM @riot_ddl;
EXECUTE riot_upgrade;
DEALLOCATE PREPARE riot_upgrade;

SET @riot_ddl = IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'User' AND COLUMN_NAME = 'RiotLastSyncedAt'
    ),
    'DO 0',
    'ALTER TABLE `User` ADD COLUMN RiotLastSyncedAt DATETIME NULL AFTER RiotPlatform'
);
PREPARE riot_upgrade FROM @riot_ddl;
EXECUTE riot_upgrade;
DEALLOCATE PREPARE riot_upgrade;

SET @riot_ddl = IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Match' AND COLUMN_NAME = 'RiotMatchID'
    ),
    'DO 0',
    'ALTER TABLE `Match` ADD COLUMN RiotMatchID VARCHAR(30) NULL AFTER MatchID'
);
PREPARE riot_upgrade FROM @riot_ddl;
EXECUTE riot_upgrade;
DEALLOCATE PREPARE riot_upgrade;

SET @riot_ddl = IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Match' AND COLUMN_NAME = 'QueueID'
    ),
    'DO 0',
    'ALTER TABLE `Match` ADD COLUMN QueueID INT NULL AFTER GameMode'
);
PREPARE riot_upgrade FROM @riot_ddl;
EXECUTE riot_upgrade;
DEALLOCATE PREPARE riot_upgrade;

SET @riot_ddl = IF(
    EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Match' AND INDEX_NAME = 'uq_match_riot'
    ),
    'DO 0',
    'CREATE UNIQUE INDEX uq_match_riot ON `Match` (RiotMatchID)'
);
PREPARE riot_upgrade FROM @riot_ddl;
EXECUTE riot_upgrade;
DEALLOCATE PREPARE riot_upgrade;
