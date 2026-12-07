<?php

const REPORT_STATUSES = ['Pending', 'Reviewed', 'Resolved', 'Rejected'];
const REPORT_PAGE_SIZE = 20;

function moderationReports(string $status, int $before): array
{
    $source = $status === 'Pending'
        ? 'PendingReports'
        : '(SELECT r.*, u.Username FROM Report r JOIN `User` u ON u.UserID = r.UserID) reports';
    $filters = [];
    $params = [];
    if ($status !== 'Pending' && $status !== 'All') {
        $filters[] = 'Status = ?';
        $params[] = $status;
    }
    if ($before) {
        $filters[] = 'ReportID < ?';
        $params[] = $before;
    }
    $where = $filters ? ' WHERE ' . implode(' AND ', $filters) : '';
    return allRows(
        'SELECT ReportID, Reason, CreationDate, Status, MediaID, Username FROM ' . $source . $where
            . ' ORDER BY ReportID DESC LIMIT ' . (REPORT_PAGE_SIZE + 1),
        $params
    );
}

function moderationReport(int $reportId): ?array
{
    return oneRow(
        'SELECT r.ReportID, r.Reason, r.CreationDate, r.Status, r.MediaID, reporter.Username AS Reporter,
                p.Description, p.FilePath, p.DeletedByAdminID, author.Username,
                m.GameMode, ps.Champion, ps.WinOrLoss, ps.Kills, ps.Deaths, ps.Assists
         FROM Report r
         JOIN `User` reporter ON reporter.UserID = r.UserID
         JOIN Media p ON p.MediaID = r.MediaID
         JOIN `User` author ON author.UserID = p.UserID
         LEFT JOIN `Match` m ON m.MatchID = p.SharedMatchID
         LEFT JOIN PlayerStat ps ON ps.MatchID = m.MatchID AND ps.UserID = p.UserID
         WHERE r.ReportID = ?',
        [$reportId]
    );
}

function moderationReportComments(int $mediaId): array
{
    return allRows(
        'SELECT c.CommentID, c.CommentText, c.HiddenByAdminID, u.Username
         FROM `Comment` c JOIN `User` u ON u.UserID = c.UserID
         WHERE c.MediaID = ? ORDER BY c.CommentID DESC LIMIT 30',
        [$mediaId]
    );
}

function moderationHistory(int $reportId = 0, int $limit = 50, int $mediaId = 0): array
{
    $reportFilter = $reportId ? ' WHERE ReportID = ?' : '';
    $auditFilter = $reportId ? ' WHERE ReportID = ?' : '';
    $params = $reportId ? [$reportId, $reportId] : [];
    if ($reportId && $mediaId) {
        $auditFilter .= ' OR (ReportID IS NULL AND MediaID = ?)';
        $params[] = $mediaId;
    }

    return allRows(
        'SELECT ReportID, ActionType, OldStatus, NewStatus, ChangedAt,
                NULL AS MediaID, NULL AS CommentID, NULL AS AdminEmail, NULL AS Reason,
                0 AS AuditEvent, HistoryID AS EventID FROM ReportHistory' . $reportFilter . '
         UNION ALL
         SELECT ReportID, ActionType, NULL, NULL, ChangedAt, MediaID, CommentID, AdminEmail, Reason,
                1, AuditID FROM ModerationAudit' . $auditFilter . '
         ORDER BY ChangedAt DESC, AuditEvent DESC, EventID DESC LIMIT ' . $limit,
        $params
    );
}
