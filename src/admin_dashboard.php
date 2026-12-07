<?php

function adminDashboardOverview(string $weekStart): ?array
{
    return oneRow(
        "SELECT (SELECT COUNT(*) FROM PendingReports) AS Pending,
                (SELECT COUNT(*) FROM Report WHERE Status = 'Reviewed') AS Reviewed,
                (SELECT COUNT(*) FROM Report WHERE Status = 'Resolved') AS Resolved,
                (SELECT COUNT(*) FROM Media WHERE DeletedByAdminID IS NOT NULL) AS HiddenPosts,
                (SELECT COUNT(*) FROM `Comment` WHERE HiddenByAdminID IS NOT NULL) AS HiddenComments,
                (SELECT COUNT(*) FROM Media WHERE CreationDate >= ?) AS Posts,
                (SELECT COUNT(*) FROM `Comment` WHERE CreationDate >= ?) AS Comments,
                (SELECT COUNT(*) FROM `User` WHERE CHAR_LENGTH(PUUID) = 78) AS LinkedPlayers",
        [$weekStart, $weekStart]
    );
}

function adminDashboardRecentPosts(): array
{
    return allRows(
        'SELECT p.MediaID, p.FilePath, p.Description, p.SharedMatchID, p.DeletedByAdminID, u.Username,
                (SELECT COUNT(*) FROM `Comment` c WHERE c.MediaID = p.MediaID) AS CommentCount
         FROM Media p JOIN `User` u ON u.UserID = p.UserID
         ORDER BY p.MediaID DESC LIMIT 5'
    );
}
