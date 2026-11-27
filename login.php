<?php
require __DIR__ . '/includes/bootstrap.php';
if (!users_exist()) {
    redirect(url('setup.php'));
}
redirect_if_logged_in();

$error = null;
if (is_post()) {
    require_csrf();
    $email = (string) ($_POST['email'] ?? '');
    $error = auth_login($email, (string) ($_POST['password'] ?? ''));
    if ($error === null) {
        forget_input();
        redirect(safe_local_path($_POST['next'] ?? '', 'clients.php'));
    }
    remember_input($_POST);
}

$pageTitle = 'Accedi';
$next = (string) ($_GET['next'] ?? $_POST['next'] ?? '');
require __DIR__ . '/includes/layout/auth_header.php';
?>
<h1 class="text-2xl font-semibold tracking-tight text-navy-900">Accedi al tuo account</h1>
<p class="mt-1 text-sm text-slate-500">Inserisci le credenziali per gestire la sicurezza dei tuoi clienti.</p>

<?php foreach (flashes() as $f): ?>
    <div class="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status"><?= e($f['message']) ?></div>
<?php endforeach; ?>
<?php if ($error): ?>
    <div class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form method="post" class="mt-6 space-y-5" novalidate x-data="{ busy: false }" @submit="busy = true">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">
    <div>
        <label for="email" class="block text-sm font-medium text-slate-700">E-mail</label>
        <input id="email" name="email" type="email" autocomplete="username" required autofocus value="<?= old('email') ?>"
               class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm focus:border-navy-500 focus:outline-none focus:ring-2 focus:ring-navy-500/20">
    </div>
    <div>
        <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required
               class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm focus:border-navy-500 focus:outline-none focus:ring-2 focus:ring-navy-500/20">
    </div>
    <button type="submit" :disabled="busy"
            class="flex w-full items-center justify-center rounded-lg bg-navy-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-navy-800 disabled:opacity-60">
        <span x-text="busy ? 'Accesso in corso…' : 'Accedi'">Accedi</span>
    </button>
</form>

<?php require __DIR__ . '/includes/layout/auth_footer.php'; ?>
