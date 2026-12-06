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

    public function unlinkAccount(int $userId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE `User`
                SET PUUID = NULL, RiotGameName = NULL, RiotTagLine = NULL, RiotLastSyncedAt = NULL
              WHERE UserID = ?'
        );
        $stmt->execute([$userId]);
    }

    /**
     * Pull the user's most recent matches and store any we don't have yet.
     * @return array ['checked' => int, 'imported' => int, 'skipped' => int]
     */
    public function syncMatches(int $userId, int $count = 20): array
    {
        $stmt = $this->db->prepare('SELECT PUUID FROM `User` WHERE UserID = ?');
        $stmt->execute([$userId]);
        $puuid = $stmt->fetchColumn();
        if (!$puuid) {
            throw new RuntimeException('Link your Riot account before syncing.');
        }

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
            if ($this->storeMatch($userId, $puuid, $match)) {
                $result['imported']++;
            } else {
                $result['skipped']++;
            }
        }

        $this->db->prepare('UPDATE `User` SET RiotLastSyncedAt = NOW() WHERE UserID = ?')
                 ->execute([$userId]);

        return $result;
    }

    /** Insert one match + this user's PlayerStat row in a transaction. */
    private function storeMatch(int $userId, string $puuid, array $match): bool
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
            $this->db->rollBack();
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
