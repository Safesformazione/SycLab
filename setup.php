<?php
/**
 * Installazione iniziale: crea l'account del professionista (una sola volta).
 * Dopo il primo utente la pagina si chiude da sola. Richiede security.setup_code
 * da config.php.
 */
require __DIR__ . '/includes/bootstrap.php';

if (users_exist()) {
    redirect(url('login.php'));
}

$errors = [];
if (is_post()) {
    require_csrf();
    $res = auth_setup($_POST);
    if (!$res['errors']) {
        forget_input();
        auth_start_session_for($res['user_id']);
        flash('success', 'Installazione completata. Aggiungi il tuo primo cliente oppure esplora l\'app con i dati demo.');
        redirect(url('clients.php'));
    }
    $errors = $res['errors'];
    remember_input($_POST, ['password', 'password2', '_csrf', 'setup_code']);
}

$pageTitle = 'Installazione';
$input = 'mt-1.5 block w-full rounded-lg border px-3.5 py-2.5 text-sm shadow-sm focus:outline-none focus:ring-2';
$cls = static fn(string $k): string => isset($errors[$k])
    ? 'border-red-400 focus:border-red-500 focus:ring-red-500/20'
    : 'border-slate-300 focus:border-navy-500 focus:ring-navy-500/20';
$err = static fn(string $k): string => isset($errors[$k]) ? '<p class="mt-1 text-xs text-red-600">' . e($errors[$k]) . '</p>' : '';

require __DIR__ . '/includes/layout/auth_header.php';
?>
<h1 class="text-2xl font-semibold tracking-tight text-navy-900">Benvenuto in <?= e((string) config('app.name')) ?></h1>
<p class="mt-1 text-sm text-slate-500">Crea l'account del professionista. Questa pagina funziona una sola volta.</p>

<form method="post" class="mt-6 space-y-5" novalidate x-data="{ busy: false }" @submit="busy = true">
    <?= csrf_field() ?>
    <div>
        <label for="name" class="block text-sm font-medium text-slate-700">Nome e cognome</label>
        <input id="name" name="name" type="text" autocomplete="name" required value="<?= old('name') ?>" class="<?= $input . ' ' . $cls('name') ?>">
        <?= $err('name') ?>
    </div>
    <div>
        <label for="email" class="block text-sm font-medium text-slate-700">E-mail (sarà il tuo login)</label>
        <input id="email" name="email" type="email" autocomplete="username" required value="<?= old('email') ?>" class="<?= $input . ' ' . $cls('email') ?>">
        <?= $err('email') ?>
    </div>
    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required class="<?= $input . ' ' . $cls('password') ?>">
            <?= $err('password') ?>
            <p class="mt-1 text-xs text-slate-400">Almeno <?= (int) config('security.password_min_len', 10) ?> caratteri, con lettere e numeri.</p>
        </div>
        <div>
            <label for="password2" class="block text-sm font-medium text-slate-700">Conferma password</label>
            <input id="password2" name="password2" type="password" autocomplete="new-password" required class="<?= $input . ' ' . $cls('password2') ?>">
            <?= $err('password2') ?>
        </div>
    </div>
    <div>
        <label for="setup_code" class="block text-sm font-medium text-slate-700">Codice di installazione</label>
        <input id="setup_code" name="setup_code" type="password" autocomplete="off" required class="<?= $input . ' ' . $cls('setup_code') ?>">
        <?= $err('setup_code') ?>
        <p class="mt-1 text-xs text-slate-400">È il valore <code class="rounded bg-slate-100 px-1">security.setup_code</code> che hai scritto in <code class="rounded bg-slate-100 px-1">config.php</code>.</p>
    </div>
    <button type="submit" :disabled="busy"
            class="flex w-full items-center justify-center rounded-lg bg-navy-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-navy-800 disabled:opacity-60">
        <span x-text="busy ? 'Creazione account…' : 'Completa installazione'">Completa installazione</span>
    </button>
</form>
<?php require __DIR__ . '/includes/layout/auth_footer.php'; ?>
