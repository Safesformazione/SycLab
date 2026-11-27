<?php
/**
 * SycLab — dati dimostrativi.
 *
 * Crea un CLIENTE fittizio ("Rossi Meccanica S.r.l. (DEMO)") con documenti già
 * "analizzati", non conformità con riferimenti al D.Lgs. 81/08 e scadenze
 * calcolate rispetto a OGGI (una scaduta, due imminenti, una valida), così lo
 * scadenzario mostra subito rosso / ambra / verde.
 *
 * I documenti demo non hanno un file fisico: stored_name inizia con "demo-" e
 * file_size = 0 (download.php dovrà gestirli come "documento dimostrativo").
 * Tutti i dati e le persone sono inventati.
 */

declare(strict_types=1);

/**
 * @return int  ID del cliente demo (nuovo o già esistente)
 */
function seed_demo(int $userId, bool $reset = false): int
{
    $existing = db_val('SELECT id FROM clients WHERE is_demo = 1 ORDER BY id LIMIT 1');
    if ($existing !== null && !$reset) {
        return (int) $existing;
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($existing !== null) {
            // Rigenera: elimina i clienti demo (cascata su documenti, NC, scadenze, impostazioni).
            db_exec('DELETE FROM clients WHERE is_demo = 1');
        }

        $cid = create_client([
            'ragione_sociale' => 'Rossi Meccanica S.r.l. (DEMO)',
            'partita_iva'     => '01234567890',
            'codice_ateco'    => '25.62.00',
            'settore'         => 'Metalmeccanico — lavorazioni di precisione',
            'classe_rischio'  => 'alto',
            'num_dipendenti'  => 38,
            'indirizzo'       => 'Via dell\'Industria 12',
            'cap'             => '40033',
            'citta'           => 'Casalecchio di Reno',
            'provincia'       => 'BO',
            'referente'       => 'Mario Rossi',
            'email_referente' => 'sicurezza@rossimeccanica.example',
            'telefono'        => '051 000 0000',
            'note'            => 'Cliente dimostrativo: tutti i dati sono inventati.',
        ], true);

        $now = date('Y-m-d H:i:s');
        $doc = static function (array $d) use ($cid, $userId, $now): int {
            static $n = 0;
            $n++;
            $result = [
                'doc_type'  => $d['doc_type'],
                'doc_subtype' => $d['doc_subtype'] ?? null,
                'metadata'  => [
                    'subject_name' => $d['subject_name'] ?? null,
                    'subject_role' => $d['subject_role'] ?? null,
                    'issue_date'   => $d['issue_date'] ?? null,
                    'expiry_date'  => $d['expiry_date'] ?? null,
                    'expiry_computed' => (bool) ($d['expiry_computed'] ?? false),
                    'prescriptions'   => $d['prescriptions'] ?? null,
                ],
                'summary'   => $d['summary'],
                'demo'      => true,
            ];
            return db_insert('documents', [
                'client_id'        => $cid,
                'uploaded_by'     => $userId,
                'original_name'   => $d['file'],
                'stored_name'     => 'demo-' . bin2hex(random_bytes(8)) . '.pdf',
                'extension'       => 'pdf',
                'mime_type'       => 'application/pdf',
                'file_size'       => 0,
                'file_hash'       => hash('sha256', 'demo-' . $cid . '-' . $n),
                'doc_type'        => $d['doc_type'],
                'doc_subtype'     => $d['doc_subtype'] ?? null,
                'title'           => $d['title'],
                'subject_name'    => $d['subject_name'] ?? null,
                'subject_role'    => $d['subject_role'] ?? null,
                'issue_date'      => $d['issue_date'] ?? null,
                'expiry_date'     => $d['expiry_date'] ?? null,
                'expiry_computed' => (int) ($d['expiry_computed'] ?? 0),
                'prescriptions'   => $d['prescriptions'] ?? null,
                'analysis_status' => 'completed',
                'ai_provider'     => 'gemini',
                'ai_model'        => 'gemini-2.5-pro',
                'ai_confidence'   => $d['confidence'],
                'ai_summary'      => $d['summary'],
                'ai_result_json'  => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'analyzed_at'     => $now,
                'is_demo'         => 1,
                'created_at'      => date('Y-m-d H:i:s', time() - $d['age_minutes'] * 60),
            ]);
        };

        // ----------------------------------------------------------- documenti
        $dvr = $doc([
            'file' => 'DVR_Rossi_Meccanica_rev2.pdf', 'doc_type' => 'dvr',
            'title' => 'Documento di Valutazione dei Rischi — Rev. 2',
            'subject_name' => 'Rossi Meccanica S.r.l.', 'subject_role' => 'Datore di lavoro: Mario Rossi',
            'issue_date' => date_offset('-2 years -4 months'), 'confidence' => 0.94, 'age_minutes' => 35,
            'summary' => 'DVR di un\'officina meccanica di 38 addetti. Presenti valutazione rumore, rischio meccanico, '
                . 'movimentazione carichi e rischio chimico. Mancano la valutazione dello stress lavoro-correlato, '
                . 'la data certa e le sottoscrizioni di RSPP, RLS e Medico Competente.',
        ]);
        $nomina = $doc([
            'file' => 'Nomina_RSPP_Bianchi.pdf', 'doc_type' => 'nomina', 'doc_subtype' => 'rspp',
            'title' => 'Lettera di nomina RSPP esterno',
            'subject_name' => 'Ing. Marco Bianchi', 'subject_role' => 'RSPP esterno',
            'issue_date' => date_offset('-3 years'), 'confidence' => 0.97, 'age_minutes' => 52,
            'summary' => 'Nomina dell\'Ing. Marco Bianchi a Responsabile del Servizio di Prevenzione e Protezione (art. 17 e 31 D.Lgs. 81/08). '
                . 'La nomina non riporta scadenza.',
        ]);
        $antincendio = $doc([
            'file' => 'Attestato_antincendio_Gialli.pdf', 'doc_type' => 'attestato_formazione', 'doc_subtype' => 'antincendio',
            'title' => 'Attestato addetto antincendio — rischio medio',
            'subject_name' => 'Paolo Gialli', 'subject_role' => 'Addetto antincendio',
            'issue_date' => date_offset('-5 years +9 days'), 'expiry_date' => date_offset('+9 days'),
            'expiry_computed' => 1, 'confidence' => 0.91, 'age_minutes' => 70,
            'summary' => 'Attestato di frequenza del corso per addetto antincendio. Scadenza non indicata: calcolata in 5 anni dalla data di emissione.',
        ]);
        $soccorso = $doc([
            'file' => 'Attestato_primo_soccorso_Russo.pdf', 'doc_type' => 'attestato_formazione', 'doc_subtype' => 'primo_soccorso',
            'title' => 'Attestato addetto primo soccorso — gruppo B/C',
            'subject_name' => 'Anna Russo', 'subject_role' => 'Addetta primo soccorso',
            'issue_date' => date_offset('-3 years +24 days'), 'expiry_date' => date_offset('+24 days'),
            'expiry_computed' => 1, 'confidence' => 0.9, 'age_minutes' => 95,
            'summary' => 'Attestato corso di primo soccorso (DM 388/2003). Scadenza calcolata in 3 anni dall\'emissione.',
        ]);
        $idoneita = $doc([
            'file' => 'Giudizio_idoneita_Neri.pdf', 'doc_type' => 'idoneita_sanitaria',
            'title' => 'Giudizio di idoneità alla mansione specifica',
            'subject_name' => 'Giulia Neri', 'subject_role' => 'Operatrice di produzione',
            'issue_date' => date_offset('-12 months -12 days'), 'expiry_date' => date_offset('-12 days'),
            'prescriptions' => 'Idoneità con limitazioni: non adibire a movimentazione manuale di carichi superiori a 15 kg; evitare posture incongrue prolungate.',
            'confidence' => 0.96, 'age_minutes' => 130,
            'summary' => 'Giudizio del Medico Competente con limitazioni. Visita periodica successiva prevista a 12 mesi: risulta scaduta.',
        ]);
        $formazione = $doc([
            'file' => 'Attestato_formazione_lavoratori_Verdi.pdf', 'doc_type' => 'attestato_formazione', 'doc_subtype' => 'lavoratore',
            'title' => 'Formazione lavoratori — generale 4h + specifica rischio alto 12h',
            'subject_name' => 'Luca Verdi', 'subject_role' => 'Operatore CNC',
            'issue_date' => date_offset('-1 year -2 months'), 'expiry_date' => date_offset('+3 years +10 months'),
            'expiry_computed' => 1, 'confidence' => 0.95, 'age_minutes' => 170,
            'summary' => 'Formazione generale e specifica ai sensi dell\'Accordo Stato-Regioni 21/12/2011. Aggiornamento quinquennale di 6 ore.',
        ]);

        // ------------------------------------------------------------ scadenze
        $deadline = static function (int $docId, string $type, string $title, string $subject, string $issue, string $due, bool $computed, string $basis) use ($cid): void {
            db_insert('deadlines', [
                'client_id' => $cid, 'document_id' => $docId, 'source' => 'ai',
                'deadline_type' => $type, 'title' => $title, 'subject_name' => $subject,
                'issue_date' => $issue, 'due_date' => $due, 'is_computed' => (int) $computed,
                'legal_basis' => $basis, 'is_demo' => 1,
            ]);
        };
        $deadline($antincendio, 'antincendio', 'Aggiornamento addetto antincendio', 'Paolo Gialli',
            date_offset('-5 years +9 days'), date_offset('+9 days'), true, 'DM 02/09/2021 — aggiornamento quinquennale');
        $deadline($soccorso, 'primo_soccorso', 'Aggiornamento addetto primo soccorso', 'Anna Russo',
            date_offset('-3 years +24 days'), date_offset('+24 days'), true, 'DM 388/2003 — aggiornamento triennale');
        $deadline($idoneita, 'idoneita_sanitaria', 'Visita medica periodica (sorveglianza sanitaria)', 'Giulia Neri',
            date_offset('-12 months -12 days'), date_offset('-12 days'), false, 'Art. 41 D.Lgs. 81/08 — periodicità stabilita dal Medico Competente');
        $deadline($formazione, 'formazione_lavoratori', 'Aggiornamento formazione lavoratori (6 ore)', 'Luca Verdi',
            date_offset('-1 year -2 months'), date_offset('+3 years +10 months'), true, 'Accordo Stato-Regioni 21/12/2011 — aggiornamento quinquennale');

        // ------------------------------------------------- non conformità + piani
        $nc = static function (int $docId, string $title, string $desc, string $cat, string $sev, string $ref, string $status, array $steps, ?string $target = null) use ($cid, $userId): void {
            $plan = [];
            foreach ($steps as $i => [$action, $done]) {
                $plan[] = ['step' => $i + 1, 'action' => $action, 'done' => $done];
            }
            db_insert('non_conformities', [
                'client_id' => $cid, 'document_id' => $docId, 'source' => 'ai',
                'title' => $title, 'description' => $desc, 'category' => $cat, 'severity' => $sev,
                'legal_reference' => $ref, 'action_plan' => json_encode($plan, JSON_UNESCAPED_UNICODE),
                'status' => $status, 'target_date' => $target,
                'resolved_at' => $status === 'risolta' ? date('Y-m-d H:i:s') : null,
                'resolved_by' => $status === 'risolta' ? $userId : null,
                'fingerprint' => sha1(mb_strtolower($title . '|' . $ref)), 'is_demo' => 1,
            ]);
        };

        $nc($dvr, 'Valutazione del rischio stress lavoro-correlato assente',
            'Il DVR non contiene la valutazione dello stress lavoro-correlato, obbligatoria per tutte le aziende indipendentemente dal numero di addetti.',
            'valutazione_rischi', 'critica', 'Art. 28, c. 1 D.Lgs. 81/08', 'da_fare', [
                ['Incaricare RSPP e Medico Competente di avviare la valutazione preliminare con la metodologia INAIL.', false],
                ['Coinvolgere il RLS e raccogliere gli indicatori oggettivi (infortuni, assenteismo, turnover, segnalazioni).', false],
                ['Documentare gli esiti nel DVR e programmare le eventuali misure correttive.', false],
                ['Far sottoscrivere il DVR aggiornato per ottenere la data certa.', false],
            ], date_offset('+30 days'));
        $nc($idoneita, 'Lavoratrice in mansione con giudizio di idoneità scaduto',
            'Il giudizio di idoneità della lavoratrice risulta scaduto da oltre 10 giorni: la visita periodica non è stata effettuata nei termini previsti dal protocollo sanitario.',
            'sorveglianza_sanitaria', 'critica', 'Art. 41, c. 2 e Art. 18, c. 1 lett. g) D.Lgs. 81/08', 'in_corso', [
                ['Contattare subito il Medico Competente per fissare la visita periodica.', true],
                ['Valutare l\'adibizione temporanea a mansioni compatibili fino all\'esito della visita.', false],
                ['Aggiornare lo scadenzario della sorveglianza sanitaria con alert a 60 giorni.', false],
            ], date_offset('+7 days'));
        $nc($dvr, 'DVR privo di data certa e delle sottoscrizioni previste',
            'Il documento non riporta data certa né la sottoscrizione di RSPP, RLS e Medico Competente, necessarie per attestarne la data.',
            'valutazione_rischi', 'alta', 'Art. 28, c. 2 e Art. 29, c. 2 D.Lgs. 81/08', 'in_corso', [
                ['Raccogliere le firme di datore di lavoro, RSPP, RLS e Medico Competente sul documento.', true],
                ['Apporre data certa (PEC a sé stessi o marca temporale).', false],
                ['Archiviare la copia sottoscritta nel fascicolo della sicurezza.', false],
            ], date_offset('+20 days'));
        $nc($dvr, 'Formazione specifica rischio alto non documentata per 3 addetti',
            'Per tre addetti del reparto lavorazioni non risultano attestati di formazione specifica (12 ore, rischio alto).',
            'formazione', 'alta', 'Art. 37, c. 1 D.Lgs. 81/08; Accordo Stato-Regioni 21/12/2011', 'da_fare', [
                ['Verificare nei registri aziendali gli attestati dei tre lavoratori.', false],
                ['Iscrivere i lavoratori a un corso di formazione specifica da 12 ore.', false],
                ['Registrare gli attestati nel libretto formativo e nello scadenzario.', false],
            ], date_offset('+45 days'));
        $nc($dvr, 'Piano di emergenza ed evacuazione non aggiornato',
            'Il piano di emergenza non è stato rivisto dopo l\'ampliamento del capannone e non risultano registrate prove di evacuazione annuali.',
            'emergenze', 'media', 'Art. 43 e Art. 46 D.Lgs. 81/08; DM 02/09/2021', 'da_fare', [
                ['Aggiornare planimetrie, vie di esodo e punti di raccolta.', false],
                ['Eseguire una prova di evacuazione e redigere il verbale.', false],
                ['Formare e informare tutti i lavoratori sul piano aggiornato.', false],
            ], date_offset('+60 days'));
        $nc($antincendio, 'Attestato antincendio in scadenza: pianificare l\'aggiornamento',
            'L\'attestato dell\'addetto antincendio scade a breve; senza aggiornamento la squadra di emergenza risulterebbe scoperta.',
            'emergenze', 'media', 'Art. 37, c. 9 e Art. 18, c. 1 lett. b) D.Lgs. 81/08', 'da_fare', [
                ['Iscrivere l\'addetto al corso di aggiornamento antincendio.', false],
                ['Verificare che la squadra resti operativa durante l\'aggiornamento.', false],
            ], date_offset('+8 days'));
        $nc($dvr, 'Riunione periodica annuale non verbalizzata',
            'Non è presente il verbale della riunione periodica, obbligatoria per le aziende con più di 15 lavoratori.',
            'organizzazione', 'media', 'Art. 35 D.Lgs. 81/08', 'risolta', [
                ['Convocare datore di lavoro, RSPP, Medico Competente e RLS.', true],
                ['Redigere e far sottoscrivere il verbale.', true],
            ]);
        $nc($nomina, 'Nomina addetti primo soccorso priva di data e accettazione',
            'Le lettere di designazione degli addetti non riportano data né accettazione dell\'incarico.',
            'organizzazione', 'media', 'Art. 18, c. 1 lett. b) e Art. 43 D.Lgs. 81/08', 'risolta', [
                ['Rigenerare le lettere con data e firma per accettazione.', true],
            ]);
        $nc($dvr, 'Registro di consegna DPI non firmato dai lavoratori',
            'Manca la firma dei lavoratori sul registro di consegna dei dispositivi di protezione individuale.',
            'attrezzature', 'bassa', 'Art. 18, c. 1 lett. d) e Art. 77 D.Lgs. 81/08', 'risolta', [
                ['Far firmare il registro di consegna ai lavoratori.', true],
            ]);

        $pdo->commit();
        return $cid;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
