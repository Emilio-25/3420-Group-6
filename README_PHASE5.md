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
- Admin: `admin` / `admin123` (email `admin@stattrax.local` also works)

## Phase 5 features
- Two login roles with different permissions.
- CRUD through the browser.
- Phase 4 views, stored procedures, and triggers invoked from the GUI.
- Aggregate + grouped champion report.
- CSV export and Print / Save PDF.
- All StatTrax database tables used directly or indirectly.

See `PHASE5_REQUIREMENTS.md` for the rubric mapping and screenshot checklist.

## Riot API (League of Legends stats)
Players can link their Riot ID in **Account Settings** to import real matches into `Match` / `PlayerStat`. Unlinking deletes that player’s imported history and clears match cards from their Community posts. Captions, uploads, and matches another player still uses are preserved. Open Account Settings by clicking the username beside Logout. **Profile** contains the player’s stats and exports. Anyone logged in can search players on **Player Lookup**.

1. Get a key at https://developer.riotgames.com (development keys expire every 24 hours).
2. Existing database? Run `mariadb -u root -p stattrax < database/05_riot_upgrade.sql`.
   (Safe to rerun. A fresh `00_full_install.sql` already includes the Riot columns.)
3. Start the app with the key (never commit it):
   ```bash
   STATTRAX_DB_USER=root STATTRAX_DB_PASS='YOUR_PASSWORD' \
   STATTRAX_RIOT_API_KEY='RGAPI-...' php -S localhost:8000 -t public
   ```
   An administrator can also save or replace the key from **Riot API** in Admin Settings. Click the admin name beside Logout to open Settings. The saved key stays masked unless an admin chooses **Reveal**.
   The key is stored in `storage/private/riot-api.key` outside the public directory and takes
   precedence over the environment variable and the `riot_api_key` entry in `/etc/stattrax-db.php`.
   For deployment, give PHP write access to a private directory outside the web root and
   set `STATTRAX_RIOT_KEY_FILE` to the full path of the key file within it.
4. PHP needs the `curl` extension (`php -m | grep curl`).

Files: `src/riot.php`, `src/riot/RiotApiClient.php`, `src/riot/RiotSync.php`,
`public/riot_actions.php`, `public/lookup.php`.

Demo users have fake PUUIDs, so they see the "Link" form; linking a real Riot ID replaces it.

## Community feed

For an existing database, apply `database/06_community_feed.sql` using its configured database name. The migration is safe to rerun. A fresh install already includes the feed schema.

Players can edit captions on their own posts. Admins can hide, restore, or delete posts and comments in **Community** or in the reported post panel in **Reports**. **Report Activity** records the moderator and reason. For an existing database, apply `database/07_community_moderation.sql` after `database/06_community_feed.sql`. Fresh installs include both changes.

Players can attach JPEG, PNG, WebP, GIF, MP4, or WebM files from Community. To share an imported match, use **Share to Community** in Match History. The feed serves uploads to signed-in users and keeps files outside the public document root.

Uploads default to `storage/community`. In production, set `STATTRAX_UPLOAD_DIR` to a persistent directory outside the web root that the PHP service can write to. The upload directory should be backed up with the database. To allow the app's full 20 MB limit, configure PHP with `upload_max_filesize=20M` and `post_max_size=22M` or higher.
