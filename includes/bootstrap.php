<?php
/**
 * SycLab — bootstrap comune a tutte le pagine.
 * Carica configurazione, gestione errori, sessione sicura e librerie.
 */

declare(strict_types=1);

if (defined('SYCLAB_BOOT')) {
    return;
}
define('SYCLAB_BOOT', true);
define('SYCLAB_ROOT', dirname(__DIR__));
define('SYCLAB_VERSION', '0.2.1');

/**
 * Legge la configurazione con notazione a punti: config('db.host').
 * Senza argomenti restituisce l'intero array.
 */
function config(?string $key = null, $default = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require SYCLAB_ROOT . '/config.php';
    }
    if ($key === null) {
        return $cfg;
    }
    $val = $cfg;
    foreach (explode('.', $key) as $seg) {
        if (!is_array($val) || !array_key_exists($seg, $val)) {
            return $default;
        }
        $val = $val[$seg];
    }
    return $val;
}

date_default_timezone_set((string) config('app.timezone', 'Europe/Rome'));
mb_internal_encoding('UTF-8');

// ------------------------------------------------------------ gestione errori
$syclabDebug = (bool) config('app.debug', false) || config('app.env') === 'development';
error_reporting(E_ALL);
ini_set('display_errors', $syclabDebug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', (string) config('paths.logs') . '/php-error.log');

set_exception_handler(static function (Throwable $e) use ($syclabDebug): void {
    error_log(sprintf('[%s] %s in %s:%d', get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'ERRORE: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    $wantsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
        || str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json');
    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $syclabDebug ? $e->getMessage() : 'Errore interno del server.']);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    $detail = $syclabDebug
        ? '<pre style="white-space:pre-wrap;background:#f1f5f9;padding:12px;border-radius:8px">'
            . htmlspecialchars($e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine(), ENT_QUOTES, 'UTF-8') . '</pre>'
        : '<p>Il problema è stato registrato. Riprova tra qualche istante.</p>';
    echo '<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Errore</title><body style="font-family:system-ui,sans-serif;max-width:560px;margin:15vh auto;padding:0 16px;color:#1e293b">'
        . '<h1 style="color:#142340">Si è verificato un errore</h1>' . $detail . '</body></html>';
    exit;
});

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/clients.php';
require_once __DIR__ . '/compliance.php';
require_once __DIR__ . '/seed.php';

if (PHP_SAPI !== 'cli') {
    start_session();
}
