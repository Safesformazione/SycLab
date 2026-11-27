<?php
/**
 * Panoramica clienti (home del professionista) + anagrafica clienti.
 *   clients.php             panoramica, dal cliente più critico
 *   clients.php?archived=1  clienti archiviati
 *   clients.php?new=1       nuovo cliente
 *   clients.php?edit=ID     modifica cliente
 */
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();

// ------------------------------------------------------------------ azioni POST
if (is_post()) {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $id     = (int) ($_POST['client_id'] ?? 0);

    if ($action === 'create' || $action === 'update') {
        $in = client_input($_POST);
        if ($in['error'] !== null) {
            flash('error', $in['error']);
            remember_input($_POST);
            redirect($action === 'create' ? url('clients.php', ['new' => 1]) : url('clients.php', ['edit' => $id]));
        }
        if ($action === 'create') {
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $newId = create_client($in['data']);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
            forget_input();
            switch_client($newId);
            flash('success', 'Cliente aggiunto. Ora puoi caricare i suoi documenti.');
            redirect(url('dashboard.php'));
        }
        if (get_client($id) === null) {
            flash('error', 'Cliente non trovato.');
            redirect(url('clients.php'));
        }
        update_client($id, $in['data']);
        forget_input();
        flash('success', 'Dati del cliente aggiornati.');
        redirect(url('clients.php'));
    }

    if (($action === 'archive' || $action === 'restore') && get_client($id) !== null) {
        update_client($id, ['status' => $action === 'archive' ? 'archiviato' : 'attivo']);
        if ($action === 'archive' && (int) ($_SESSION['client_id'] ?? 0) === $id) {
            unset($_SESSION['client_id']);
        }
        flash('success', $action === 'archive' ? 'Cliente archiviato: non compare più in panoramica e negli avvisi.' : 'Cliente ripristinato.');
        redirect(url('clients.php', $action === 'archive' ? [] : ['archived' => 1]));
    }

    redirect(url('clients.php'));
}

// --------------------------------------------------------------------- pagina
$editing  = isset($_GET['edit']) ? get_client((int) $_GET['edit']) : null;
$creating = isset($_GET['new']);
$showForm = $creating || $editing !== null;
$archived = isset($_GET['archived']);

$pageTitle = 'Clienti';
$nav = 'clients';
$demoEnabled = (bool) config('app.demo_enabled');
$demoExists  = $demoEnabled && (bool) db_val('SELECT 1 FROM clients WHERE is_demo = 1 LIMIT 1');

require __DIR__ . '/includes/layout/header.php';

// ------------------------------------------------------------------ form
if ($showForm):
    $field = 'mt-1.5 block w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm shadow-sm focus:border-navy-500 focus:outline-none focus:ring-2 focus:ring-navy-500/20';
    $v = static fn(string $k): string => $editing ? e($editing[$k] ?? '') : old($k);
    $riskSel = $editing ? ($editing['classe_rischio'] ?? 'medio') : ($_SESSION['_old']['classe_rischio'] ?? 'medio');
    ?>
    <div class="mb-6">
        <a href="<?= e(url('clients.php')) ?>" class="text-sm font-medium text-navy-600 hover:underline">← Panoramica clienti</a>
        <h1 class="mt-2 text-2xl font-semibold tracking-tight text-navy-900"><?= $editing ? 'Modifica cliente' : 'Nuovo cliente' ?></h1>
    </div>
    <form method="post" class="max-w-3xl space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
        <?php if ($editing): ?><input type="hidden" name="client_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700" for="ragione_sociale">Ragione sociale *</label>
                <input id="ragione_sociale" name="ragione_sociale" required maxlength="190" autofocus value="<?= $v('ragione_sociale') ?>" class="<?= $field ?>">
            </div>
            <div><label class="block text-sm font-medium text-slate-700" for="partita_iva">Partita IVA</label>
                <input id="partita_iva" name="partita_iva" maxlength="16" value="<?= $v('partita_iva') ?>" class="<?= $field ?>"></div>
            <div><label class="block text-sm font-medium text-slate-700" for="codice_fiscale">Codice fiscale</label>
                <input id="codice_fiscale" name="codice_fiscale" maxlength="16" value="<?= $v('codice_fiscale') ?>" class="<?= $field ?>"></div>
            <div><label class="block text-sm font-medium text-slate-700" for="codice_ateco">Codice ATECO</label>
                <input id="codice_ateco" name="codice_ateco" maxlength="12" placeholder="es. 25.62.00" value="<?= $v('codice_ateco') ?>" class="<?= $field ?>"></div>
            <div><label class="block text-sm font-medium text-slate-700" for="settore">Settore</label>
                <input id="settore" name="settore" maxlength="120" value="<?= $v('settore') ?>" class="<?= $field ?>"></div>
            <div>
                <label class="block text-sm font-medium text-slate-700" for="classe_rischio">Classe di rischio</label>
                <select id="classe_rischio" name="classe_rischio" class="<?= $field ?>">
                    <?php foreach (['basso' => 'Basso', 'medio' => 'Medio', 'alto' => 'Alto'] as $k => $l): ?>
                        <option value="<?= $k ?>" <?= $riskSel === $k ? 'selected' : '' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="mt-1 text-xs text-slate-400">Determina le ore di formazione specifica (Accordo Stato-Regioni).</p>
            </div>
            <div><label class="block text-sm font-medium text-slate-700" for="num_dipendenti">N. dipendenti</label>
                <input id="num_dipendenti" name="num_dipendenti" type="number" min="0" max="65000" value="<?= $v('num_dipendenti') ?>" class="<?= $field ?>"></div>
            <div class="sm:col-span-2"><label class="block text-sm font-medium text-slate-700" for="indirizzo">Indirizzo</label>
                <input id="indirizzo" name="indirizzo" maxlength="190" value="<?= $v('indirizzo') ?>" class="<?= $field ?>"></div>
            <div class="grid grid-cols-[1fr_2fr_1fr] gap-4 sm:col-span-2">
                <div><label class="block text-sm font-medium text-slate-700" for="cap">CAP</label>
                    <input id="cap" name="cap" maxlength="10" value="<?= $v('cap') ?>" class="<?= $field ?>"></div>
                <div><label class="block text-sm font-medium text-slate-700" for="citta">Città</label>
                    <input id="citta" name="citta" maxlength="100" value="<?= $v('citta') ?>" class="<?= $field ?>"></div>
                <div><label class="block text-sm font-medium text-slate-700" for="provincia">Prov.</label>
                    <input id="provincia" name="provincia" maxlength="2" value="<?= $v('provincia') ?>" class="<?= $field ?> uppercase"></div>
            </div>
            <div><label class="block text-sm font-medium text-slate-700" for="referente">Referente</label>
                <input id="referente" name="referente" maxlength="120" value="<?= $v('referente') ?>" class="<?= $field ?>"></div>
            <div><label class="block text-sm font-medium text-slate-700" for="telefono">Telefono</label>
                <input id="telefono" name="telefono" maxlength="40" value="<?= $v('telefono') ?>" class="<?= $field ?>"></div>
            <div class="sm:col-span-2"><label class="block text-sm font-medium text-slate-700" for="email_referente">E-mail referente</label>
                <input id="email_referente" name="email_referente" type="email" maxlength="190" value="<?= $v('email_referente') ?>" class="<?= $field ?>">
                <p class="mt-1 text-xs text-slate-400">Se vuoi, potrà ricevere gli avvisi di scadenza (si attiva dalle impostazioni notifiche del cliente).</p></div>
            <div class="sm:col-span-2"><label class="block text-sm font-medium text-slate-700" for="note">Note interne</label>
                <textarea id="note" name="note" rows="3" maxlength="5000" class="<?= $field ?>"><?= $v('note') ?></textarea></div>
        </div>
        <div class="flex gap-3 pt-2">
            <button class="rounded-lg bg-navy-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-navy-800"><?= $editing ? 'Salva modifiche' : 'Aggiungi cliente' ?></button>
            <a href="<?= e(url('clients.php')) ?>" class="rounded-lg px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-100">Annulla</a>
        </div>
    </form>
    <?php if ($editing): ?>
        <form method="post" class="mt-4 flex max-w-3xl flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
              onsubmit="return confirm('Archiviare questo cliente? Non comparirà più in panoramica e negli avvisi (i dati restano e puoi ripristinarlo).')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="archive">
            <input type="hidden" name="client_id" value="<?= (int) $editing['id'] ?>">
            <div>
                <p class="text-sm font-semibold text-navy-900">Archivia cliente</p>
                <p class="text-xs text-slate-500">Esce da panoramica, selettore e avvisi. Documenti e storico non vengono cancellati.</p>
            </div>
            <button class="rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">Archivia</button>
        </form>
    <?php endif; ?>
    <?php require __DIR__ . '/includes/layout/footer.php'; forget_input(); return; ?>
<?php endif;

// ------------------------------------------------------------ panoramica
$rows = portfolio_data($archived ? 'archiviato' : 'attivo');

$tot = ['clients' => count($rows), 'critical' => 0, 'expired' => 0, 'next30' => 0, 'open' => 0];
foreach ($rows as $r) {
    $tot['critical'] += $r['nc_critical'];
    $tot['expired']  += $r['deadline_counts']['scaduto'];
    $tot['next30']   += $r['deadlines_next30'];
    $tot['open']     += $r['nc_open'];
}
?>

<div class="mb-6 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight text-navy-900"><?= $archived ? 'Clienti archiviati' : 'Panoramica clienti' ?></h1>
        <p class="mt-1 text-sm text-slate-500"><?= $archived ? 'Esclusi da panoramica, selettore e avvisi.' : 'Dal più critico al più in regola: parti dall\'alto.' ?></p>
    </div>
    <div class="flex flex-wrap gap-2">
        <?php if ($demoEnabled && !$archived): ?>
            <form method="post" action="<?= e(url('seed_demo.php')) ?>"
                  <?= $demoExists ? 'onsubmit="return confirm(\'Rigenerare i dati demo? Il cliente demo esistente verrà eliminato e ricreato.\')"' : '' ?>>
                <?= csrf_field() ?>
                <?php if ($demoExists): ?><input type="hidden" name="reset" value="1"><?php endif; ?>
                <button class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50">
                    <?= icon('sparkles', 'h-4 w-4 text-amber-500') ?><?= $demoExists ? 'Rigenera dati demo' : 'Carica dati demo' ?>
                </button>
            </form>
        <?php endif; ?>
        <a href="<?= e(url('clients.php', $archived ? [] : ['archived' => 1])) ?>" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50"><?= $archived ? 'Clienti attivi' : 'Archiviati' ?></a>
        <a href="<?= e(url('clients.php', ['new' => 1])) ?>" class="inline-flex items-center gap-2 rounded-lg bg-navy-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-navy-800"><?= icon('plus', 'h-4 w-4') ?> Aggiungi cliente</a>
    </div>
</div>

<?php if (!$rows): ?>
    <div class="rounded-2xl border border-dashed border-navy-200 bg-white p-10 text-center sm:p-14">
        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-navy-50 text-navy-600"><?= icon('building', 'h-7 w-7') ?></span>
        <h2 class="mt-4 text-lg font-semibold text-navy-900"><?= $archived ? 'Nessun cliente archiviato' : 'Aggiungi il tuo primo cliente' ?></h2>
        <?php if (!$archived): ?>
            <p class="mx-auto mt-1 max-w-lg text-sm text-slate-500">Crea la scheda del cliente, poi carica i suoi documenti: l'AI estrae scadenze e non conformità.</p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <a href="<?= e(url('clients.php', ['new' => 1])) ?>" class="inline-flex items-center gap-2 rounded-lg bg-navy-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-navy-800"><?= icon('plus', 'h-4 w-4') ?> Aggiungi cliente</a>
                <?php if ($demoEnabled): ?>
                    <form method="post" action="<?= e(url('seed_demo.php')) ?>"><?= csrf_field() ?>
                        <button class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"><?= icon('sparkles', 'h-4 w-4 text-amber-500') ?> Esplora con dati demo</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
<?php else: ?>

    <?php if (!$archived): ?>
        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <?php
            $cards = [
                ['Clienti attivi', $tot['clients'], 'text-navy-900', 'building', 'text-navy-400', ''],
                ['NC critiche aperte', $tot['critical'], $tot['critical'] ? 'text-red-600' : 'text-emerald-600', 'alert', $tot['critical'] ? 'text-red-500' : 'text-emerald-500', $tot['open'] . ' non conformità aperte in totale'],
                ['Scadenze scadute', $tot['expired'], $tot['expired'] ? 'text-red-600' : 'text-emerald-600', 'clock', $tot['expired'] ? 'text-red-500' : 'text-emerald-500', 'su tutti i clienti'],
                ['Scadenze nei prossimi 30 giorni', $tot['next30'], 'text-navy-900', 'calendar', $tot['next30'] ? 'text-amber-500' : 'text-slate-300', 'su tutti i clienti'],
            ];
            foreach ($cards as [$label, $n, $numCls, $ico, $icoCls, $sub]): ?>
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex items-center justify-between"><h2 class="text-sm font-medium text-slate-500"><?= e($label) ?></h2><span class="<?= $icoCls ?>"><?= icon($ico, 'h-5 w-5') ?></span></div>
                    <p class="mt-3 text-4xl font-semibold tabular-nums <?= $numCls ?>"><?= (int) $n ?></p>
                    <?php if ($sub !== ''): ?><p class="mt-1 text-xs text-slate-500"><?= e($sub) ?></p><?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Cliente</th>
                        <th class="px-4 py-3">Indice di conformità</th>
                        <th class="px-3 py-3 text-center">NC aperte</th>
                        <th class="px-3 py-3 text-center">Scadute</th>
                        <th class="px-3 py-3 text-center">In scadenza</th>
                        <th class="px-3 py-3 text-center">Documenti</th>
                        <th class="relative px-4 py-3"><span class="sr-only">Azioni</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($rows as $r): $c = $r['client']; $lvl = $r['level']; $open = url('dashboard.php', ['client' => (int) $c['id']]); ?>
                        <tr class="hover:bg-slate-50/60">
                            <td class="max-w-xs px-4 py-4">
                                <a href="<?= e($open) ?>" class="block truncate font-semibold text-navy-900 hover:underline"><?= e($c['ragione_sociale']) ?></a>
                                <p class="truncate text-xs text-slate-400">
                                    <?= e(implode(' · ', array_filter([$c['citta'], $c['settore']]))) ?: '—' ?>
                                    <?php if ($c['is_demo']): ?><span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-amber-800">Demo</span><?php endif; ?>
                                </p>
                            </td>
                            <td class="px-4 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="h-2 w-28 shrink-0 overflow-hidden rounded-full bg-slate-100" role="img" aria-label="Indice <?= $r['index'] === null ? 'non disponibile' : (int) $r['index'] . ' per cento' ?>">
                                        <div class="h-full rounded-full <?= $lvl['bar'] ?>" style="width: <?= (int) ($r['index'] ?? 0) ?>%"></div>
                                    </div>
                                    <span class="w-10 text-sm font-semibold tabular-nums <?= $lvl['text'] ?>"><?= $r['index'] === null ? '—' : (int) $r['index'] . '%' ?></span>
                                    <span class="hidden rounded-full px-2 py-0.5 text-xs font-medium 2xl:inline <?= $lvl['badge'] ?>"><?= e($lvl['label']) ?></span>
                                </div>
                            </td>
                            <td class="px-3 py-4 text-center">
                                <span class="tabular-nums text-slate-700"><?= (int) $r['nc_open'] ?></span>
                                <?php if ($r['nc_critical']): ?><span class="ml-1 inline-flex rounded-full bg-red-600 px-1.5 py-0.5 text-[10px] font-semibold text-white" title="Non conformità critiche"><?= (int) $r['nc_critical'] ?> crit.</span><?php endif; ?>
                            </td>
                            <td class="px-3 py-4 text-center tabular-nums <?= $r['deadline_counts']['scaduto'] ? 'font-semibold text-red-600' : 'text-slate-400' ?>"><?= (int) $r['deadline_counts']['scaduto'] ?></td>
                            <td class="px-3 py-4 text-center tabular-nums <?= $r['deadline_counts']['in_scadenza'] ? 'font-semibold text-amber-600' : 'text-slate-400' ?>"><?= (int) $r['deadline_counts']['in_scadenza'] ?></td>
                            <td class="px-3 py-4 text-center tabular-nums text-slate-600"><?= (int) $r['docs_total'] ?></td>
                            <td class="whitespace-nowrap px-4 py-4 text-right">
                                <?php if ($archived): ?>
                                    <form method="post" class="inline" onsubmit="return confirm('Ripristinare questo cliente?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="restore">
                                        <input type="hidden" name="client_id" value="<?= (int) $c['id'] ?>">
                                        <button class="rounded-lg bg-navy-50 px-3 py-1.5 text-xs font-semibold text-navy-700 hover:bg-navy-100">Ripristina</button>
                                    </form>
                                <?php else: ?>
                                    <a href="<?= e($open) ?>" class="rounded-lg bg-navy-50 px-3 py-1.5 text-xs font-semibold text-navy-700 hover:bg-navy-100">Apri</a>
                                    <a href="<?= e(url('clients.php', ['edit' => (int) $c['id']])) ?>" class="ml-1 rounded-lg px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-100">Modifica</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout/footer.php'; ?>
