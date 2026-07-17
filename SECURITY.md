# Bezpečnostní poznámky / Security notes

Tento veřejný repozitář byl před publikací očištěn. / This public repository was cleaned before publishing.

## Co v repu NENÍ (a nikdy nesmí být)

- External environment configuration containing `APP_LOGIN_PASSWORD_HASH` and `APP_WORKER_TOKEN_PEPPER`
- SQLite database in `APP_STATE_DIR` (including WAL/SHM files)
- Runtime cache, uploads, outputs, generated packages, and worker state in `APP_STATE_DIR`
- jakékoliv worker tokeny (`pzwrk_…`) nebo pepper (`pzpep_…`)

## Po nasazení

1. Copy `deploy/env.example` outside the source tree and replace every placeholder.
2. Set a writable persistent `APP_STATE_DIR` outside the source tree.
3. Serve only `www/` as the document root.
4. Run `install.php` only for initialization, then remove its public entry point.
5. Revoke obsolete worker tokens through `security.php`.

## Hlášení chyb

Pokud najdeš bezpečnostní problém, otevři issue bez technických detailů a domluvíme se na soukromém kanálu.
