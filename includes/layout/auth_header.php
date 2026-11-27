<?php
/** Layout pubblico (login / registrazione). Variabili: $pageTitle, $wide (bool). */
require __DIR__ . '/head.php';
$appName = (string) config('app.name', 'SycLab');
?>
<body class="h-full bg-slate-50 font-sans text-slate-800 antialiased">
<div class="min-h-full lg:grid lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">

    <!-- Pannello istituzionale -->
    <aside class="hidden bg-navy-900 px-12 py-14 text-white lg:flex lg:flex-col lg:justify-between">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 text-emerald-300"><?= icon('shield', 'h-6 w-6') ?></span>
            <span class="text-xl font-semibold tracking-tight"><?= e($appName) ?></span>
        </div>
        <div>
            <h2 class="text-3xl font-semibold leading-tight">Tutti i tuoi clienti,<br>sotto controllo. Senza inserire dati a mano.</h2>
            <ul class="mt-8 space-y-4 text-navy-100">
                <li class="flex gap-3"><span class="mt-0.5 text-emerald-300"><?= icon('sparkles', 'h-5 w-5') ?></span><span>Carica DVR, nomine, attestati e idoneità dei tuoi clienti: l'intelligenza artificiale li classifica ed estrae date e scadenze.</span></li>
                <li class="flex gap-3"><span class="mt-0.5 text-emerald-300"><?= icon('alert', 'h-5 w-5') ?></span><span>Audit automatico rispetto al D.Lgs. 81/2008, con riferimento normativo e piano di miglioramento.</span></li>
                <li class="flex gap-3"><span class="mt-0.5 text-emerald-300"><?= icon('calendar', 'h-5 w-5') ?></span><span>Panoramica di tutti i clienti con semafori, indice di conformità e avvisi via e-mail a 60, 30 e 7 giorni.</span></li>
            </ul>
        </div>
        <p class="text-sm text-navy-300">Strumento di supporto alla gestione documentale: non sostituisce la valutazione del RSPP e del Medico Competente.</p>
    </aside>

    <main class="flex min-h-full items-center justify-center px-5 py-10 sm:px-10">
        <div class="w-full <?= !empty($wide) ? 'max-w-xl' : 'max-w-md' ?>">
            <div class="mb-8 flex items-center gap-2.5 lg:hidden">
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-navy-900 text-emerald-300"><?= icon('shield', 'h-5 w-5') ?></span>
                <span class="text-lg font-semibold text-navy-900"><?= e($appName) ?></span>
            </div>
