<?php
/**
 * SycLab — indice di conformità e KPI (dashboard del cliente + panoramica clienti).
 *
 * Indice = media pesata di due blocchi (pesi in config 'compliance'):
 *   • Scadenze attive:  valida = 1 · in scadenza = expiring_credit (0,5) · scaduta = 0
 *   • Non conformità:   Σ pesi gravità delle NC risolte / Σ pesi gravità di tutte le NC
 * Se un blocco è vuoto conta solo l'altro; se entrambi sono vuoti l'indice è null
 * (nessun dato: si mostra "—" e non un fuorviante 100%).
 */

declare(strict_types=1);

/** Impostazioni notifiche del cliente (con default se la riga manca). */
function client_settings(int $clientId): array
{
    $row = db_one('SELECT * FROM notification_settings WHERE client_id = ?', [$clientId]);
    return $row ?? [
        'alerts_enabled'      => 1,
        'alert_days'          => implode(',', (array) config('normative.default_alert_days', [60, 30, 7])),
        'notify_overdue'      => 1,
        'warning_days'        => (int) config('normative.warning_days_default', 60),
        'notify_professional' => 1,
        'notify_client'       => 0,
        'recipients'          => null,
    ];
}

/**
 * Calcolo puro dell'indice (separato dal DB per poterlo testare).
 * @param array<int,string> $deadlineDueDates  date di scadenza delle scadenze attive
 * @param array<int,array{severity:string,status:string}> $ncs
 * @return array{index:?int,deadlines_score:?float,nc_score:?float}
 */
function compute_compliance_index(array $deadlineDueDates, array $ncs, int $warnDays): array
{
    $cfg    = (array) config('compliance');
    $points = (array) ($cfg['severity_points'] ?? []);
    $credit = (float) ($cfg['expiring_credit'] ?? 0.5);

    $dScore = null;
    if ($deadlineDueDates) {
        $sum = 0.0;
        foreach ($deadlineDueDates as $due) {
            $state = deadline_state($due, $warnDays)['key'];
            $sum += $state === 'valido' ? 1.0 : ($state === 'in_scadenza' ? $credit : 0.0);
        }
        $dScore = $sum / count($deadlineDueDates);
    }

    $nScore = null;
    if ($ncs) {
        $total = 0.0;
        $done  = 0.0;
        foreach ($ncs as $nc) {
            $w = (float) ($points[$nc['severity']] ?? 1);
            $total += $w;
            if ($nc['status'] === 'risolta') {
                $done += $w;
            }
        }
        $nScore = $total > 0 ? $done / $total : null;
    }

    if ($dScore === null && $nScore === null) {
        return ['index' => null, 'deadlines_score' => null, 'nc_score' => null];
    }
    if ($dScore === null) {
        $score = $nScore;
    } elseif ($nScore === null) {
        $score = $dScore;
    } else {
        $wd = (float) ($cfg['weight_deadlines'] ?? 0.5);
        $wn = (float) ($cfg['weight_nonconform'] ?? 0.5);
        $score = ($wd * $dScore + $wn * $nScore) / max(0.0001, $wd + $wn);
    }
    return [
        'index'           => (int) round(max(0.0, min(1.0, $score)) * 100),
        'deadlines_score' => $dScore,
        'nc_score'        => $nScore,
    ];
}

/** Livello qualitativo dell'indice → etichetta e classi colore. */
function compliance_level(?int $index): array
{
    if ($index === null) {
        return ['label' => 'Nessun dato', 'stroke' => '#94a3b8', 'text' => 'text-slate-500', 'badge' => 'bg-slate-100 text-slate-600', 'bar' => 'bg-slate-300'];
    }
    if ($index >= 80) {
        return ['label' => 'Buono', 'stroke' => '#059669', 'text' => 'text-emerald-600', 'badge' => 'bg-emerald-50 text-emerald-700', 'bar' => 'bg-emerald-500'];
    }
    if ($index >= 50) {
        return ['label' => 'Da migliorare', 'stroke' => '#d97706', 'text' => 'text-amber-600', 'badge' => 'bg-amber-50 text-amber-800', 'bar' => 'bg-amber-500'];
    }
    return ['label' => 'Critico', 'stroke' => '#dc2626', 'text' => 'text-red-600', 'badge' => 'bg-red-50 text-red-700', 'bar' => 'bg-red-500'];
}

/**
 * KPI di un cliente a partire da scadenze attive e non conformità già caricate.
 * Usata sia dalla dashboard del cliente sia dalla panoramica (evita N+1).
 * @param array<int,string> $dueDates
 * @param array<int,array{severity:string,status:string}> $ncs
 * @return array<string,mixed>
 */
function client_kpis(array $dueDates, array $ncs, int $warnDays): array
{
    $counts = ['scaduto' => 0, 'in_scadenza' => 0, 'valido' => 0];
    $next30 = 0;
    foreach ($dueDates as $due) {
        $s = deadline_state($due, $warnDays);
        $counts[$s['key']]++;
        if ($s['days'] >= 0 && $s['days'] <= 30) {
            $next30++;
        }
    }

    $ncOpen = 0;
    $bySev  = ['critica' => 0, 'alta' => 0, 'media' => 0, 'bassa' => 0];
    foreach ($ncs as $nc) {
        if ($nc['status'] !== 'risolta') {
            $ncOpen++;
            $bySev[$nc['severity']] = ($bySev[$nc['severity']] ?? 0) + 1;
        }
    }

    $idx = compute_compliance_index($dueDates, $ncs, $warnDays);
    return [
        'index'            => $idx['index'],
        'index_parts'      => $idx,
        'level'            => compliance_level($idx['index']),
        'deadline_counts'  => $counts,
        'deadlines_next30' => $next30,
        'nc_open'          => $ncOpen,
        'nc_total'         => count($ncs),
        'nc_by_sev'        => $bySev,
    ];
}

/**
 * Tutti i dati della dashboard di un cliente.
 * @return array<string,mixed>
 */
function dashboard_data(int $clientId): array
{
    $settings = client_settings($clientId);
    $warn     = (int) $settings['warning_days'];

    $deadlines = db_all(
        "SELECT id, title, subject_name, deadline_type, due_date
           FROM deadlines WHERE client_id = ? AND status = 'attiva' ORDER BY due_date ASC, id ASC",
        [$clientId]
    );
    $ncs = db_all('SELECT severity, status FROM non_conformities WHERE client_id = ?', [$clientId]);

    $docTotals = db_one(
        "SELECT COUNT(*) AS total, SUM(analysis_status = 'completed') AS analyzed,
                SUM(analysis_status IN ('pending','processing')) AS running,
                SUM(analysis_status = 'failed') AS failed
           FROM documents WHERE client_id = ?",
        [$clientId]
    ) ?? [];

    return client_kpis(array_column($deadlines, 'due_date'), $ncs, $warn) + [
        'settings'  => $settings,
        'warn_days' => $warn,
        'docs'      => [
            'total'    => (int) ($docTotals['total'] ?? 0),
            'analyzed' => (int) ($docTotals['analyzed'] ?? 0),
            'running'  => (int) ($docTotals['running'] ?? 0),
            'failed'   => (int) ($docTotals['failed'] ?? 0),
        ],
        'upcoming'  => array_slice($deadlines, 0, 6),
        'top_ncs'   => db_all(
            "SELECT id, title, severity, status, legal_reference
               FROM non_conformities
              WHERE client_id = ? AND status <> 'risolta'
              ORDER BY FIELD(severity,'critica','alta','media','bassa'), created_at DESC, id DESC
              LIMIT 5",
            [$clientId]
        ),
        'recent_docs' => db_all(
            'SELECT id, original_name, title, doc_type, subject_name, expiry_date, analysis_status, created_at
               FROM documents WHERE client_id = ? ORDER BY created_at DESC, id DESC LIMIT 8',
            [$clientId]
        ),
    ];
}
