# ComfyWorkerOnline LTX — PZ COMFY VIDEO REMOTE

![ComfyW — web panel](www/assets/screenshot.png)

Self-hosted PHP web panel + local Python worker bridge for ComfyUI / LTX image-to-video workflows.

PHP web application and Python worker bridge for ComfyUI. The web service holds jobs, the worker renders LTX 2.3 image-to-video workflows, and uploads completed videos.

```
┌──────────────┐   HTTPS (API + worker token)   ┌─────────────────────┐
│  Web hosting │ ◄────────────────────────────► │  PC s GPU           │
│  PHP + SQLite│                                │  render_worker      │
│  fronta jobů │                                │  + ComfyUI (LTX 2.3)│
└──────────────┘                                └─────────────────────┘
```

## Co umí

- Zadávání image-to-video jobů z prohlížeče (1 obrázek = i2v, 2 obrázky = první + poslední frame / FLF2V)
- Fronta s živým stavem renderu, editace pending jobů, rerun, batch upload až 40 obrázků
- Automatický překlad promptu CZ → EN na pozadí (Google GTX s fallbacky)
- Presety kamery, stylu a rozlišení; pokročilé parametry (steps, CFG, motion strength, seed režimy, Prompt Enhance)
- Více workerů současně (každý PC má vlastní token), výběr cílového PC při odeslání
- Admin panel: správa uživatelů (role admin/user) a projektů/workflow
- Bezpečnostní stránka: kontrola .htaccess ochran, správa worker tokenů
- Generování worker ZIPu přímo z webu — stáhneš, rozbalíš na PC s ComfyUI a spustíš

## Struktura souborů (vysvětlivky)

| Soubor / složka | K čemu je |
|---|---|
| `www/` | Jediný document root: veřejné PHP entry pointy a statické assety |
| `web/src/` | Neveřejný PHP bootstrap a aplikační implementace |
| `web/config/app.env.example` | Vzor povinné PHP konfigurace |
| `render-worker/src/render_worker/` | Importovatelný Python worker package |
| `render-worker/requirements.{in,lock}` | Přímé a plně připnuté Python závislosti |
| `projects/definitions/` | Deklarace podporovaných projektů |
| `projects/workflows/` | ComfyUI API workflow šablony |
| `var/` | Lokální runtime stav (ignorovaný Gitem); produkce nastavuje `APP_STATE_DIR` mimo zdrojový strom |
| `bin/test` | CPU-only test suite pro PHP, Python, JSON, strukturu a lokální HTTP |
| `docs/` | Vývojářské poznámky k jednotlivým verzím a opravám (česky) |
| `tools/` | Pomocné testovací skripty (screenshoty, swipe test) |
| `www/.htaccess` | Nastavení public document rootu |

## Instalace

1. Serve `www/` as the document root with PHP 8+ and `pdo_sqlite`.
2. Copy `deploy/env.example` outside the source tree, replace every placeholder, and expose its values to PHP.
3. Set `APP_LOGIN_PASSWORD_HASH` with `php -r 'echo password_hash("your-password", PASSWORD_DEFAULT);'`.
4. Set `APP_STATE_DIR` to a writable persistent directory outside this checkout.
5. Open `install.php` once to apply the ordered SQLite migrations and initialize the database, then remove its public entry point from the deployed document root. During an upgrade, run `install.php?recheck=1` before web or worker requests resume.

## Spuštění workeru

1. Install `render-worker/requirements.lock` in the worker environment.
2. Set the required `RENDER_WORKER_*` values from `deploy/env.example`.
3. Start the package with `PYTHONPATH=render-worker/src python -m render_worker`.
4. The worker reports to the API and begins polling after a successful startup.

Worker komunikuje jen směrem ven (HTTPS polling), takže nepotřebuje veřejnou IP ani otevřené porty. Token se posílá výhradně hlavičkou `X-API-Token`, na serveru je uložen jen jeho HMAC hash.

## Bezpečnost

- Heslo exists only as `APP_LOGIN_PASSWORD_HASH` outside the source tree.
- CSRF tokeny na všech zápisových akcích, secure session cookie (HttpOnly, SameSite=Lax), HSTS na HTTPS.
- Rate limit na login (12 pokusů / 15 min / IP) i na vytváření jobů.
- Worker tokeny: vlastní token pro každý stažený ZIP, expirace 180 dní, možnost revokace v `security.php`.
- Hotové/chybové joby se automaticky mažou po 48 h (`AUTO_PURGE_FINISHED_AFTER_HOURS`).
- `www/` never contains configuration, database, workflows, or runtime state.

**Tento veřejný repozitář neobsahuje žádná hesla, hashe, peppery, tokeny, databázi ani vygenerovaný obsah** — viz [SECURITY.md](SECURITY.md).

## Lokální vývoj

`bin/test` runs the CPU-only suite from any directory. `START_LOCAL_WINDOWS.bat` and `start_local_mac_linux.sh` serve `www/`; export the required `APP_*` variables before starting either script.

## Licence

MIT pro aplikační obal, pokud konkrétní soubor neuvádí jinak. ComfyUI, LTX a modely třetích stran mají vlastní licence a podmínky.
