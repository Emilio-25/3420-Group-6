<?php

function lookupRiotPlayer(string $riotId, string $platform): array
{
    $error = null;
    $account = null;
    $ranks = [];
    $games = [];

    if ($riotId !== '') {
        $parsed = parseRiotId($riotId);
        if ($parsed === null) {
            $error = RIOT_ID_FORMAT_MESSAGE;
        } else {
            $cacheKey = [$platform, strtolower($parsed[0]), strtolower($parsed[1])];
            $cached = $_SESSION['riot_lookup'] ?? null;
            if ($cached && $cached['key'] === $cacheKey && $cached['expires'] > time()) {
                $account = $cached['account'];
                $ranks = $cached['ranks'];
                $games = $cached['games'];
            } else {
                try {
                    $api = riotClient($platform);
                    $account = $api->getAccountByRiotId($parsed[0], $parsed[1]);
                    $ranks = $api->getRankedEntries($account['puuid']);

                    $matchIds = $api->getMatchIds($account['puuid'], RIOT_LOOKUP_COUNT);
                    foreach ($api->getMatches($matchIds) as $match) {
                        $p = RiotSync::findParticipant($match['info']['participants'] ?? [], $account['puuid']);
                        if ($p === null) {
                            continue;
                        }
                        $games[] = [
                            'result'   => RiotSync::outcome($p),
                            'champion' => $p['championName'] ?? 'Unknown',
                            'level'    => (int)($p['champLevel'] ?? 0),
                            'mode'     => RiotApiClient::queueName((int)($match['info']['queueId'] ?? 0)),
                            'k'        => (int)($p['kills'] ?? 0),
                            'd'        => (int)($p['deaths'] ?? 0),
                            'a'        => (int)($p['assists'] ?? 0),
                            'cs'       => (int)($p['totalMinionsKilled'] ?? 0) + (int)($p['neutralMinionsKilled'] ?? 0),
                            'damage'   => (int)($p['totalDamageDealtToChampions'] ?? 0),
                            'gold'     => (int)($p['goldEarned'] ?? 0),
                            'duration' => (int)($match['info']['gameDuration'] ?? 0),
                            'played'   => (int)(($match['info']['gameStartTimestamp'] ?? 0) / 1000),
                        ];
                    }
                    $_SESSION['riot_lookup'] = [
                        'key' => $cacheKey,
                        'expires' => time() + RIOT_LOOKUP_CACHE_TTL,
                        'account' => $account,
                        'ranks' => $ranks,
                        'games' => $games,
                    ];
                } catch (RiotApiException $e) {
                    $error = $e->getMessage();
                }
            }
        }
    }

    return ['error' => $error, 'account' => $account, 'ranks' => $ranks, 'games' => $games];
}
