<?php
/**
 * Dati demo.
 *  • Web:  POST dal pulsante della dashboard (login + CSRF; ruolo owner/admin).
 *  • CLI:  php seed_demo.php utente@esempio.it [--reset]
 *          (utile per popolare l'account da SSH/cron senza passare dal browser)
 */
require __DIR__ . '/includes/bootstrap.php';

if (PHP_SAPI === 'cli') {
    $email = mb_strtolower((string) ($argv[1] ?? ''));
    $reset = in_array('--reset', $argv, true);
    $uid   = $email !== '' ? db_val('SELECT id FROM users WHERE email = ?', [$email]) : null;
    if ($uid === null) {
        fwrite(STDERR, "Uso: php seed_demo.php utente@esempio.it [--reset]\nUtente non trovato.\n");
        exit(1);
    }
    $cid = seed_demo((int) $uid, $reset);
    echo "Cliente demo pronto (ID $cid) per $email\n";
    exit(0);
}

if (!is_post()) {
    redirect(url('dashboard.php'));
}
require_csrf();
$user = require_login();

if (!config('app.demo_enabled')) {
    flash('error', 'La modalità demo è disattivata.');
    redirect(url('dashboard.php'));
}

$cid = seed_demo((int) $user['id'], !empty($_POST['reset']));
switch_client($cid);
flash('success', !empty($_POST['reset'])
    ? 'Dati demo rigenerati.'
    : 'Dati demo caricati: esplora documenti, non conformità e scadenze del cliente fittizio.');
redirect(url('dashboard.php'));
