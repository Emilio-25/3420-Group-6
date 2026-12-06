# StatTrax Phase 5 GUI

## Install the database
```bash
mysql -u root -p < database/00_full_install.sql
```

## Run locally
```bash
STATTRAX_DB_USER=root STATTRAX_DB_PASS='YOUR_PASSWORD' php -S localhost:8000 -t public
```

Open `http://localhost:8000`.

## Demo logins
- Player: `Joshua` / `player123`
- Admin: `admin@stattrax.local` / `admin123`

## Phase 5 features
- Two login roles with different permissions.
- CRUD through the browser.
- Phase 4 views, stored procedures, and triggers invoked from the GUI.
- Aggregate + grouped champion report.
- CSV export and Print / Save PDF.
- All StatTrax database tables used directly or indirectly.

See `PHASE5_REQUIREMENTS.md` for the rubric mapping and screenshot checklist.

## Riot API (League of Legends stats)
Players can link their Riot ID on **Stats** to import real matches into `Match` / `PlayerStat`,
and anyone logged in can search players on **Player Lookup**.

1. Get a key at https://developer.riotgames.com (development keys expire every 24 hours).
2. Existing database? Run `mariadb -u root -p stattrax < database/05_riot_upgrade.sql`.
   (Safe to rerun. A fresh `00_full_install.sql` already includes the Riot columns.)
3. Start the app with the key (never commit it):
   ```bash
   STATTRAX_DB_USER=root STATTRAX_DB_PASS='YOUR_PASSWORD' \
   STATTRAX_RIOT_API_KEY='RGAPI-...' php -S localhost:8000 -t public
   ```
   On the server, add `'riot_api_key' => 'RGAPI-...'` to `/etc/stattrax-db.php` instead.
4. PHP needs the `curl` extension (`php -m | grep curl`).

Files: `src/riot.php`, `src/riot/RiotApiClient.php`, `src/riot/RiotSync.php`,
`public/riot_actions.php`, `public/lookup.php`.

Demo users have fake PUUIDs, so they see the "Link" form; linking a real Riot ID replaces it.
