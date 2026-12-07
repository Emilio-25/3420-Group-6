<?php

function recentRiotMatches(int $userId, int $limit): array
{
    return allRows(
        'SELECT m.MatchID, m.PlayedAt, m.GameMode, ps.Champion, ps.WinOrLoss, ps.Kills, ps.Deaths, ps.Assists
         FROM PlayerStat ps JOIN `Match` m ON m.MatchID = ps.MatchID
         WHERE ps.UserID = ? AND m.RiotMatchID IS NOT NULL
         ORDER BY m.PlayedAt DESC, m.MatchID DESC
         LIMIT ' . $limit,
        [$userId]
    );
}
