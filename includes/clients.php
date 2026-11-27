<?php
/**
 * SycLab — clienti del professionista: anagrafica, cliente attivo, panoramica.
 *
 * Il "cliente attivo" è memorizzato in sessione e determina il contesto di
 * Dashboard, Documenti, Non conformità e Scadenzario. Poiché il professionista
 * ha accesso a TUTTI i clienti, non esiste un controllo di appartenenza: basta
 * che il cliente esista (e non sia stato cancellato). Ogni query di business
 * resta comunque filtrata per client_id.
 */

declare(strict_types=1);

// =========================================================== anagrafica

/**
 * Normalizza e valida i campi anagrafici da un array (tipicamente $_POST).
 * @return array{data:array<string,mixed>,error:?string}
 */
function client_input(array $in): array
{
    $f = static function (string $k, int $max) use ($in): ?string {
        $v = trim((string) ($in[$k] ?? ''));
        return $v === '' ? null : mb_substr($v, 0, $max);
    };
    $name = $f('ragione_sociale', 190);
    if ($name === null) {
        return ['data' => [], 'error' => 'La ragione sociale è obbligatoria.'];
    }
    $mail = $f('email_referente', 190);
    if ($mail !== null && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
        return ['data' => [], 'error' => 'L\'e-mail del referente non è valida.'];
    }
    $risk = in_array($in['classe_rischio'] ?? '', ['basso', 'medio', 'alto'], true) ? $in['classe_rischio'] : 'medio';
    $dip  = ($in['num_dipendenti'] ?? '') !== '' ? max(0, min(65000, (int) $in['num_dipendenti'])) : null;
    $prov = $f('provincia', 2);

    return ['error' => null, 'data' => [
        'ragione_sociale' => $name,
        'partita_iva'     => $f('partita_iva', 16),
        'codice_fiscale'  => $f('codice_fiscale', 16),
        'codice_ateco'    => $f('codice_ateco', 12),
        'settore'         => $f('settore', 120),
        'classe_rischio'  => $risk,
        'num_dipendenti'  => $dip,
        'indirizzo'       => $f('indirizzo', 190),
        'cap'             => $f('cap', 10),
        'citta'           => $f('citta', 100),
        'provincia'       => $prov !== null ? mb_strtoupper($prov) : null,
        'referente'       => $f('referente', 120),
        'email_referente' => $mail,
        'telefono'        => $f('telefono', 40),
        'note'            => $f('note', 5000),
    ]];
}

/** Crea il cliente e la sua riga di impostazioni notifiche. Ritorna l'ID. */
function create_client(array $data, bool $isDemo = false): int
{
    $id = db_insert('clients', $data + ['is_demo' => $isDemo ? 1 : 0]);
    db_insert('notification_settings', [
        'client_id'    => $id,
        'alert_days'   => implode(',', (array) config('normative.default_alert_days', [60, 30, 7])),
        'warning_days' => (int) config('normative.warning_days_default', 60),
    ]);
    return $id;
}

function update_client(int $id, array $data): void
{
    $sets = [];
    foreach (array_keys($data) as $col) {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', (string) $col)) {
            throw new InvalidArgumentException('Colonna non valida');
        }
        $sets[] = "`$col` = ?";
    }
    db_exec('UPDATE clients SET ' . implode(', ', $sets) . ' WHERE id = ?', array_merge(array_values($data), [$id]));
}

function get_client(int $id): ?array
{
    return db_one('SELECT * FROM clients WHERE id = ?', [$id]);
}

/**
 * Elenco clienti per selettore e panoramica.
 * @return array<int,array<string,mixed>>
 */
function all_clients(string $status = 'attivo'): array
{
    return db_all('SELECT * FROM clients WHERE status = ? ORDER BY ragione_sociale', [$status]);
}

// ======================================================== cliente attivo

/**
 * Cliente attivo (sessione). Se non è impostato o non esiste più, sceglie il
 * primo cliente attivo. Null se non esistono clienti.
 * @return array<string,mixed>|null
 */
function current_client(): ?array
{
    static $cache = [];
    if (auth_user() === null) {
        return null;
    }
    $wanted = (int) ($_SESSION['client_id'] ?? 0);
    if (isset($cache[$wanted])) {
        return $cache[$wanted];
    }
    $row = $wanted > 0 ? get_client($wanted) : null;
    if ($row === null) {
        $row = db_one("SELECT * FROM clients WHERE status = 'attivo' ORDER BY ragione_sociale LIMIT 1");
        $_SESSION['client_id'] = $row ? (int) $row['id'] : 0;
    }
    return $cache[$wanted] = $row;
}

function switch_client(int $clientId): bool
{
    if (auth_user() !== null && get_client($clientId) !== null) {
        $_SESSION['client_id'] = $clientId;
        return true;
    }
    return false;
}

/**
 * Per le pagine "per cliente". Accetta ?client=ID (link dalla panoramica, segnalibri):
 * è sicuro perché cambia solo la vista tra clienti già accessibili al professionista.
 * @return array{0:array<string,mixed>,1:array<string,mixed>} [utente, cliente]
 */
function require_client(): array
{
    $user = require_login();
    if (isset($_GET['client'])) {
        switch_client((int) $_GET['client']);
    }
    $client = current_client();
    if ($client === null) {
        flash('info', 'Aggiungi il tuo primo cliente per iniziare.');
        redirect(url('clients.php', ['new' => 1]));
    }
    return [$user, $client];
}

// ========================================================== panoramica

/**
 * Dati sintetici di tutti i clienti con 4 query totali (niente N+1).
 * Ordinati dal più critico (indice più basso) al migliore; senza dati in fondo.
 * @return array<int,array<string,mixed>>
 */
function portfolio_data(string $status = 'attivo'): array
{
    $clients = all_clients($status);
    if (!$clients) {
        return [];
    }
    $dues = $ncs = $docs = $warn = [];
    foreach (db_all("SELECT client_id, due_date FROM deadlines WHERE status = 'attiva'") as $r) {
        $dues[$r['client_id']][] = $r['due_date'];
    }
    foreach (db_all('SELECT client_id, severity, status FROM non_conformities') as $r) {
        $ncs[$r['client_id']][] = $r;
    }
    foreach (db_all("SELECT client_id, COUNT(*) AS total, SUM(analysis_status = 'completed') AS analyzed, MAX(created_at) AS last_at FROM documents GROUP BY client_id") as $r) {
        $docs[$r['client_id']] = $r;
    }
    foreach (db_all('SELECT client_id, warning_days FROM notification_settings') as $r) {
        $warn[$r['client_id']] = (int) $r['warning_days'];
    }

    $rows = [];
    foreach ($clients as $c) {
        $id = (int) $c['id'];
        $k  = client_kpis($dues[$id] ?? [], $ncs[$id] ?? [], $warn[$id] ?? (int) config('normative.warning_days_default', 60));
        $k['client'] = $c;
        $k['docs_total']    = (int) ($docs[$id]['total'] ?? 0);
        $k['docs_analyzed'] = (int) ($docs[$id]['analyzed'] ?? 0);
        $k['last_doc_at']   = $docs[$id]['last_at'] ?? null;
        $k['nc_critical']   = $k['nc_by_sev']['critica'] ?? 0;
        $rows[] = $k;
    }
    // più critico per primo; i clienti senza dati (indice null) in fondo
    usort($rows, static function (array $a, array $b): int {
        $ai = $a['index'] ?? 1000;
        $bi = $b['index'] ?? 1000;
        return $ai <=> $bi ?: strcasecmp($a['client']['ragione_sociale'], $b['client']['ragione_sociale']);
    });
    return $rows;
}
