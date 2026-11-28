<?php
/**
 * SycLab — diagnostica di installazione (CANCELLALA dopo l'uso).
 *
 * Scritta volutamente in PHP "vecchio stile" (nessuna sintassi 7/8) così si
 * visualizza anche se l'hosting usa una versione PHP troppo vecchia per l'app.
 *
 *   /check.php                       → versione PHP, estensioni, cartelle
 *   /check.php?code=IL_TUO_SETUP_CODE → in più: database e ultimi errori
 */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

function ck_ok($label, $ok, $detail = '')
{
    echo '<tr><td>' . htmlspecialchars($label) . '</td><td style="color:' . ($ok ? '#047857' : '#b91c1c') . ';font-weight:600">'
        . ($ok ? 'OK' : 'PROBLEMA') . '</td><td>' . htmlspecialchars($detail) . '</td></tr>';
}

$root = dirname(__FILE__);
$phpOk = version_compare(PHP_VERSION, '8.1.0', '>=');
?>
<!doctype html>
<html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Diagnostica SycLab</title>
<style>body{font-family:system-ui,sans-serif;max-width:820px;margin:30px auto;padding:0 16px;color:#1e293b}
table{border-collapse:collapse;width:100%}td{border-bottom:1px solid #e2e8f0;padding:8px 10px;font-size:14px;vertical-align:top}
h1{color:#142340}h2{margin-top:28px;color:#26427a;font-size:17px}pre{background:#f1f5f9;padding:12px;border-radius:8px;overflow:auto;font-size:12px}
.box{padding:12px 14px;border-radius:8px;margin:14px 0}</style></head><body>
<h1>Diagnostica SycLab</h1>

<?php if (!$phpOk): ?>
<div class="box" style="background:#fef2f2;border:1px solid #fecaca">
    <strong>Questa è la causa della pagina bianca.</strong> Il server usa PHP <?php echo htmlspecialchars(PHP_VERSION); ?>,
    ma SycLab richiede <strong>PHP 8.1 o superiore</strong>. Dal pannello di controllo Aruba imposta la versione PHP
    del tuo sito a 8.1 (o più recente), attendi un paio di minuti e ricarica il sito.
</div>
<?php endif; ?>

<h2>Ambiente</h2>
<table>
<?php
ck_ok('Versione PHP (serve 8.1+)', $phpOk, PHP_VERSION . ' — ' . PHP_SAPI);
$exts = array(
    'pdo_mysql' => 'collegamento al database',
    'mbstring'  => 'gestione testi accentati',
    'curl'      => 'chiamate all\'AI (Fase 3)',
    'zip'       => 'lettura dei file .docx (Fase 3)',
    'fileinfo'  => 'controllo del tipo dei file caricati (Fase 3)',
    'json'      => 'JSON',
    'openssl'   => 'connessioni sicure',
);
foreach ($exts as $e => $why) {
    ck_ok('Estensione ' . $e, extension_loaded($e), $why);
}
$dirs = array('uploads', 'storage/logs', 'storage/sessions');
foreach ($dirs as $d) {
    $p = $root . '/' . $d;
    ck_ok('Cartella ' . $d . ' scrivibile', is_dir($p) && is_writable($p), is_dir($p) ? substr(sprintf('%o', fileperms($p)), -4) : 'cartella mancante');
}
ck_ok('File config.php presente', is_file($root . '/config.php'), '');
ck_ok('File includes/bootstrap.php presente', is_file($root . '/includes/bootstrap.php'), 'se manca, la cartella includes non è stata caricata');
ck_ok('File .htaccess presente', is_file($root . '/.htaccess'), 'i file nascosti spesso non vengono caricati via FTP');
?>
</table>

<?php
$code = isset($_GET['code']) ? (string) $_GET['code'] : '';
$cfg = null;
if ($phpOk && is_file($root . '/config.php')) {
    // config.php si rifiuta di girare se chiamato direttamente: lo includo da qui.
    $cfg = @include $root . '/config.php';
}
$expected = (is_array($cfg) && isset($cfg['security']['setup_code'])) ? (string) $cfg['security']['setup_code'] : '';
$authorized = $expected !== '' && $code !== '' && function_exists('hash_equals') && hash_equals($expected, $code);

echo '<h2>Database e log</h2>';
if (!$phpOk) {
    echo '<p>Correggi prima la versione PHP, poi ricarica questa pagina.</p>';
} elseif (!$authorized) {
    echo '<p>Per verificare database e ultimi errori apri <code>/check.php?code=IL_TUO_SETUP_CODE</code> '
        . '(il valore di <code>security.setup_code</code> che hai scritto in config.php).</p>';
} else {
    echo '<table>';
    $db = $cfg['db'];
    try {
        $pdo = new PDO(
            'mysql:host=' . $db['host'] . ';port=' . (int) $db['port'] . ';dbname=' . $db['name'] . ';charset=utf8mb4',
            $db['user'], $db['pass'],
            array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
        );
        ck_ok('Connessione al database', true, 'MySQL ' . $pdo->query('SELECT VERSION()')->fetchColumn());
        ck_ok('Database usato dal sito', true, 'host=' . $db['host'] . ' · nome=' . $db['name'] . ' · utente=' . $db['user']
            . ' · DATABASE() = ' . $pdo->query('SELECT DATABASE()')->fetchColumn());
        $need = array('users', 'clients', 'documents', 'non_conformities', 'deadlines', 'notification_settings', 'notification_log');
        $have = array();
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM) as $r) {
            $have[] = $r[0];
        }
        $missing = array_diff($need, $have);
        ck_ok('Tabelle SycLab', !$missing, $missing ? 'mancano: ' . implode(', ', $missing) . ' → importa database.sql' : 'tutte presenti');
        if (!$missing) {
            $n = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
            $mails = array();
            foreach ($pdo->query('SELECT email FROM users ORDER BY id LIMIT 5')->fetchAll(PDO::FETCH_NUM) as $r) {
                $parts = explode('@', $r[0]);
                $mails[] = substr($parts[0], 0, 2) . '***@' . (isset($parts[1]) ? $parts[1] : '');
            }
            ck_ok('Utenti nella tabella users', true, $n . ($mails ? ' (' . implode(', ', $mails) . ')' : '')
                . ($n > 0 ? ' → il sito mostra il login, non l\'installazione' : ' → il sito dovrebbe mostrare /setup.php'));
        }
    } catch (Exception $ex) {
        ck_ok('Connessione al database', false, $ex->getMessage() . ' — controlla host, nome, utente e password in config.php');
    }
    echo '</table>';

    $log = $root . '/storage/logs/php-error.log';
    echo '<h2>Ultimi errori registrati</h2>';
    if (is_file($log) && filesize($log) > 0) {
        $lines = file($log);
        echo '<pre>' . htmlspecialchars(implode('', array_slice($lines, -15))) . '</pre>';
    } else {
        echo '<p>Nessun errore registrato in storage/logs/php-error.log.</p>';
    }
}
?>
<p style="margin-top:30px;color:#64748b;font-size:13px"><strong>Quando hai finito, cancella check.php dal server.</strong></p>
</body></html>
