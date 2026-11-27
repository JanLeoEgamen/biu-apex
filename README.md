# biu-mergepoint-sync

Laravel 12 app (Blade, Alpine, Tailwind, Breeze auth, Spatie roles and permissions, MySQL, Pest).

The team runs the MergePoint syncs (EPP, farm planning, daily farm, egg purchase, DTR STS) here instead of in Apps Script: each person gets only the syncs their role allows. Fill the `MERGEPOINT_*`, `EPP_*`, `FARM_PLANNING_*` and `*_GOOGLE_SHEET_ID` keys in `.env`; nothing is sent until **Test mode** is switched off in System Configuration. Syncs need a queue worker (`composer dev` starts one). Developer docs are in [`docs/`](docs/README.md); the working method for contributors and Claude Code is in [`CLAUDE.md`](CLAUDE.md).

## Setup

```bash
composer install
npm install
cp .env.example .env            # then set DB_* if yours differ
php artisan key:generate
php artisan storage:link        # serves the uploaded logo
# create two MySQL databases: biu-mergepoint-sync and biu-mergepoint-sync_test
php artisan migrate --seed      # optional first: SEED_OWNER_EMAIL / SEED_OWNER_PASSWORD in .env make the first Super Admin
```

## Run

```bash
composer dev                    # server, queue, logs, vite
# or: php artisan serve  +  npm run dev
```

## Test

```bash
php artisan test                # tests only
php scripts/harness.php         # docs drift check + tests
```
