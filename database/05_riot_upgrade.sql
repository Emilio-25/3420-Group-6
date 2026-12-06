-- =====================================================================
-- StatTrax: Riot API upgrade for an EXISTING MariaDB database.
--
-- Safe to run more than once: MariaDB's IF NOT EXISTS skips anything that
-- is already there (including after a fresh 00_full_install.sql).
--
--   mariadb -u root -p stattrax < database/05_riot_upgrade.sql
-- =====================================================================
USE stattrax;

ALTER TABLE `User`
    ADD COLUMN IF NOT EXISTS RiotPlatform VARCHAR(10) NOT NULL DEFAULT 'na1' AFTER RiotTagLine,
    ADD COLUMN IF NOT EXISTS RiotLastSyncedAt DATETIME NULL AFTER RiotPlatform;

ALTER TABLE `Match`
    ADD COLUMN IF NOT EXISTS RiotMatchID VARCHAR(30) NULL AFTER MatchID,
    ADD COLUMN IF NOT EXISTS QueueID INT NULL AFTER GameMode;

-- Riot match IDs look like 'NA1_5123456789'; UNIQUE so users who played
-- the same game share one Match row.
CREATE UNIQUE INDEX IF NOT EXISTS uq_match_riot ON `Match` (RiotMatchID);
