<?php
/**
 * Layout applicazione (sidebar + topbar).
 * Variabili attese: $pageTitle (string), $nav (chiave voce di menu attiva).
 * La pagina deve aver già chiamato require_login() o require_client().
 */
require __DIR__ . '/head.php';

$user    = auth_user();
$client  = current_client();
$clients = $user ? all_clients() : [];
$nav     = $nav ?? '';
$appName = (string) config('app.name', 'SycLab');

// Pagine che dipendono dal cliente attivo
$scoped = [
    ['dashboard',       'Dashboard',      'dashboard.php',       'home'],
    ['documents',       'Documenti',      'documents.php',       'document'],
    ['nonconformities', 'Non conformità', 'nonconformities.php', 'alert'],
    ['deadlines',       'Scadenzario',    'deadlines.php',       'calendar'],
    ['settings',        'Notifiche',      'settings.php',        'bell'],
];
$scopedKeys   = array_column($scoped, 0);
// Il selettore cliente rimanda alla stessa pagina (se per-cliente), altrimenti alla dashboard
$switchTarget = in_array($nav, $scopedKeys, true) ? basename((string) $_SERVER['SCRIPT_NAME']) : 'dashboard.php';
$uploadReady  = page_ready('documents.php');

$navLink = static function (string $key, string $label, string $file, string $ico, bool $enabled) use ($nav): string {
    $ready  = $enabled && page_ready($file);
    $active = $nav === $key;
    if ($ready) {
        return '<a href="' . e(url($file)) . '" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition '
            . ($active ? 'bg-white/10 text-white' : 'hover:bg-white/5 hover:text-white') . '"' . ($active ? ' aria-current="page"' : '') . '>'
            . icon($ico, 'h-5 w-5 ' . ($active ? 'text-emerald-300' : 'text-navy-300')) . e($label) . '</a>';
    }
    $hint = !$enabled ? 'Seleziona o aggiungi un cliente' : 'Disponibile nella prossima fase';
    return '<span class="flex cursor-not-allowed items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-navy-400" title="' . e($hint) . '">'
        . icon($ico, 'h-5 w-5 text-navy-500') . e($label)
        . ($enabled ? '<span class="ml-auto rounded bg-white/10 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-navy-300">Presto</span>' : '')
        . '</span>';
};
?>
<body class="h-full bg-slate-50 font-sans text-slate-800 antialiased" x-data="{ sidebar: false, toast: '' }">

<!-- Overlay mobile -->
<div x-cloak x-show="sidebar" x-transition.opacity class="fixed inset-0 z-30 bg-navy-950/60 lg:hidden" @click="sidebar = false"></div>

<!-- Sidebar -->
<aside class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-navy-900 text-navy-100 transition-transform duration-200 lg:translate-x-0"
       :class="{ 'translate-x-0': sidebar }" aria-label="Navigazione principale">
    <div class="flex h-16 items-center gap-3 px-5">
        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-white/10 text-emerald-300"><?= icon('shield', 'h-5 w-5') ?></span>
        <span class="text-lg font-semibold tracking-tight text-white"><?= e($appName) ?></span>
    </div>
    <nav class="mt-2 flex-1 overflow-y-auto px-3">
        <?= $navLink('clients', 'Panoramica clienti', 'clients.php', 'building', true) ?>

        <div class="mb-1 mt-6 px-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-navy-400">Cliente attivo</p>
            <p class="mt-0.5 truncate text-sm font-medium text-white"><?= e($client['ragione_sociale'] ?? '—') ?></p>
        </div>
        <div class="space-y-1">
            <?php foreach ($scoped as [$key, $label, $file, $ico]): ?>
                <?= $navLink($key, $label, $file, $ico, $client !== null) ?>
            <?php endforeach; ?>
        </div>
    </nav>
    <div class="border-t border-white/10 p-4 text-xs text-navy-300">
        D.Lgs. 81/2008 · Testo Unico<br>sulla salute e sicurezza sul lavoro
    </div>
</aside>

<div class="lg:pl-64">
    <!-- Topbar -->
    <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6">
        <button type="button" class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" @click="sidebar = true" aria-label="Apri menu">
            <?= icon('menu', 'h-6 w-6') ?>
        </button>

        <!-- Selettore cliente -->
        <div class="relative min-w-0 flex-1 sm:flex-none" x-data="{ open: false, q: '' }" @keydown.escape.window="open = false">
            <button type="button" @click="open = !open; if (open) $nextTick(() => $refs.q && $refs.q.focus())" :aria-expanded="open"
                    class="flex w-full min-w-0 items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-navy-900 hover:border-slate-300 sm:w-auto sm:max-w-sm">
                <?= icon('building', 'h-4 w-4 shrink-0 text-slate-400') ?>
                <span class="truncate"><?= e($client['ragione_sociale'] ?? 'Nessun cliente') ?></span>
                <?= icon('chevron', 'h-4 w-4 shrink-0 text-slate-400') ?>
            </button>
            <div x-cloak x-show="open" x-transition @click.outside="open = false"
                 class="absolute left-0 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg">
                <?php if (count($clients) > 6): ?>
                    <input x-ref="q" x-model="q" type="search" placeholder="Cerca cliente…" aria-label="Cerca cliente"
                           class="mb-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-navy-500 focus:outline-none focus:ring-2 focus:ring-navy-500/20">
                <?php endif; ?>
                <div class="max-h-72 overflow-y-auto">
                    <?php foreach ($clients as $c): $isCur = $client && (int) $client['id'] === (int) $c['id']; ?>
                        <a href="<?= e(url($switchTarget, ['client' => (int) $c['id']])) ?>"
                           x-show="q === '' || <?= e(json_encode(mb_strtolower($c['ragione_sociale']), JSON_UNESCAPED_UNICODE)) ?>.includes(q.toLowerCase())"
                           class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-slate-50">
                            <span class="min-w-0 flex-1 truncate <?= $isCur ? 'font-semibold text-navy-900' : 'text-slate-700' ?>"><?= e($c['ragione_sociale']) ?></span>
                            <?php if ($isCur): ?><span class="text-emerald-600"><?= icon('check', 'h-4 w-4') ?></span><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                    <?php if (!$clients): ?><p class="px-3 py-2 text-sm text-slate-500">Nessun cliente.</p><?php endif; ?>
                </div>
                <div class="mt-1 border-t border-slate-100 pt-1">
                    <a href="<?= e(url('clients.php', ['new' => 1])) ?>" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-navy-700 hover:bg-slate-50">
                        <?= icon('plus', 'h-4 w-4') ?> Aggiungi cliente
                    </a>
                </div>
            </div>
        </div>

        <div class="flex shrink-0 items-center gap-2 sm:ml-auto sm:gap-3">
            <?php if ($client !== null): ?>
                <?php if ($uploadReady): ?>
                    <a href="<?= e(url('documents.php', ['upload' => 1])) ?>"
                       class="relative inline-flex items-center gap-2 rounded-lg bg-navy-700 px-3 py-2 text-sm font-semibold sm:px-4 text-white shadow-sm transition hover:bg-navy-800">
                        <?= icon('upload', 'h-4 w-4') ?><span class="hidden sm:inline">Carica Documenti</span><span class="sr-only sm:hidden">Carica Documenti</span>
                    </a>
                <?php else: ?>
                    <button type="button" @click="toast = 'Il caricamento con analisi AI arriva nella Fase 3.'; setTimeout(() => toast = '', 3500)"
                            class="relative inline-flex items-center gap-2 rounded-lg bg-navy-700 px-3 py-2 text-sm font-semibold sm:px-4 text-white shadow-sm transition hover:bg-navy-800">
                        <?= icon('upload', 'h-4 w-4') ?><span class="hidden sm:inline">Carica Documenti</span><span class="sr-only sm:hidden">Carica Documenti</span>
                    </button>
                <?php endif; ?>
            <?php endif; ?>

            <!-- Menu utente -->
            <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
                <button type="button" @click="open = !open" :aria-expanded="open" aria-label="Menu utente"
                        class="flex h-9 w-9 items-center justify-center rounded-full bg-navy-100 text-sm font-semibold text-navy-800 hover:bg-navy-200">
                    <?= e(initials((string) ($user['name'] ?? ''))) ?>
                </button>
                <div x-cloak x-show="open" x-transition @click.outside="open = false"
                     class="absolute right-0 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg">
                    <div class="px-3 py-2">
                        <p class="truncate text-sm font-semibold text-navy-900"><?= e($user['name'] ?? '') ?></p>
                        <p class="truncate text-xs text-slate-500"><?= e($user['email'] ?? '') ?></p>
                    </div>
                    <form method="post" action="<?= e(url('logout.php')) ?>" class="border-t border-slate-100 pt-1">
                        <?= csrf_field() ?>
                        <button class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-50">
                            <?= icon('logout', 'h-4 w-4') ?> Esci
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    <!-- Toast -->
    <div x-cloak x-show="toast" x-transition class="fixed bottom-6 left-1/2 z-50 -translate-x-1/2 rounded-lg bg-navy-900 px-4 py-3 text-sm text-white shadow-lg" role="status" x-text="toast"></div>

    <main class="px-4 py-6 sm:px-6 lg:px-8">
        <?php foreach (flashes() as $f):
            $styles = [
                'success' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
                'error'   => 'border-red-200 bg-red-50 text-red-800',
                'info'    => 'border-blue-200 bg-blue-50 text-blue-800',
            ][$f['type']] ?? 'border-slate-200 bg-white text-slate-800'; ?>
            <div class="mb-4 rounded-lg border px-4 py-3 text-sm <?= $styles ?>" role="status"><?= e($f['message']) ?></div>
        <?php endforeach; ?>
