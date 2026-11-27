-- ============================================================================
--  SycLab — Gestione automatizzata sicurezza sul lavoro (D.Lgs. 81/2008)
--  Schema database — MySQL 5.7+ / MariaDB 10.3+  (compatibile con Aruba Linux)
--
--  IMPORT: phpMyAdmin → seleziona il database creato nel pannello Aruba →
--          scheda "Importa" → scegli questo file → Esegui.
--  Il file NON contiene CREATE DATABASE / USE: su hosting condiviso il database
--  esiste già e ha un nome assegnato dal provider.
--  Lo script è idempotente (CREATE TABLE IF NOT EXISTS): puoi reimportarlo senza
--  perdere dati. Per un reset totale usa il blocco DROP in fondo (commentato).
--
--  Convenzioni:
--   • Charset utf8mb4 / collation utf8mb4_unicode_ci, motore InnoDB (FK + transazioni).
--   • Ogni dato "di business" è legato a company_id → isolamento multi-tenant.
--   • Lo stato semaforo delle scadenze (scaduto / in scadenza / valido) NON è
--     memorizzato: si calcola a runtime da deadlines.due_date.
--   • Colonne JSON salvate come LONGTEXT per massima compatibilità (si usano
--     json_encode/json_decode lato PHP).
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
--  1. users — account di accesso (azienda cliente oppure consulente RSPP)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`                 INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `name`               VARCHAR(120)     NOT NULL,
  `email`              VARCHAR(190)     NOT NULL,
  `password_hash`      VARCHAR(255)     NOT NULL COMMENT 'password_hash(PASSWORD_DEFAULT)',
  `account_type`       ENUM('azienda','consulente') NOT NULL DEFAULT 'azienda'
                       COMMENT 'consulente = RSPP/studio che gestisce più aziende',
  `is_active`          TINYINT(1)       NOT NULL DEFAULT 1,
  `is_admin`           TINYINT(1)       NOT NULL DEFAULT 0 COMMENT 'super-admin della piattaforma',
  `failed_logins`      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until`       DATETIME         NULL DEFAULT NULL COMMENT 'blocco temporaneo anti brute-force',
  `reset_token_hash`   CHAR(64)         NULL DEFAULT NULL COMMENT 'sha256 del token di reset password',
  `reset_expires_at`   DATETIME         NULL DEFAULT NULL,
  `last_login_at`      DATETIME         NULL DEFAULT NULL,
  `last_login_ip`      VARCHAR(45)      NULL DEFAULT NULL,
  `created_at`         DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`         DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_reset` (`reset_token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  2. companies — "workspace" aziendali (tenant)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `companies` (
  `id`                 INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `created_by`         INT UNSIGNED     NULL DEFAULT NULL,
  `ragione_sociale`    VARCHAR(190)     NOT NULL,
  `partita_iva`        VARCHAR(16)      NULL DEFAULT NULL,
  `codice_fiscale`     VARCHAR(16)      NULL DEFAULT NULL,
  `codice_ateco`       VARCHAR(12)      NULL DEFAULT NULL,
  `settore`            VARCHAR(120)     NULL DEFAULT NULL,
  `classe_rischio`     ENUM('basso','medio','alto') NOT NULL DEFAULT 'medio'
                       COMMENT 'Classificazione Accordo Stato-Regioni (formazione specifica)',
  `num_dipendenti`     SMALLINT UNSIGNED NULL DEFAULT NULL,
  `indirizzo`          VARCHAR(190)     NULL DEFAULT NULL,
  `cap`                VARCHAR(10)      NULL DEFAULT NULL,
  `citta`              VARCHAR(100)     NULL DEFAULT NULL,
  `provincia`          CHAR(2)          NULL DEFAULT NULL,
  `email_referente`    VARCHAR(190)     NULL DEFAULT NULL,
  `is_demo`            TINYINT(1)       NOT NULL DEFAULT 0 COMMENT '1 = azienda creata da seed_demo.php',
  `created_at`         DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`         DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_companies_created_by` (`created_by`),
  KEY `idx_companies_piva` (`partita_iva`),
  CONSTRAINT `fk_companies_creator` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  2b. company_users — appartenenza utente ⇄ azienda (N:N, multi-workspace)
--      Un consulente RSPP può gestire molte aziende; un'azienda può avere
--      più utenti (titolare, HR, RSPP interno...).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `company_users` (
  `company_id`  INT UNSIGNED NOT NULL,
  `user_id`     INT UNSIGNED NOT NULL,
  `role`        ENUM('owner','admin','member','viewer') NOT NULL DEFAULT 'member',
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`company_id`,`user_id`),
  KEY `idx_cu_user` (`user_id`),
  CONSTRAINT `fk_cu_company` FOREIGN KEY (`company_id`)
    REFERENCES `companies` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_cu_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  3. documents — file caricati + metadati estratti dall'AI
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `documents` (
  `id`               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `company_id`       INT UNSIGNED  NOT NULL,
  `uploaded_by`      INT UNSIGNED  NULL DEFAULT NULL,

  -- File fisico (in /uploads, mai raggiungibile direttamente via URL)
  `original_name`    VARCHAR(255)  NOT NULL,
  `stored_name`      VARCHAR(80)   NOT NULL COMMENT 'nome casuale su disco (hex + estensione)',
  `extension`        VARCHAR(10)   NOT NULL,
  `mime_type`        VARCHAR(100)  NOT NULL,
  `file_size`        INT UNSIGNED  NOT NULL DEFAULT 0 COMMENT 'byte',
  `file_hash`        CHAR(64)      NOT NULL COMMENT 'sha256 contenuto: evita doppioni',

  -- Classificazione AI
  `doc_type`         ENUM('dvr','nomina','attestato_formazione','idoneita_sanitaria','altro')
                     NOT NULL DEFAULT 'altro',
  `doc_subtype`      VARCHAR(60)   NULL DEFAULT NULL
                     COMMENT 'es. rspp, medico_competente, rls, antincendio, primo_soccorso, lavoratore, preposto...',
  `title`            VARCHAR(255)  NULL DEFAULT NULL COMMENT 'titolo leggibile proposto dall''AI',

  -- Metadati chiave estratti
  `subject_name`     VARCHAR(190)  NULL DEFAULT NULL COMMENT 'nominativo lavoratore / figura',
  `subject_role`     VARCHAR(120)  NULL DEFAULT NULL COMMENT 'ruolo / mansione / incarico',
  `issue_date`       DATE          NULL DEFAULT NULL,
  `expiry_date`      DATE          NULL DEFAULT NULL,
  `expiry_computed`  TINYINT(1)    NOT NULL DEFAULT 0 COMMENT '1 = scadenza calcolata da normativa, non esplicita nel documento',
  `prescriptions`    TEXT          NULL DEFAULT NULL COMMENT 'prescrizioni / limitazioni (es. idoneità con limitazioni)',

  -- Esito analisi
  `analysis_status`  ENUM('pending','processing','completed','failed') NOT NULL DEFAULT 'pending',
  `analysis_error`   VARCHAR(500)  NULL DEFAULT NULL,
  `ai_provider`      VARCHAR(20)   NULL DEFAULT NULL COMMENT 'gemini | openai',
  `ai_model`         VARCHAR(60)   NULL DEFAULT NULL,
  `ai_confidence`    DECIMAL(4,3)  NULL DEFAULT NULL COMMENT '0.000 – 1.000',
  `ai_summary`       TEXT          NULL DEFAULT NULL,
  `ai_result_json`   LONGTEXT      NULL DEFAULT NULL COMMENT 'risposta JSON integrale dell''AI (metadati + audit)',
  `tokens_in`        INT UNSIGNED  NULL DEFAULT NULL,
  `tokens_out`       INT UNSIGNED  NULL DEFAULT NULL,
  `analyzed_at`      DATETIME      NULL DEFAULT NULL,

  `is_demo`          TINYINT(1)    NOT NULL DEFAULT 0,
  `created_at`       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_documents_stored` (`stored_name`),
  KEY `idx_documents_company_type`   (`company_id`,`doc_type`),
  KEY `idx_documents_company_status` (`company_id`,`analysis_status`),
  KEY `idx_documents_company_hash`   (`company_id`,`file_hash`),
  KEY `idx_documents_company_date`   (`company_id`,`created_at`),
  KEY `idx_documents_uploader`       (`uploaded_by`),
  CONSTRAINT `fk_documents_company` FOREIGN KEY (`company_id`)
    REFERENCES `companies` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_documents_uploader` FOREIGN KEY (`uploaded_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  4. non_conformities — lacune rilevate dall'audit AI (D.Lgs. 81/2008)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `non_conformities` (
  `id`               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `company_id`       INT UNSIGNED  NOT NULL,
  `document_id`      INT UNSIGNED  NULL DEFAULT NULL COMMENT 'documento che l''ha originata (se cancellato resta la NC)',
  `source`           ENUM('ai','manual') NOT NULL DEFAULT 'ai',

  `title`            VARCHAR(255)  NOT NULL,
  `description`      TEXT          NOT NULL,
  `category`         VARCHAR(60)   NULL DEFAULT NULL
                     COMMENT 'valutazione_rischi | formazione | sorveglianza_sanitaria | emergenze | organizzazione | attrezzature | altro',
  `severity`         ENUM('critica','alta','media','bassa') NOT NULL DEFAULT 'media',
  `legal_reference`  VARCHAR(255)  NOT NULL COMMENT 'es. "Art. 28 D.Lgs. 81/08"',

  -- Piano di miglioramento: array JSON di step
  --   [{"step":1,"action":"...","done":false}, ...]
  `action_plan`      LONGTEXT      NULL DEFAULT NULL,
  `status`           ENUM('da_fare','in_corso','risolta') NOT NULL DEFAULT 'da_fare',
  `target_date`      DATE          NULL DEFAULT NULL COMMENT 'data obiettivo di risoluzione',
  `notes`            TEXT          NULL DEFAULT NULL COMMENT 'note dell''utente',
  `resolved_at`      DATETIME      NULL DEFAULT NULL,
  `resolved_by`      INT UNSIGNED  NULL DEFAULT NULL,

  `fingerprint`      CHAR(40)      NULL DEFAULT NULL
                     COMMENT 'sha1(titolo normalizzato + riferimento): evita duplicati su ri-analisi',
  `is_demo`          TINYINT(1)    NOT NULL DEFAULT 0,
  `created_at`       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_nc_fingerprint` (`company_id`,`fingerprint`),
  KEY `idx_nc_company_status`   (`company_id`,`status`),
  KEY `idx_nc_company_severity` (`company_id`,`severity`),
  KEY `idx_nc_document`         (`document_id`),
  KEY `idx_nc_resolved_by`      (`resolved_by`),
  CONSTRAINT `fk_nc_company` FOREIGN KEY (`company_id`)
    REFERENCES `companies` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_nc_document` FOREIGN KEY (`document_id`)
    REFERENCES `documents` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_nc_resolved_by` FOREIGN KEY (`resolved_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  5. deadlines — scadenzario (popolato automaticamente dai documenti)
--     Un documento può generare più scadenze (es. un PDF con più attestati).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `deadlines` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `company_id`     INT UNSIGNED  NOT NULL,
  `document_id`    INT UNSIGNED  NULL DEFAULT NULL,
  `source`         ENUM('ai','manual') NOT NULL DEFAULT 'ai',

  `deadline_type`  VARCHAR(50)   NOT NULL DEFAULT 'altro'
                   COMMENT 'formazione_lavoratori | formazione_preposto | formazione_dirigente | formazione_rls | antincendio | primo_soccorso | idoneita_sanitaria | revisione_dvr | nomina | attrezzature | altro',
  `title`          VARCHAR(255)  NOT NULL,
  `subject_name`   VARCHAR(190)  NULL DEFAULT NULL COMMENT 'persona / figura interessata',
  `issue_date`     DATE          NULL DEFAULT NULL,
  `due_date`       DATE          NOT NULL,
  `is_computed`    TINYINT(1)    NOT NULL DEFAULT 0 COMMENT '1 = data calcolata da normativa',
  `legal_basis`    VARCHAR(255)  NULL DEFAULT NULL COMMENT 'es. "Accordo Stato-Regioni 21/12/2011 — aggiornamento quinquennale"',

  `status`         ENUM('attiva','rinnovata','archiviata') NOT NULL DEFAULT 'attiva'
                   COMMENT 'rinnovata/archiviata = esclusa da semafori, KPI e alert',
  `notes`          TEXT          NULL DEFAULT NULL,
  `is_demo`        TINYINT(1)    NOT NULL DEFAULT 0,
  `created_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_deadlines_company_due`    (`company_id`,`status`,`due_date`),
  KEY `idx_deadlines_company_type`   (`company_id`,`deadline_type`),
  KEY `idx_deadlines_document`       (`document_id`),
  KEY `idx_deadlines_due`            (`due_date`),
  CONSTRAINT `fk_deadlines_company` FOREIGN KEY (`company_id`)
    REFERENCES `companies` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_deadlines_document` FOREIGN KEY (`document_id`)
    REFERENCES `documents` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  6. notification_settings — preferenze alert (una riga per azienda)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notification_settings` (
  `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `company_id`      INT UNSIGNED  NOT NULL,
  `alerts_enabled`  TINYINT(1)    NOT NULL DEFAULT 1,
  `alert_days`      VARCHAR(60)   NOT NULL DEFAULT '60,30,7'
                    COMMENT 'soglie in giorni prima della scadenza, separate da virgola',
  `notify_overdue`  TINYINT(1)    NOT NULL DEFAULT 1 COMMENT 'avvisa anche quando una scadenza risulta scaduta',
  `warning_days`    SMALLINT UNSIGNED NOT NULL DEFAULT 60
                    COMMENT 'entro quanti giorni una scadenza diventa ambra nello scadenzario',
  `recipients`      TEXT          NULL DEFAULT NULL
                    COMMENT 'e-mail destinatarie extra, separate da virgola (oltre agli utenti owner/admin)',
  `notify_members`  TINYINT(1)    NOT NULL DEFAULT 1 COMMENT 'invia anche a owner/admin dell''azienda',
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notif_company` (`company_id`),
  CONSTRAINT `fk_notif_company` FOREIGN KEY (`company_id`)
    REFERENCES `companies` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  6b. notification_log — registro degli alert (idempotenza di cron_alerts.php)
--      La chiave univoca (scadenza, soglia, data scadenza) garantisce che lo
--      stesso avviso non parta due volte, e che uno spostamento della scadenza
--      riattivi automaticamente gli avvisi. threshold_days = 0 → scaduta.
--      channel 'log' = modalità MVP senza invio reale.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notification_log` (
  `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `company_id`      INT UNSIGNED  NOT NULL,
  `deadline_id`     INT UNSIGNED  NOT NULL,
  `threshold_days`  SMALLINT      NOT NULL,
  `due_date`        DATE          NOT NULL COMMENT 'snapshot della scadenza al momento dell''invio',
  `channel`         ENUM('smtp','mail','log') NOT NULL DEFAULT 'log',
  `recipients`      TEXT          NULL DEFAULT NULL,
  `status`          ENUM('sent','failed','logged') NOT NULL DEFAULT 'logged',
  `error`           VARCHAR(500)  NULL DEFAULT NULL,
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notiflog_once` (`deadline_id`,`threshold_days`,`due_date`),
  KEY `idx_notiflog_company` (`company_id`,`created_at`),
  CONSTRAINT `fk_notiflog_company` FOREIGN KEY (`company_id`)
    REFERENCES `companies` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_notiflog_deadline` FOREIGN KEY (`deadline_id`)
    REFERENCES `deadlines` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
--  RESET TOTALE (distruttivo!) — decommentare solo per ripartire da zero.
-- ============================================================================
-- SET FOREIGN_KEY_CHECKS = 0;
-- DROP TABLE IF EXISTS `notification_log`, `notification_settings`, `deadlines`,
--                      `non_conformities`, `documents`, `company_users`,
--                      `companies`, `users`;
-- SET FOREIGN_KEY_CHECKS = 1;
