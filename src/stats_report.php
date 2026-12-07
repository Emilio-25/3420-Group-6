<?php

/**
 * Calendar dates cover whole days. Older report links can still supply an
 * exact timestamp for either boundary.
 */
function statsReportRange(array $input): array
{
    $start = statsReportBoundary($input['start_date'] ?? '2026-10-01', false);
    $end = statsReportBoundary($input['end_date'] ?? date('Y-m-d'), true);
    if ($start > $end) {
        throw new DomainException('Start date must be on or before the end date.');
    }
    return ['start_date' => $start, 'end_date' => $end];
}

function statsReportBoundary(mixed $value, bool $end): string
{
    if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})(?: ([01]\d|2[0-3]):([0-5]\d):([0-5]\d))?\z/', $value, $parts)
        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        throw new DomainException('Choose a valid start and end date.');
    }
    if (strlen($value) === 10) {
        return $value . ($end ? ' 23:59:59' : ' 00:00:00');
    }
    return $value;
}

function statsPerformanceSummary(int $userId, array $range): array
{
    return allRows(
        'SELECT ps.UserID,
                COUNT(*) AS MatchesPlayed,
                ROUND(AVG(ps.Kills), 2) AS AverageKills,
                ROUND(AVG(ps.Deaths), 2) AS AverageDeaths,
                ROUND(AVG(ps.Assists), 2) AS AverageAssists,
                MAX(ps.Kills) AS HighestKills,
                ROUND(AVG(ps.DamageDealt), 2) AS AverageDamage,
                ROUND(AVG(ps.GoldEarned), 2) AS AverageGold
         FROM PlayerStat ps
         JOIN `Match` m ON m.MatchID = ps.MatchID
         WHERE ps.UserID = ? AND m.RiotMatchID IS NOT NULL AND m.PlayedAt BETWEEN ? AND ?
         GROUP BY ps.UserID',
        [$userId, $range['start_date'], $range['end_date']]
    );
}

function statsChampionPerformance(int $userId, array $range): array
{
    return allRows(
        'SELECT ps.Champion,
                COUNT(*) AS Matches,
                ROUND(AVG(ps.Kills),2) AS AverageKills,
                ROUND(AVG(ps.Deaths),2) AS AverageDeaths,
                ROUND(AVG(ps.Assists),2) AS AverageAssists,
                SUM(CASE WHEN ps.WinOrLoss = \'Win\' THEN 1 ELSE 0 END) AS Wins,
                ROUND(100 * SUM(CASE WHEN ps.WinOrLoss = \'Win\' THEN 1 ELSE 0 END) / COUNT(*),2) AS WinRate
         FROM PlayerStat ps
         JOIN `Match` m ON m.MatchID = ps.MatchID
         WHERE ps.UserID = ? AND m.RiotMatchID IS NOT NULL AND m.PlayedAt BETWEEN ? AND ?
         GROUP BY ps.Champion
         ORDER BY Matches DESC, AverageKills DESC',
        [$userId, $range['start_date'], $range['end_date']]
    );
}
