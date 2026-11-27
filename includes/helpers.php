<?php
/**
 * SycLab — funzioni di utilità: escape, URL, sessione, CSRF, date, etichette, icone.
 */

declare(strict_types=1);

// ============================================================ output / URL

/** Escape HTML per qualunque valore stampato nel markup. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Percorso base dell'installazione (da app.url), senza slash finale. */
function base_path(): string
{
    $p = parse_url((string) config('app.url'), PHP_URL_PATH);
    return rtrim((string) $p, '/');
}

/** URL relativo alla radice del sito (indipendente dal dominio). */
function url(string $path = '', array $query = []): string
{
    $u = base_path() . '/' . ltrim($path, '/');
    return $query ? $u . '?' . http_build_query($query) : $u;
}

/** Accetta solo percorsi interni (anti open-redirect). */
function safe_local_path(?string $path, string $fallback = 'dashboard.php'): string
{
    $path = (string) $path;
    if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//') || str_contains($path, '\\')) {
        return url($fallback);
    }
    return $path;
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/** True se la pagina esiste già (le voci di menu delle fasi successive restano disattivate). */
function page_ready(string $file): bool
{
    return is_file(SYCLAB_ROOT . '/' . $file);
}

// ================================================================= sessione

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $sec  = (array) config('security');
    $path = (string) config('paths.sessions');
    if (is_dir($path) && is_writable($path)) {
        session_save_path($path);
    }
    $lifetime = (int) ($sec['session_lifetime'] ?? 7200);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) $lifetime);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '50');
    session_name((string) ($sec['session_name'] ?? 'syclab_sid'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() ?: '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Scadenza per inattività
    $now = time();
    if (isset($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > $lifetime) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_activity'] = $now;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** @return array<int,array{type:string,message:string}> */
function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/** Valore precedentemente inviato (per ripopolare i form dopo un errore). */
function old(string $key, string $default = ''): string
{
    return e($_SESSION['_old'][$key] ?? $default);
}

function remember_input(array $data, array $except = ['password', 'password2', '_csrf']): void
{
    $_SESSION['_old'] = array_diff_key($data, array_flip($except));
}

function forget_input(): void
{
    unset($_SESSION['_old']);
}

// ====================================================================== CSRF

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Blocca la richiesta se il token CSRF (campo _csrf o header X-CSRF-Token) non è valido. */
function require_csrf(): void
{
    $sent = (string) ($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Sessione scaduta</title>'
            . '<body style="font-family:system-ui,sans-serif;max-width:520px;margin:15vh auto;padding:0 16px">'
            . '<h1>Sessione scaduta</h1><p>Il modulo non è più valido. '
            . '<a href="' . e(url('index.php')) . '">Torna all\'applicazione</a> e riprova.</p>';
        exit;
    }
}

// ================================================================ date / testo

function today_date(): DateTimeImmutable
{
    return new DateTimeImmutable('today');
}

/** Giorni da oggi alla data (negativo se passata); null se la data manca. */
function days_until(?string $date): ?int
{
    if ($date === null || $date === '') {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($date, 0, 10));
    if ($d === false) {
        return null;
    }
    return (int) today_date()->diff($d)->format('%r%a');
}

function fmt_date(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $d = DateTimeImmutable::createFromFormat('Y-m-d', substr($date, 0, 10));
    return $d ? $d->format('d/m/Y') : '—';
}

function fmt_datetime(?string $dt): string
{
    if (!$dt) {
        return '—';
    }
    try {
        return (new DateTimeImmutable($dt))->format('d/m/Y H:i');
    } catch (Exception $ex) {
        return '—';
    }
}

/** Data relativa all'oggi, in formato Y-m-d: offset in giorni e/o mesi/anni. */
function date_offset(string $modifier): string
{
    return today_date()->modify($modifier)->format('Y-m-d');
}

/** "1 giorno" / "3 giorni". */
function plural(int $n, string $one, string $many): string
{
    return $n . ' ' . ($n === 1 ? $one : $many);
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out ?: '?';
}

// ============================================================ domini / etichette

/** @return array<string,string> */
function doc_types(): array
{
    return [
        'dvr'                  => 'DVR',
        'nomina'               => 'Nomina',
        'attestato_formazione' => 'Attestato formazione',
        'idoneita_sanitaria'   => 'Idoneità sanitaria',
        'altro'                => 'Altro',
    ];
}

function doc_type_label(string $t): string
{
    return doc_types()[$t] ?? 'Altro';
}

/** @return array<string,string> */
function severities(): array
{
    return ['critica' => 'Critica', 'alta' => 'Alta', 'media' => 'Media', 'bassa' => 'Bassa'];
}

function severity_badge(string $s): string
{
    $cls = [
        'critica' => 'bg-red-600 text-white',
        'alta'    => 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-600/25',
        'media'   => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-600/25',
        'bassa'   => 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-500/20',
    ][$s] ?? 'bg-slate-100 text-slate-700';
    return '<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold ' . $cls . '">'
        . e(severities()[$s] ?? $s) . '</span>';
}

/** @return array<string,string> */
function nc_statuses(): array
{
    return ['da_fare' => 'Da fare', 'in_corso' => 'In corso', 'risolta' => 'Risolta'];
}

function nc_status_badge(string $s): string
{
    $cls = [
        'da_fare'  => 'bg-slate-100 text-slate-700',
        'in_corso' => 'bg-blue-50 text-blue-700',
        'risolta'  => 'bg-emerald-50 text-emerald-700',
    ][$s] ?? 'bg-slate-100 text-slate-700';
    return '<span class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ' . $cls . '">'
        . e(nc_statuses()[$s] ?? $s) . '</span>';
}

function analysis_badge(string $s): string
{
    $map = [
        'pending'    => ['In coda', 'bg-slate-100 text-slate-700', 'bg-slate-400'],
        'processing' => ['Analisi in corso', 'bg-blue-50 text-blue-700', 'bg-blue-500 animate-pulse'],
        'completed'  => ['Analizzato', 'bg-emerald-50 text-emerald-700', 'bg-emerald-500'],
        'failed'     => ['Errore', 'bg-red-50 text-red-700', 'bg-red-500'],
    ];
    [$label, $cls, $dot] = $map[$s] ?? $map['pending'];
    return '<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ' . $cls . '">'
        . '<span class="h-1.5 w-1.5 rounded-full ' . $dot . '"></span>' . e($label) . '</span>';
}

/**
 * Stato semaforo di una scadenza.
 * @return array{key:string,label:string,days:int,badge:string,dot:string,text:string}
 */
function deadline_state(string $dueDate, int $warnDays = 60): array
{
    $days = days_until($dueDate) ?? 0;
    if ($days < 0) {
        return [
            'key' => 'scaduto', 'days' => $days,
            'label' => 'Scaduta da ' . plural(abs($days), 'giorno', 'giorni'),
            'badge' => 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-600/20',
            'dot' => 'bg-red-500', 'text' => 'text-red-700',
        ];
    }
    if ($days <= $warnDays) {
        return [
            'key' => 'in_scadenza', 'days' => $days,
            'label' => $days === 0 ? 'Scade oggi' : 'Scade tra ' . plural($days, 'giorno', 'giorni'),
            'badge' => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-600/25',
            'dot' => 'bg-amber-500', 'text' => 'text-amber-700',
        ];
    }
    return [
        'key' => 'valido', 'days' => $days,
        'label' => 'Valida',
        'badge' => 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20',
        'dot' => 'bg-emerald-500', 'text' => 'text-emerald-700',
    ];
}

function deadline_badge(string $dueDate, int $warnDays = 60): string
{
    $s = deadline_state($dueDate, $warnDays);
    return '<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ' . $s['badge'] . '">'
        . '<span class="h-1.5 w-1.5 rounded-full ' . $s['dot'] . '"></span>' . e($s['label']) . '</span>';
}

// ======================================================================= icone

/** Icone outline (Heroicons, MIT) inline, senza dipendenze. */
function icon(string $name, string $class = 'h-5 w-5'): string
{
    static $paths = [
        'home'     => 'M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25',
        'document' => 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z',
        'alert'    => 'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z',
        'calendar' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5',
        'bell'     => 'M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0',
        'building' => 'M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z',
        'upload'   => 'M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5',
        'logout'   => 'M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9',
        'check'    => 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        'clock'    => 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z',
        'shield'   => 'M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z',
        'chevron'  => 'M19.5 8.25l-7.5 7.5-7.5-7.5',
        'plus'     => 'M12 4.5v15m7.5-7.5h-15',
        'menu'     => 'M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5',
        'close'    => 'M6 18L18 6M6 6l12 12',
        'sparkles' => 'M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z',
    ];
    $d = $paths[$name] ?? $paths['document'];
    return '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" '
        . 'class="' . e($class) . '" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="' . $d . '"/></svg>';
}
