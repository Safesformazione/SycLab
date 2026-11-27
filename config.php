<?php
/**
 * SycLab — configurazione centralizzata.
 *
 * Restituisce un array; l'app lo legge tramite config('sezione.chiave') (Fase 2).
 *
 * COME USARLO SU ARUBA
 *  1. Compila le sezioni 'db', 'app.url', 'ai' e 'security.cron_token'.
 *  2. Carica via FTP. Il file è già protetto da .htaccess e, anche se servito per
 *     errore, un file PHP che restituisce solo un array non stampa nulla.
 *  3. (Facoltativo, consigliato se usi Git) lascia questo file con i segnaposto e
 *     metti i valori reali in `config.local.php`, ignorato da Git: viene
 *     fuso sopra questo array (array_replace_recursive).
 *
 * Ogni valore sensibile può essere sovrascritto anche da variabile d'ambiente
 * (SYCLAB_DB_PASS, GEMINI_API_KEY, OPENAI_API_KEY, ...).
 */

declare(strict_types=1);

// Impedisce l'esecuzione diretta da browser (il file va solo incluso).
if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit;
}

/** Legge una variabile d'ambiente, con fallback. */
$env = static function (string $key, $default = '') {
    $v = getenv($key);
    return ($v === false || $v === '') ? $default : $v;
};

$root = __DIR__;

$config = [

    // ------------------------------------------------------------------ APP
    'app' => [
        'name'     => 'SycLab',
        'tagline'  => 'Sicurezza sul lavoro, in automatico',
        // 'production' nasconde gli errori all'utente; 'development' li mostra.
        'env'      => $env('SYCLAB_ENV', 'production'),
        'debug'    => false,
        // URL pubblico, senza slash finale (es. https://syclab.tuodominio.it
        // oppure https://www.tuodominio.it/syclab se installata in sottocartella).
        'url'      => $env('SYCLAB_URL', 'https://www.example.it'),
        'timezone' => 'Europe/Rome',
        'locale'   => 'it_IT',
        // Mostra il pulsante "Carica dati demo" nella dashboard (seed_demo.php).
        // IMPORTANTE: metti false in produzione con clienti reali.
        'demo_enabled'      => true,
    ],

    // ------------------------------------------------------------- PERCORSI
    // Tutte le cartelle di scrittura stanno dentro il progetto e sono protette
    // da .htaccess (hosting condiviso: non si può salire sopra la web root).
    'paths' => [
        'root'     => $root,
        'includes' => $root . '/includes',
        'uploads'  => $root . '/uploads',
        'logs'     => $root . '/storage/logs',
        'sessions' => $root . '/storage/sessions',
    ],

    // ------------------------------------------------------------- DATABASE
    // Dati forniti dal pannello Aruba (Database MySQL). L'host su Aruba è
    // spesso "localhost", ma controlla nel pannello: può essere un host dedicato.
    'db' => [
        'host'     => $env('SYCLAB_DB_HOST', 'localhost'),
        'port'     => (int) $env('SYCLAB_DB_PORT', 3306),
        'name'     => $env('SYCLAB_DB_NAME', 'Sql000000_1'),
        'user'     => $env('SYCLAB_DB_USER', 'Sql000000'),
        'pass'     => $env('SYCLAB_DB_PASS', 'CAMBIA_PASSWORD_DB'),
        'charset'  => 'utf8mb4',
    ],

    // ------------------------------------------------------------- SICUREZZA
    'security' => [
        'session_name'      => 'syclab_sid',
        'session_lifetime'  => 7200,          // secondi di inattività (2 ore)
        'password_min_len'  => 10,
        'max_failed_logins' => 5,             // tentativi prima del blocco temporaneo
        'lockout_minutes'   => 15,
        // Codice richiesto UNA SOLA VOLTA da setup.php per creare l'account del
        // professionista (impedisce a un estraneo di installare al posto tuo).
        // Scegli una stringa lunga e casuale; l'installazione è bloccata finché
        // resta il valore di default "CAMBIA_...".
        'setup_code'        => $env('SYCLAB_SETUP_CODE', 'CAMBIA_CODICE_INSTALLAZIONE'),
        // Token segreto per cron_alerts.php quando è chiamato via HTTP.
        // Genera una stringa lunga e casuale, es.: php -r "echo bin2hex(random_bytes(32));"
        'cron_token'        => $env('SYCLAB_CRON_TOKEN', 'CAMBIA_TOKEN_CRON_LUNGO_E_CASUALE'),
        // Chiave per firmare token (reset password, link temporanei). Come sopra.
        'app_secret'        => $env('SYCLAB_APP_SECRET', 'CAMBIA_APP_SECRET_LUNGO_E_CASUALE'),
    ],

    // --------------------------------------------------------------- UPLOAD
    'upload' => [
        // Gemini accetta max ~20 MB di richiesta inline, base64 incluso (+33%):
        // 12 MB di file originale restano sotto il limite con margine.
        'max_file_mb'      => 12,
        'max_files_per_request' => 10,
        // estensione => mime type ammessi (verificati con finfo sul contenuto reale)
        'allowed' => [
            'pdf'  => ['application/pdf'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                       'application/zip', 'application/octet-stream'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png'  => ['image/png'],
        ],
    ],

    // ------------------------------------------------------------- MOTORE AI
    'ai' => [
        // 'gemini' (consigliato: legge PDF e immagini in base64 senza OCR) | 'openai'
        'provider'           => $env('SYCLAB_AI_PROVIDER', 'gemini'),
        'temperature'        => 0.1,
        'timeout_seconds'    => 120,      // set_time_limit() e CURLOPT_TIMEOUT
        'connect_timeout'    => 15,
        'max_retries'        => 2,        // su 429/5xx, con backoff
        'max_docx_chars'     => 150000,   // taglio di sicurezza del testo estratto da .docx

        'gemini' => [
            'api_key'           => $env('GEMINI_API_KEY', 'CAMBIA_GEMINI_API_KEY'),
            'endpoint'          => 'https://generativelanguage.googleapis.com/v1beta',
            // Estrazione metadati (veloce/economica) e audit di conformità (più accurato).
            'model_extract'     => 'gemini-2.5-flash',
            'model_audit'       => 'gemini-2.5-pro',
            'max_output_tokens' => 16384,
        ],

        'openai' => [
            'api_key'           => $env('OPENAI_API_KEY', ''),
            'endpoint'          => 'https://api.openai.com/v1',
            'model_extract'     => 'gpt-4o',
            'model_audit'       => 'gpt-4o',
            'max_output_tokens' => 8192,
            // GPT-4o non legge i PDF nativamente: serve testo estratto o immagini.
            // Per i PDF consigliamo Gemini; con OpenAI i PDF scansionati non sono supportati nell'MVP.
        ],
    ],

    // ------------------------------------------------------------------ MAIL
    // driver: 'log'  → nessun invio, registra in notification_log (consigliato per l'MVP)
    //         'mail' → funzione PHP mail() (usa il relay dell'hosting)
    //         'smtp' → SMTP autenticato (client minimale in Fase 3, senza librerie)
    'mail' => [
        'driver'     => $env('SYCLAB_MAIL_DRIVER', 'log'),
        'host'       => $env('SYCLAB_SMTP_HOST', 'smtps.aruba.it'),
        'port'       => (int) $env('SYCLAB_SMTP_PORT', 465),
        'encryption' => $env('SYCLAB_SMTP_ENC', 'ssl'),      // 'ssl' (465) | 'tls' (587) | ''
        'username'   => $env('SYCLAB_SMTP_USER', 'notifiche@example.it'),
        'password'   => $env('SYCLAB_SMTP_PASS', 'CAMBIA_PASSWORD_SMTP'),
        'from_email' => $env('SYCLAB_MAIL_FROM', 'notifiche@example.it'),
        'from_name'  => 'SycLab Notifiche',
        'reply_to'   => '',
        'timeout'    => 15,
    ],

    // ------------------------------------------------- NORMATIVA / SCADENZE
    // Validità di default (in MESI) usata dall'AI e dal backend per calcolare la
    // scadenza quando il documento non la riporta. 0 = nessuna scadenza di legge.
    // Verificare sempre gli accordi vigenti: i valori sono parametri di partenza.
    'normative' => [
        'validity_months' => [
            'formazione_lavoratori' => 60,  // aggiornamento 6h ogni 5 anni — Accordo S-R 21/12/2011, art. 37 D.Lgs. 81/08
            'formazione_preposto'   => 24,  // aggiornamento biennale — art. 37 c.7-ter D.Lgs. 81/08
            'formazione_dirigente'  => 60,  // aggiornamento quinquennale — Accordo S-R 21/12/2011
            'formazione_rls'        => 12,  // aggiornamento annuale — art. 37 c.11 D.Lgs. 81/08
            'formazione_rspp_aspp'  => 60,  // 40h ogni 5 anni — Accordo S-R 07/07/2016
            'antincendio'           => 60,  // aggiornamento quinquennale — DM 02/09/2021
            'primo_soccorso'        => 36,  // aggiornamento triennale — DM 388/2003
            'attrezzature'          => 60,  // abilitazioni (carrelli, PLE, gru...) — Accordo S-R 22/02/2012
            'lavori_quota_dpi'      => 60,  // addestramento DPI III cat./lavori in quota — art. 77 D.Lgs. 81/08
            'idoneita_sanitaria'    => 12,  // se il giudizio non indica la periodicità (decide il Medico Competente)
            'revisione_dvr'         => 0,   // nessuna scadenza generale: rielaborazione a seguito di modifiche (art. 29 c.3)
            'nomina'                => 0,   // le nomine non scadono di norma
        ],
        // Soglie del semaforo scadenzario (giorni); sovrascrivibili per cliente
        // da notification_settings.warning_days.
        'warning_days_default' => 60,
        'urgent_days'          => 30,
        'default_alert_days'   => [60, 30, 7],
    ],

    // ----------------------------------------- INDICE DI CONFORMITÀ AZIENDALE
    // Pesi usati dalla dashboard (Fase 2):
    //   indice = 100 × (punti_scadenze_valide + punti_NC_risolte) / (totale_punti)
    // con scadenze/NC pesate per gravità. Qui solo i parametri.
    'compliance' => [
        'weight_deadlines'   => 0.5,        // peso del blocco scadenze sul totale
        'weight_nonconform'  => 0.5,        // peso del blocco non conformità
        'severity_points'    => ['critica' => 10, 'alta' => 5, 'media' => 2, 'bassa' => 1],
        'expiring_credit'    => 0.5,        // una scadenza "in scadenza" vale il 50% di una valida
    ],
];

// Override locale (non versionato): config.local.php deve restituire un array.
$local = $root . '/config.local.php';
if (is_file($local)) {
    $override = require $local;
    if (is_array($override)) {
        $config = array_replace_recursive($config, $override);
    }
}

return $config;
