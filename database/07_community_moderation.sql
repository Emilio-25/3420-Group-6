-- Select the StatTrax database before running this migration. Safe to rerun.
SET @moderation_ddl = IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'Comment' AND COLUMN_NAME = 'HiddenByAdminID'
    ),
    'DO 0',
    'ALTER TABLE `Comment` ADD COLUMN HiddenByAdminID INT NULL'
);
PREPARE moderation_upgrade FROM @moderation_ddl;
EXECUTE moderation_upgrade;
DEALLOCATE PREPARE moderation_upgrade;

SET @moderation_ddl = IF(
    EXISTS (
        SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'Comment' AND CONSTRAINT_NAME = 'fk_comment_hidden_admin'
    ),
    'DO 0',
    'ALTER TABLE `Comment` ADD CONSTRAINT fk_comment_hidden_admin FOREIGN KEY (HiddenByAdminID)
     REFERENCES `Admin` (AdminID) ON UPDATE CASCADE ON DELETE SET NULL'
);
PREPARE moderation_upgrade FROM @moderation_ddl;
EXECUTE moderation_upgrade;
DEALLOCATE PREPARE moderation_upgrade;

-- Target IDs are retained when posts, comments, or reports are deleted.
CREATE TABLE IF NOT EXISTS ModerationAudit (
    AuditID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    MediaID INT NOT NULL,
    CommentID INT NULL,
    ReportID INT NULL,
    AdminEmail VARCHAR(120) NOT NULL,
    ActionType VARCHAR(12) NOT NULL,
    Reason VARCHAR(500) NOT NULL,
    ChangedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX ix_moderation_report (ReportID, ChangedAt),
    INDEX ix_moderation_media (MediaID, ChangedAt)
) ENGINE=InnoDB;

CREATE OR REPLACE VIEW MediaEngagement AS
SELECT
    m.MediaID,
    m.Description,
    m.FilePath,
    m.CreationDate,
    m.UserID,
    u.Username,
    COUNT(DISTINCT l.LikeID) AS LikeCount,
    COUNT(DISTINCT c.CommentID) AS CommentCount
FROM `Media` AS m
JOIN `User` AS u
    ON m.UserID = u.UserID
LEFT JOIN `Like` AS l
    ON m.MediaID = l.MediaID
LEFT JOIN `Comment` AS c
    ON m.MediaID = c.MediaID AND c.HiddenByAdminID IS NULL
GROUP BY
    m.MediaID,
    m.Description,
    m.FilePath,
    m.CreationDate,
    m.UserID,
    u.Username;

DROP PROCEDURE IF EXISTS DeleteComment;
DELIMITER $$
CREATE PROCEDURE DeleteComment(
    IN p_CommentID INT
)
BEGIN
    -- The single DELETE is atomic. Callers can include it in a larger transaction.
    DELETE FROM `Comment` WHERE CommentID = p_CommentID;
    SELECT ROW_COUNT() AS RowsDeleted;
END$$
DELIMITER ;
