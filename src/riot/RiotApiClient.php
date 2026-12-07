<?php
/**
 * Minimal Riot Games API client for League of Legends.
 *
 * Endpoints used:
 *   account-v1  GET /riot/account/v1/accounts/by-riot-id/{gameName}/{tagLine}  (regional)
 *   summoner-v4 GET /lol/summoner/v4/summoners/by-puuid/{puuid}                (platform)
 *   league-v4   GET /lol/league/v4/entries/by-puuid/{puuid}                    (platform)
 *   match-v5    GET /lol/match/v5/matches/by-puuid/{puuid}/ids                 (regional)
 *   match-v5    GET /lol/match/v5/matches/{matchId}                            (regional)
 */

class RiotApiException extends RuntimeException
{
    public int $status;

    public function __construct(string $message, int $status = 0)
    {
        parent::__construct($message, $status);
        $this->status = $status;
    }
}

class RiotApiClient
{
    /** Platform (server) => regional cluster used by match-v5. */
    public const PLATFORMS = [
        'na1'  => ['label' => 'North America',        'region' => 'americas'],
        'br1'  => ['label' => 'Brazil',               'region' => 'americas'],
        'la1'  => ['label' => 'Latin America North',  'region' => 'americas'],
        'la2'  => ['label' => 'Latin America South',  'region' => 'americas'],
        'euw1' => ['label' => 'Europe West',          'region' => 'europe'],
        'eun1' => ['label' => 'Europe Nordic & East', 'region' => 'europe'],
        'tr1'  => ['label' => 'Turkey',               'region' => 'europe'],
        'ru'   => ['label' => 'Russia',               'region' => 'europe'],
        'me1'  => ['label' => 'Middle East',          'region' => 'europe'],
        'kr'   => ['label' => 'Korea',                'region' => 'asia'],
        'jp1'  => ['label' => 'Japan',                'region' => 'asia'],
        'oc1'  => ['label' => 'Oceania',              'region' => 'sea'],
        'sg2'  => ['label' => 'Singapore',            'region' => 'sea'],
        'tw2'  => ['label' => 'Taiwan',               'region' => 'sea'],
        'vn2'  => ['label' => 'Vietnam',              'region' => 'sea'],
    ];

    private string $apiKey;
    private string $platform;
    private int $maxRetries;

    public function __construct(string $apiKey, string $platform = 'na1', int $maxRetries = 2)
    {
        if ($apiKey === '') {
            throw new RiotApiException('Riot API key is not configured. An admin can add it in Riot API Settings.', 0);
        }
        if (!isset(self::PLATFORMS[$platform])) {
            throw new InvalidArgumentException("Unknown platform: $platform");
        }
        $this->apiKey     = $apiKey;
        $this->platform   = $platform;
        $this->maxRetries = $maxRetries;
    }

    // ------------------------------------------------------------------
    // Public endpoints
    // ------------------------------------------------------------------

    /** Use an authenticated endpoint that does not need a player identifier. */
    public function checkConnection(): void
    {
        $this->request($this->platformHost(), '/lol/platform/v3/champion-rotations');
    }

    /** Riot ID (GameName#TAG) -> ['puuid', 'gameName', 'tagLine'] */
    public function getAccountByRiotId(string $gameName, string $tagLine): array
    {
        $path = sprintf(
            '/riot/account/v1/accounts/by-riot-id/%s/%s',
            rawurlencode($gameName),
            rawurlencode($tagLine)
        );
        return $this->request($this->accountHost(), $path);
    }

    public function getSummonerByPuuid(string $puuid): array
    {
        return $this->request(
            $this->platformHost(),
            '/lol/summoner/v4/summoners/by-puuid/' . rawurlencode($puuid)
        );
    }

    /** Ranked entries (solo/duo + flex). Empty array if unranked. */
    public function getRankedEntries(string $puuid): array
    {
        return $this->request(
            $this->platformHost(),
            '/lol/league/v4/entries/by-puuid/' . rawurlencode($puuid)
        );
    }

    /** Most-recent-first list of match ID strings. */
    public function getMatchIds(string $puuid, int $count = 20, ?int $queue = null, int $start = 0): array
    {
        $query = ['start' => $start, 'count' => max(1, min($count, 100))];
        if ($queue !== null) {
            $query['queue'] = $queue;
        }
        return $this->request(
            $this->regionalHost(),
            '/lol/match/v5/matches/by-puuid/' . rawurlencode($puuid) . '/ids',
            $query
        );
    }

    public function getMatch(string $matchId): array
    {
        return $this->request(
            $this->regionalHost(),
            '/lol/match/v5/matches/' . rawurlencode($matchId)
        );
    }

    /** Fetch match details in groups of four, yielding in match-list order. */
    public function getMatches(array $matchIds): iterable
    {
        foreach (array_chunk($matchIds, 4) as $batch) {
            $multi = curl_multi_init();
            $handles = [];
            try {
                foreach ($batch as $matchId) {
                    $url = $this->regionalHost() . '/lol/match/v5/matches/' . rawurlencode($matchId);
                    $handle = $this->createRequest($url);
                    if (curl_multi_add_handle($multi, $handle) !== CURLM_OK) {
                        throw new RiotApiException('Could not start Riot match lookup.');
                    }
                    $handles[] = $handle;
                }

                do {
                    if (curl_multi_exec($multi, $running) !== CURLM_OK) {
                        throw new RiotApiException('Could not complete Riot match lookup.');
                    }
                    if ($running && curl_multi_select($multi) === -1) {
                        usleep(1000);
                    }
                } while ($running);

                foreach ($handles as $handle) {
                    $error = curl_error($handle);
                    if ($error !== '') {
                        throw new RiotApiException("Could not reach Riot API: $error");
                    }

                    yield self::decodeResponse(
                        curl_multi_getcontent($handle),
                        (int) curl_getinfo($handle, CURLINFO_HTTP_CODE)
                    );
                }
            } finally {
                foreach ($handles as $handle) {
                    curl_multi_remove_handle($multi, $handle);
                }
                unset($multi);
            }
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    public static function queueName(int $queueId, string $fallback = 'Other'): string
    {
        static $queues = [
            400  => 'Normal Draft',
            420  => 'Ranked Solo',
            430  => 'Normal Blind',
            440  => 'Ranked Flex',
            450  => 'ARAM',
            480  => 'Swiftplay',
            490  => 'Quickplay',
            700  => 'Clash',
            720  => 'ARAM Clash',
            900  => 'URF',
            1700 => 'Arena',
            1900 => 'URF',
        ];
        return $queues[$queueId] ?? $fallback;
    }

    private function platformHost(): string
    {
        return "https://{$this->platform}.api.riotgames.com";
    }

    private function regionalHost(): string
    {
        return 'https://' . self::PLATFORMS[$this->platform]['region'] . '.api.riotgames.com';
    }

    /** account-v1 is served from americas / europe / asia only. */
    private function accountHost(): string
    {
        $region = self::PLATFORMS[$this->platform]['region'];
        return 'https://' . ($region === 'sea' ? 'asia' : $region) . '.api.riotgames.com';
    }

    private function request(string $host, string $path, array $query = []): array
    {
        $url = $host . $path . ($query ? '?' . http_build_query($query) : '');

        for ($attempt = 0; ; $attempt++) {
            $headers = [];
            $ch = $this->createRequest($url);
            curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $line) use (&$headers) {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            });

            $body   = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err    = curl_error($ch);
            unset($ch);

            if ($body === false) {
                throw new RiotApiException("Could not reach Riot API: $err", 0);
            }

            // Rate limited or Riot hiccup: wait and retry a couple of times.
            if (($status === 429 || $status >= 500) && $attempt < $this->maxRetries) {
                $wait = (int) ($headers['retry-after'] ?? 1);
                sleep(max(1, min($wait, 10)));
                continue;
            }

            return self::decodeResponse($body, $status);
        }
    }

    private function createRequest(string $url): CurlHandle
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                'X-Riot-Token: ' . $this->apiKey,
                'Accept: application/json',
            ],
        ]);
        return $handle;
    }

    private static function decodeResponse(?string $body, int $status): array
    {
        if ($status < 200 || $status >= 300) {
            throw new RiotApiException(self::friendlyError($status), $status);
        }

        $data = $body === null ? null : json_decode($body, true);
        if (!is_array($data)) {
            throw new RiotApiException('Riot API returned invalid JSON.', $status);
        }
        return $data;
    }

    private static function friendlyError(int $status): string
    {
        switch ($status) {
            case 400: return 'Bad request to the Riot API.';
            case 401:
            case 403: return 'Riot API key is missing, invalid or expired. Dev keys expire every 24 hours.';
            case 404: return 'Not found. Check the Riot ID, tagline and server.';
            case 429: return 'Riot API rate limit hit. Wait a minute and try again.';
            default:  return "Riot API error (HTTP $status).";
        }
    }
}
