<?php
require __DIR__ . '/includes/bootstrap.php';
[$user, $client] = require_client();

$cid  = (int) $client['id'];
$data = dashboard_data($cid);
$lvl  = $data['level'];
$warn = $data['warn_days'];

$hasDocs     = $data['docs']['total'] > 0;
$demoEnabled = (bool) config('app.demo_enabled');
$demoExists  = $demoEnabled && (bool) db_val('SELECT 1 FROM clients WHERE is_demo = 1 LIMIT 1');
$uploadReady = page_ready('documents.php');

// Anello dell'indice di conformità (r = 52 → circonferenza ≈ 326,73)
$circ   = 2 * M_PI * 52;
$dash   = $data['index'] === null ? 0 : $circ * $data['index'] / 100;

$pageTitle = 'Dashboard';
$nav = 'dashboard';
require __DIR__ . '/includes/layout/header.php';
?>

<!-- Intestazione pagina -->
<div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight text-navy-900">Dashboard</h1>
        <p class="mt-1 text-sm text-slate-500">
            <a href="<?= e(url('clients.php')) ?>" class="hover:underline">Clienti</a> / <?= e($client['ragione_sociale']) ?>
            <?php if (!empty($client['is_demo'])): ?><span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-semibold uppercase text-amber-800">Dati demo</span><?php endif; ?>
        </p>
    </div>
    <?php if ($demoEnabled): ?>
        <form method="post" action="<?= e(url('seed_demo.php')) ?>"
              <?= $demoExists ? 'onsubmit="return confirm(\'Rigenerare i dati demo? Il cliente demo esistente verrà eliminato e ricreato.\')"' : '' ?>>
            <?= csrf_field() ?>
            <?php if ($demoExists): ?><input type="hidden" name="reset" value="1"><?php endif; ?>
            <button class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50">
                <?= icon('sparkles', 'h-4 w-4 text-amber-500') ?><?= $demoExists ? 'Rigenera dati demo' : 'Carica dati demo' ?>
            </button>
        </form>
    <?php endif; ?>
</div>

<?php if (!$hasDocs): ?>
    <!-- Stato vuoto -->
    <div class="mb-6 overflow-hidden rounded-2xl border border-dashed border-navy-200 bg-white p-8 text-center sm:p-12">
        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-navy-50 text-navy-600"><?= icon('upload', 'h-7 w-7') ?></span>
        <h2 class="mt-4 text-lg font-semibold text-navy-900">Carica il primo documento di questo cliente</h2>
        <p class="mx-auto mt-1 max-w-lg text-sm text-slate-500">
            Trascina un DVR, una nomina, un attestato o un giudizio di idoneità: l'AI lo classifica, estrae le scadenze e verifica la conformità al D.Lgs. 81/2008.
        </p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            <?php if ($uploadReady): ?>
                <a href="<?= e(url('documents.php', ['upload' => 1])) ?>" class="inline-flex items-center gap-2 rounded-lg bg-navy-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-navy-800"><?= icon('upload', 'h-4 w-4') ?> Carica Documenti</a>
            <?php endif; ?>
            <?php if ($demoEnabled): ?>
                <form method="post" action="<?= e(url('seed_demo.php')) ?>">
                    <?= csrf_field() ?>
                    <button class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"><?= icon('sparkles', 'h-4 w-4 text-amber-500') ?> Esplora con dati demo</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- KPI -->
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">

    <!-- Indice di conformità -->
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="kpi-idx">
        <div class="flex items-center justify-between">
            <h2 id="kpi-idx" class="text-sm font-medium text-slate-500">Indice di conformità</h2>
            <span class="rounded-full px-2 py-0.5 text-xs font-semibold <?= $lvl['badge'] ?>"><?= e($lvl['label']) ?></span>
        </div>
        <div class="mt-3 flex items-center gap-4">
            <div class="relative h-28 w-28 shrink-0">
                <svg viewBox="0 0 120 120" class="h-28 w-28 -rotate-90" role="img" aria-label="Indice di conformità <?= $data['index'] === null ? 'non disponibile' : (int) $data['index'] . ' per cento' ?>">
                    <circle cx="60" cy="60" r="52" fill="none" stroke="#e2e8f0" stroke-width="10"/>
                    <circle cx="60" cy="60" r="52" fill="none" stroke="<?= e($lvl['stroke']) ?>" stroke-width="10" stroke-linecap="round"
                            stroke-dasharray="<?= round($dash, 2) ?> <?= round($circ, 2) ?>"/>
                </svg>
                <div class="absolute inset-0 flex items-center justify-center">
                    <span class="text-3xl font-semibold tabular-nums <?= $lvl['text'] ?>"><?= $data['index'] === null ? '—' : (int) $data['index'] . '<span class="text-lg">%</span>' ?></span>
                </div>
            </div>
            <dl class="min-w-0 flex-1 space-y-1.5 text-xs text-slate-500">
                <div class="flex justify-between gap-2"><dt>Scadenze in regola</dt><dd class="font-medium text-slate-700 tabular-nums"><?= $data['index_parts']['deadlines_score'] === null ? '—' : round($data['index_parts']['deadlines_score'] * 100) . '%' ?></dd></div>
                <div class="flex justify-between gap-2"><dt>NC risolte (pesate)</dt><dd class="font-medium text-slate-700 tabular-nums"><?= $data['index_parts']['nc_score'] === null ? '—' : round($data['index_parts']['nc_score'] * 100) . '%' ?></dd></div>
            </dl>
        </div>
    </section>

    <!-- Documenti analizzati -->
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="kpi-docs">
        <div class="flex items-center justify-between">
            <h2 id="kpi-docs" class="text-sm font-medium text-slate-500">Documenti analizzati</h2>
            <span class="text-navy-400"><?= icon('document', 'h-5 w-5') ?></span>
        </div>
        <p class="mt-3 text-4xl font-semibold tabular-nums text-navy-900"><?= (int) $data['docs']['analyzed'] ?><span class="text-lg font-medium text-slate-400"> / <?= (int) $data['docs']['total'] ?></span></p>
        <p class="mt-2 text-xs text-slate-500">
            <?php if ($data['docs']['running'] > 0): ?><span class="text-blue-600"><?= plural((int) $data['docs']['running'], 'analisi in corso', 'analisi in corso') ?></span><?php endif; ?>
            <?php if ($data['docs']['failed'] > 0): ?><span class="text-red-600"><?= $data['docs']['running'] > 0 ? ' · ' : '' ?><?= plural((int) $data['docs']['failed'], 'con errore', 'con errori') ?></span><?php endif; ?>
            <?php if (!$data['docs']['running'] && !$data['docs']['failed']): ?><?= $hasDocs ? 'Tutti i documenti sono stati elaborati' : 'Nessun documento caricato' ?><?php endif; ?>
        </p>
    </section>

    <!-- Non conformità aperte -->
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="kpi-nc">
        <div class="flex items-center justify-between">
            <h2 id="kpi-nc" class="text-sm font-medium text-slate-500">Non conformità aperte</h2>
            <span class="<?= $data['nc_open'] ? 'text-red-500' : 'text-emerald-500' ?>"><?= icon($data['nc_open'] ? 'alert' : 'check', 'h-5 w-5') ?></span>
        </div>
        <p class="mt-3 text-4xl font-semibold tabular-nums <?= $data['nc_open'] ? 'text-navy-900' : 'text-emerald-600' ?>"><?= (int) $data['nc_open'] ?></p>
        <div class="mt-2 flex flex-wrap gap-1.5">
            <?php foreach ($data['nc_by_sev'] as $sev => $n): if ($n > 0): ?>
                <span class="inline-flex items-center gap-1"><?= severity_badge($sev) ?><span class="text-xs font-medium tabular-nums text-slate-600">×<?= (int) $n ?></span></span>
            <?php endif; endforeach; ?>
            <?php if (!$data['nc_open']): ?><span class="text-xs text-slate-500"><?= $data['nc_total'] ? 'Tutte risolte' : 'Nessuna rilevata' ?></span><?php endif; ?>
        </div>
    </section>

    <!-- Scadenze imminenti -->
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="kpi-dl">
        <div class="flex items-center justify-between">
            <h2 id="kpi-dl" class="text-sm font-medium text-slate-500">Scadenze nei prossimi 30 giorni</h2>
            <span class="<?= $data['deadlines_next30'] ? 'text-amber-500' : 'text-slate-300' ?>"><?= icon('clock', 'h-5 w-5') ?></span>
        </div>
        <p class="mt-3 text-4xl font-semibold tabular-nums text-navy-900"><?= (int) $data['deadlines_next30'] ?></p>
        <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs">
            <span class="inline-flex items-center gap-1.5 text-red-700"><span class="h-2 w-2 rounded-full bg-red-500"></span><?= (int) $data['deadline_counts']['scaduto'] ?> scadute</span>
            <span class="inline-flex items-center gap-1.5 text-amber-700"><span class="h-2 w-2 rounded-full bg-amber-500"></span><?= (int) $data['deadline_counts']['in_scadenza'] ?> in scadenza</span>
            <span class="inline-flex items-center gap-1.5 text-emerald-700"><span class="h-2 w-2 rounded-full bg-emerald-500"></span><?= (int) $data['deadline_counts']['valido'] ?> valide</span>
        </div>
    </section>
</div>

<!-- Scadenze + NC prioritarie -->
<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <section class="min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm">
        <header class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <h2 class="text-base font-semibold text-navy-900">Prossime scadenze</h2>
            <?php if (page_ready('deadlines.php')): ?><a href="<?= e(url('deadlines.php')) ?>" class="text-sm font-medium text-navy-600 hover:underline">Scadenzario completo</a><?php endif; ?>
        </header>
        <?php if (!$data['upcoming']): ?>
            <p class="px-5 py-10 text-center text-sm text-slate-500">Nessuna scadenza attiva. Verranno create automaticamente dai documenti analizzati.</p>
        <?php else: ?>
            <ul class="divide-y divide-slate-100">
                <?php foreach ($data['upcoming'] as $d): $st = deadline_state($d['due_date'], $warn); ?>
                    <li class="flex items-center gap-3 px-5 py-3.5">
                        <span class="h-2.5 w-2.5 shrink-0 rounded-full <?= $st['dot'] ?>" title="<?= e($st['label']) ?>"></span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-slate-800"><?= e($d['title']) ?></p>
                            <p class="truncate text-xs text-slate-500"><?= e($d['subject_name'] ?: '—') ?> · <?= e(fmt_date($d['due_date'])) ?></p>
                        </div>
                        <?= deadline_badge($d['due_date'], $warn) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm">
        <header class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <h2 class="text-base font-semibold text-navy-900">Non conformità prioritarie</h2>
            <?php if (page_ready('nonconformities.php')): ?><a href="<?= e(url('nonconformities.php')) ?>" class="text-sm font-medium text-navy-600 hover:underline">Vedi tutte</a><?php endif; ?>
        </header>
        <?php if (!$data['top_ncs']): ?>
            <p class="px-5 py-10 text-center text-sm text-slate-500"><?= $data['nc_total'] ? 'Ottimo: tutte le non conformità sono risolte.' : 'Nessuna non conformità rilevata finora.' ?></p>
        <?php else: ?>
            <ul class="divide-y divide-slate-100">
                <?php foreach ($data['top_ncs'] as $nc): ?>
                    <li class="flex items-start gap-3 px-5 py-3.5">
                        <div class="mt-0.5 shrink-0"><?= severity_badge($nc['severity']) ?></div>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-slate-800"><?= e($nc['title']) ?></p>
                            <p class="mt-0.5 text-xs text-slate-500"><?= e($nc['legal_reference']) ?></p>
                        </div>
                        <?= nc_status_badge($nc['status']) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<!-- Ultimi documenti -->
<section class="mt-6 min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm">
    <header class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
        <h2 class="text-base font-semibold text-navy-900">Ultimi documenti processati</h2>
        <?php if ($uploadReady): ?><a href="<?= e(url('documents.php')) ?>" class="text-sm font-medium text-navy-600 hover:underline">Tutti i documenti</a><?php endif; ?>
    </header>
    <?php if (!$data['recent_docs']): ?>
        <p class="px-5 py-10 text-center text-sm text-slate-500">Nessun documento caricato.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Documento</th>
                        <th class="px-5 py-3">Tipo</th>
                        <th class="px-5 py-3">Riferimento</th>
                        <th class="px-5 py-3">Scadenza</th>
                        <th class="px-5 py-3">Analisi AI</th>
                        <th class="px-5 py-3 text-right">Caricato</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($data['recent_docs'] as $d): ?>
                        <tr class="hover:bg-slate-50/60">
                            <td class="max-w-xs px-5 py-3.5">
                                <p class="truncate font-medium text-slate-800"><?= e($d['title'] ?: $d['original_name']) ?></p>
                                <p class="truncate text-xs text-slate-400"><?= e($d['original_name']) ?></p>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-slate-600"><?= e(doc_type_label($d['doc_type'])) ?></td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-slate-600"><?= e($d['subject_name'] ?: '—') ?></td>
                            <td class="whitespace-nowrap px-5 py-3.5">
                                <?php if ($d['expiry_date']): ?>
                                    <span class="<?= deadline_state($d['expiry_date'], $warn)['text'] ?> font-medium"><?= e(fmt_date($d['expiry_date'])) ?></span>
                                <?php else: ?><span class="text-slate-400">—</span><?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5"><?= analysis_badge($d['analysis_status']) ?></td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-right text-xs text-slate-500"><?= e(fmt_datetime($d['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/layout/footer.php'; ?>
