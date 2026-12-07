<?php

function riotManagedKeyPath(): string
{
    return getenv('STATTRAX_RIOT_KEY_FILE') ?: dirname(__DIR__, 2) . '/storage/private/riot-api.key';
}

function riotApiKey(): string
{
    $managedPath = riotManagedKeyPath();
    if (is_file($managedPath) && is_readable($managedPath)) {
        $key = @file_get_contents($managedPath);
        if ($key !== false && trim($key) !== '') {
            return trim($key);
        }
    }

    $key = getenv('STATTRAX_RIOT_API_KEY');
    if ($key !== false && $key !== '') {
        return $key;
    }

    $configFile = getenv('STATTRAX_DB_CONFIG') ?: '/etc/stattrax-db.php';
    if (is_readable($configFile)) {
        $loaded = require $configFile;
        if (is_array($loaded) && !empty($loaded['riot_api_key'])) {
            return (string) $loaded['riot_api_key'];
        }
    }
    return '';
}

function saveRiotApiKey(string $key): void
{
    $key = trim($key);
    if (!preg_match('/\ARGAPI-[A-Za-z0-9-]{1,114}\z/', $key)) {
        throw new DomainException('Enter a Riot API key beginning with RGAPI-.');
    }

    $path = riotManagedKeyPath();
    $directory = dirname($path);
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the Riot key directory.');
    }

    $directory = realpath($directory);
    $public = realpath(dirname(__DIR__, 2) . '/public');
    if ($directory === false || $directory === $public || ($public !== false && str_starts_with($directory, $public . DIRECTORY_SEPARATOR))) {
        throw new RuntimeException('The Riot key directory must be outside the public directory.');
    }

    $temporary = @tempnam($directory, '.riot-key-');
    if ($temporary === false) {
        throw new RuntimeException('Could not prepare the replacement Riot key file.');
    }

    try {
        // Rename on the same filesystem so concurrent lookups only see a complete key.
        if (dirname($temporary) !== $directory || !@chmod($temporary, 0600)
            || @file_put_contents($temporary, $key . PHP_EOL) !== strlen($key . PHP_EOL)
            || !@rename($temporary, $directory . DIRECTORY_SEPARATOR . basename($path))) {
            throw new RuntimeException('Could not save the replacement Riot key.');
        }
    } finally {
        if (is_file($temporary)) {
            @unlink($temporary);
        }
    }
}
