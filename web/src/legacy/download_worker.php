<?php
// ============================================================
//  PZ COMFY VIDEO REMOTE — dynamické stažení lokálního workeru
//  Vytvoří ZIP už s nastavenou URL právě této webové instalace.
// ============================================================
ini_set('display_errors', '0');
ini_set('html_errors', '0');
require_once dirname(__DIR__) . '/bootstrap.php';
pz_security_headers();
pz_start_secure_session();
if (empty($_SESSION['authenticated'])) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Nejdřív se přihlas do PZ COMFY webu a potom stáhni worker.\n";
    exit;
}
try {
    pz_database();
} catch (DatabaseNotReadyException $exception) {
    pz_database_not_ready_response();
}

function pz_scheme(): string {
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $p = strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']);
        if ($p === 'https' || $p === 'http') return $p;
    }
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
}
function pz_base_url(): string {
    $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        throw new RuntimeException('Missing HTTP host for worker download.');
    }
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/download_worker.php');
    $dir = rtrim(dirname($script), '/');
    return pz_scheme() . '://' . $host . ($dir === '' || $dir === '.' ? '' : $dir);
}
function pz_dos_time(int $t): array {
    $d = getdate($t);
    $time = (($d['hours'] & 0x1f) << 11) | (($d['minutes'] & 0x3f) << 5) | (intdiv((int)$d['seconds'], 2) & 0x1f);
    $date = ((($d['year'] - 1980) & 0x7f) << 9) | (($d['mon'] & 0x0f) << 5) | ($d['mday'] & 0x1f);
    return [(int)$time, (int)$date];
}
function pz_make_zip(array $files): string {
    $zip = '';
    $central = '';
    $offset = 0;
    [$mtime, $mdate] = pz_dos_time(time());
    foreach ($files as $name => $data) {
        $name = str_replace('\\', '/', ltrim((string)$name, '/'));
        $data = (string)$data;
        $crc = crc32($data);
        $len = strlen($data);
        $nlen = strlen($name);
        $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $mtime, $mdate, $crc, $len, $len, $nlen, 0) . $name . $data;
        $zip .= $local;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, $mtime, $mdate, $crc, $len, $len, $nlen, 0, 0, 0, 0, 0, $offset) . $name;
        $offset += strlen($local);
    }
    $zip .= $central;
    $zip .= pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), $offset, 0);
    return $zip;
}

$base = pz_base_url();
$apiUrl = $base . '/api.php';
$workflowUrl = $base . '/api.php?action=default_workflow';
$token = pz_issue_worker_token('render worker ' . date('Y-m-d H:i'), (string)($_SESSION['username'] ?? ''));
$workerSourceDirectory = APP_ROOT . '/render-worker/src/render_worker';
$workerPyPath = $workerSourceDirectory . '/worker.py';
$workerConfigPath = $workerSourceDirectory . '/config.py';
$workerInitPath = $workerSourceDirectory . '/__init__.py';
$workflowTemplatePath = WORKFLOW_DIR . '/ltx23_i2v_template.json';
$requirementsLockPath = APP_ROOT . '/render-worker/requirements.lock';
if (!is_file($workerPyPath) || !is_file($workerConfigPath) || !is_file($workerInitPath) || !is_file($workflowTemplatePath) || !is_file($requirementsLockPath)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Chybí soubory render workeru na serveru.\n";
    exit;
}
$workerPy = file_get_contents($workerPyPath);
$workerConfig = file_get_contents($workerConfigPath);
$workerInit = file_get_contents($workerInitPath);
$workflowTemplate = file_get_contents($workflowTemplatePath);
$requirementsLock = file_get_contents($requirementsLockPath);
$workerLauncher = "from render_worker.worker import main\n\nif __name__ == '__main__':\n    main()\n";

$bat = <<<BAT
@echo off
setlocal
chcp 65001 >nul
cd /d "%~dp0_worker"
title PZ COMFY WORKER

set RENDER_WORKER_COMFY_START_COMMAND=%~dp0_worker\START_COMFY.bat
set RENDER_WORKER_COMFY_START_DIRECTORY=%~dp0_worker
set RENDER_WORKER_FORCE_SAFE_START=1
set RENDER_WORKER_API_BASE=$apiUrl
set RENDER_WORKER_API_TOKEN=$token
set RENDER_WORKER_COMFY_BASE=http://127.0.0.1:8000
set RENDER_WORKER_WORKFLOW_URL=$workflowUrl
set RENDER_WORKER_STATE_DIR=%~dp0_worker\state
set RENDER_WORKER_WORKFLOW_DIR=%~dp0_worker\workflows
set RENDER_WORKER_POLL_SECONDS=3
set RENDER_WORKER_LONGPOLL_SECONDS=25
set RENDER_WORKER_STATS_SECONDS=30
set RENDER_WORKER_WATCHDOG_SECONDS=1200
set RENDER_WORKER_CONTROL_SECONDS=30
set RENDER_WORKER_COMFY_EXTRA_ARGS=--disable-mmap --disable-dynamic-vram
set RENDER_WORKER_ID=%COMPUTERNAME%

echo ================================================
echo   PZ COMFY VIDEO REMOTE - WORKER
echo ================================================
echo Web API:  %RENDER_WORKER_API_BASE%
echo ComfyUI:  %RENDER_WORKER_COMFY_BASE%
echo Start BAT:%RENDER_WORKER_COMFY_START_COMMAND%
echo Extra:    %RENDER_WORKER_COMFY_EXTRA_ARGS%
echo Worker:   %RENDER_WORKER_ID%
echo.
echo Set COMFY_START_COMMAND in START_COMFY.bat to start ComfyUI explicitly.
echo.

where python >nul 2>nul
if errorlevel 1 (
  where py >nul 2>nul
  if errorlevel 1 (
    echo Python neni nainstalovany nebo neni v PATH.
    echo Nainstaluj Python 3.10+ a zaskrtni Add python.exe to PATH.
    echo.
    pause
    exit /b 1
  )
  set PYTHON_CMD=py
) else (
  set PYTHON_CMD=python
)

echo Instaluji / kontroluji Python balicky pro worker...
%PYTHON_CMD% -m pip install -r requirements.lock

echo.
echo Startuji nakonfigurovany ComfyUI backend pro worker...
call "%RENDER_WORKER_COMFY_START_COMMAND%"
echo Cekam 10 s na nabeh ComfyUI...
timeout /t 10 /nobreak >nul

echo.
echo Startuji worker. Po par sekundach se ma na webu rozsvitit online.
echo Watchdog: 20 min bez aktivity; pred restartem kontroluje, jestli ComfyUI stale bezi/renderuje.
echo Pro ukonceni zavri toto okno.
echo.
:WORKER_LOOP
%PYTHON_CMD% worker_comfy.py
set EXITCODE=%ERRORLEVEL%
echo.
echo Worker skoncil s kodem %EXITCODE%.
if "%EXITCODE%"=="0" goto END_WORKER
if "%EXITCODE%"=="75" (
  echo Restart workeru vyzadan watchdogem/webem. Spoustim znovu za 3 s...
  timeout /t 3 /nobreak >nul
  goto WORKER_LOOP
)
echo Worker spadl nebo byl ukoncen. Automaticky restart za 10 s kvuli nocni fronte...
timeout /t 10 /nobreak >nul
goto WORKER_LOOP
:END_WORKER
pause
BAT;

$readme = <<<TXT
PZ COMFY VIDEO REMOTE — render worker

Postup:
1) Rozbal ZIP.
2) Nastav RENDER_WORKER_COMFY_BASE na URL ComfyUI.
3) Nastav COMFY_START_COMMAND v _worker/START_COMFY.bat, pokud má worker ComfyUI spouštět.
4) Spusť START_WORKER.bat.

Web API:
$apiUrl

Worker configuration is explicit; no machine-specific ComfyUI path is assumed.
TXT;

$startComfyBat = <<<BAT
@echo off
setlocal EnableExtensions
chcp 65001 >nul
title PZ START COMFYUI

REM Set this command for the local ComfyUI installation before starting the worker.
set "COMFY_START_COMMAND="

if "%COMFY_START_COMMAND%"=="" (
  echo [ERROR] Set COMFY_START_COMMAND in START_COMFY.bat.
  exit /b 1
)

call %COMFY_START_COMMAND%
BAT;

$repairBat = <<<BAT
@echo off
setlocal EnableExtensions
chcp 65001 >nul
echo Install ComfyUI requirements using its documented environment.
echo No machine-specific path is configured by this worker package.
BAT;

$files = [
    'START_WORKER.bat' => $bat,
    '_worker/START_COMFY.bat' => $startComfyBat,
    '_worker/REPAIR_COMFY_REQUIREMENTS.bat' => $repairBat,
    '_worker/worker_comfy.py' => $workerLauncher,
    '_worker/render_worker/__init__.py' => $workerInit,
    '_worker/render_worker/config.py' => $workerConfig,
    '_worker/render_worker/worker.py' => $workerPy,
    '_worker/workflows/ltx23_i2v_template.json' => $workflowTemplate,
    '_worker/requirements.lock' => $requirementsLock,
    '_worker/README_START.txt' => $readme,
];
$zip = pz_make_zip($files);
$filename = 'PZ_Comfy_Worker_' . date('Ymd_His') . '.zip';
while (ob_get_level() > 0) { @ob_end_clean(); }
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($zip));
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
echo $zip;
