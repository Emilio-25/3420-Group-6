<?php
/**
 * Links StatTrax users to Riot accounts and imports their matches into
 * the existing `Match` + `PlayerStat` tables, so PlayerMatchSummary and
 * GetPlayerStatistics work on real games with no changes.
 */

require_once __DIR__ . '/RiotApiClient.php';

class RiotSync
{
    private PDO $db;
    private RiotApiClient $api;

    public function __construct(PDO $db, RiotApiClient $api)
    {
        $this->db  = $db;
        $this->api = $api;
    }

    /**
     * Look up a Riot ID and save its PUUID on the user.
     * @return array the account (puuid, gameName, tagLine)
     */
    public function linkAccount(int $userId, string $gameName, string $tagLine, string $platform): array
    {
        $account = $this->api->getAccountByRiotId($gameName, $tagLine);

        // PUUID is UNIQUE on `User`: give a clear message instead of a SQL error.
        $stmt = $this->db->prepare('SELECT UserID FROM `User` WHERE PUUID = ? AND UserID <> ?');
        $stmt->execute([$account['puuid'], $userId]);
        if ($stmt->fetch()) {
            throw new RuntimeException('That Riot account is already linked to another StatTrax user.');
        }

        $stmt = $this->db->prepare(
            'UPDATE `User`
                SET PUUID = ?, RiotGameName = ?, RiotTagLine = ?, RiotPlatform = ?
              WHERE UserID = ?'
        );
        $stmt->execute([
            $account['puuid'],
            $account['gameName'] ?? $gameName,
            $account['tagLine'] ?? $tagLine,
            $platform,
            $userId,
        ]);

        return $account;
    }

    /** Remove one player's Riot data while preserving games shared by other players. */
    public static function unlinkAccount(PDO $db, int $userId): void
    {
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT UserID FROM `User` WHERE UserID = ? FOR UPDATE');
            $lock->execute([$userId]);
            if ($lock->fetchColumn() === false) {
                throw new RuntimeException('This StatTrax account is no longer available.');
            }

            $imported = $db->prepare(
                'SELECT m.MatchID FROM `Match` m
                 JOIN PlayerStat ps ON ps.MatchID = m.MatchID
                 WHERE ps.UserID = ? AND m.RiotMatchID IS NOT NULL
                 ORDER BY m.MatchID FOR UPDATE'
            );
            $imported->execute([$userId]);
            $matchIds = $imported->fetchAll(PDO::FETCH_COLUMN);

            $db->prepare(
                "UPDATE Media p JOIN `Match` m ON m.MatchID = p.SharedMatchID
                 SET p.SharedMatchID = NULL,
                     p.Description = CASE
                         WHEN COALESCE(p.Description, '') = '' AND p.FilePath = '' THEN 'Shared match removed.'
                         ELSE p.Description
                     END
                 WHERE p.UserID = ? AND m.RiotMatchID IS NOT NULL"
            )->execute([$userId]);

            $db->prepare(
                'DELETE ps FROM PlayerStat ps JOIN `Match` m ON m.MatchID = ps.MatchID
                 WHERE ps.UserID = ? AND m.RiotMatchID IS NOT NULL'
            )->execute([$userId]);

            foreach (array_chunk($matchIds, 500) as $batch) {
                $placeholders = implode(', ', array_fill(0, count($batch), '?'));
                $db->prepare(
                    "DELETE FROM `Match` WHERE MatchID IN ($placeholders)
                     AND NOT EXISTS (SELECT 1 FROM PlayerStat ps WHERE ps.MatchID = `Match`.MatchID)"
                )->execute($batch);
            }

            $db->prepare(
                'UPDATE `User`
                 SET PUUID = NULL, RiotGameName = NULL, RiotTagLine = NULL,
                     RiotPlatform = DEFAULT, RiotLastSyncedAt = NULL
                 WHERE UserID = ?'
            )->execute([$userId]);

            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    /**
     * Pull the user's most recent matches and store any we don't have yet.
     * @return array ['checked' => int, 'imported' => int, 'skipped' => int]
     */
    public function syncMatches(int $userId, int $count = 20): array
    {
        $stmt = $this->db->prepare('SELECT PUUID, RiotPlatform FROM `User` WHERE UserID = ?');
        $stmt->execute([$userId]);
        $link = $stmt->fetch(PDO::FETCH_ASSOC);
        $puuid = $link['PUUID'] ?? null;
        if (!$puuid) {
            throw new RuntimeException('Link your Riot account before syncing.');
        }

        $platform = $link['RiotPlatform'];
        $matchIds = $this->api->getMatchIds($puuid, $count);
        $result   = ['checked' => count($matchIds), 'imported' => 0, 'skipped' => 0];

        $have = $this->db->prepare(
            'SELECT 1
               FROM PlayerStat ps
               JOIN `Match` m ON m.MatchID = ps.MatchID
              WHERE ps.UserID = ? AND m.RiotMatchID = ?'
        );

        foreach ($matchIds as $riotMatchId) {
            // Already stored for this user: skip without spending an API call.
            $have->execute([$userId, $riotMatchId]);
            if ($have->fetchColumn()) {
                $result['skipped']++;
                continue;
            }

            $match = $this->api->getMatch($riotMatchId);
            if ($this->storeMatch($userId, $puuid, $platform, $match)) {
                $result['imported']++;
            } else {
                $result['skipped']++;
            }
        }

        $this->db->prepare(
            'UPDATE `User` SET RiotLastSyncedAt = NOW() WHERE UserID = ? AND PUUID = ? AND RiotPlatform = ?'
        )->execute([$userId, $puuid, $platform]);

        return $result;
    }

    /** Insert one match + this user's PlayerStat row in a transaction. */
    private function storeMatch(int $userId, string $puuid, string $platform, array $match): bool
    {
        $info = $match['info'] ?? null;
        $riotMatchId = $match['metadata']['matchId'] ?? null;
        if (!$info || !$riotMatchId) {
            return false;
        }

        $p = self::findParticipant($info['participants'] ?? [], $puuid);
        if ($p === null) {
            return false;
        }

        $outcome  = self::outcome($p);
        $queueId  = (int) ($info['queueId'] ?? 0);
        $gameMode = RiotApiClient::queueName($queueId, ucfirst(strtolower($info['gameMode'] ?? 'Other')));
        $playedAt = self::msToDatetime((int) ($info['gameStartTimestamp'] ?? $info['gameCreation'] ?? 0));
        $duration = (int) ($info['gameDuration'] ?? 0); // seconds

        $this->db->beginTransaction();
        try {
            // A sync that was waiting on Riot must not restore data after unlinking.
            $lock = $this->db->prepare('SELECT PUUID, RiotPlatform FROM `User` WHERE UserID = ? FOR UPDATE');
            $lock->execute([$userId]);
            $current = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$current || $current['PUUID'] !== $puuid || $current['RiotPlatform'] !== $platform) {
                throw new RuntimeException('Your Riot account changed during sync. Refresh the page and try again.');
            }

            // One Match row per Riot game, shared by every StatTrax user in it.
            // Result is stored from the first importer's point of view;
            // PlayerStat.WinOrLoss is always the per-player truth.
            $stmt = $this->db->prepare(
                'INSERT INTO `Match` (RiotMatchID, GameMode, QueueID, PlayedAt, Duration, Result)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE MatchID = LAST_INSERT_ID(MatchID)'
            );
            $stmt->execute([$riotMatchId, $gameMode, $queueId, $playedAt, $duration, $outcome]);
            $matchId = (int) $this->db->lastInsertId();

            $stmt = $this->db->prepare(
                'INSERT INTO PlayerStat
                    (Champion, DamageDealt, DamageTaken, WinOrLoss, Level, GoldEarned,
                     Kills, Deaths, Assists, UserID, MatchID)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    Champion = VALUES(Champion), DamageDealt = VALUES(DamageDealt),
                    DamageTaken = VALUES(DamageTaken), WinOrLoss = VALUES(WinOrLoss),
                    Level = VALUES(Level), GoldEarned = VALUES(GoldEarned),
                    Kills = VALUES(Kills), Deaths = VALUES(Deaths), Assists = VALUES(Assists)'
            );
            $stmt->execute([
                $p['championName'] ?? 'Unknown',
                (int) ($p['totalDamageDealtToChampions'] ?? 0),
                (int) ($p['totalDamageTaken'] ?? 0),
                $outcome,
                (int) ($p['champLevel'] ?? 1),
                (int) ($p['goldEarned'] ?? 0),
                (int) ($p['kills'] ?? 0),
                (int) ($p['deaths'] ?? 0),
                (int) ($p['assists'] ?? 0),
                $userId,
                $matchId,
            ]);

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ------------------------------------------------------------------
    // Shared helpers (also used by the live lookup page)
    // ------------------------------------------------------------------

    public static function findParticipant(array $participants, string $puuid): ?array
    {
        foreach ($participants as $p) {
            if (($p['puuid'] ?? '') === $puuid) {
                return $p;
            }
        }
        return null;
    }

    public static function outcome(array $participant): string
    {
        if (!empty($participant['gameEndedInEarlySurrender'])) {
            return 'Remake';
        }
        return !empty($participant['win']) ? 'Win' : 'Loss';
    }

    public static function msToDatetime(int $ms): string
    {
        return date('Y-m-d H:i:s', intdiv($ms, 1000));
    }
}
