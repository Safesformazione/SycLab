<?php
/**
 * SycLab — autenticazione del professionista (e di eventuali collaboratori di studio).
 *
 * Modello: NON c'è registrazione pubblica. Il primo account si crea una sola volta
 * da setup.php (protetto dal codice di installazione in config.php). Chi si
 * autentica ha accesso a tutti i clienti.
 */

declare(strict_types=1);

// ================================================================== utente

/** @return array<string,mixed>|null */
function auth_user(): ?array
{
    static $cache = [];
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) {
        return null;
    }
    if (!array_key_exists($uid, $cache)) {
        $cache[$uid] = db_one('SELECT id, name, email FROM users WHERE id = ? AND is_active = 1', [$uid]);
    }
    if ($cache[$uid] === null) {
        // utente disattivato o cancellato: chiude la sessione
        auth_logout(false);
        return null;
    }
    return $cache[$uid];
}

function users_exist(): bool
{
    return db_val('SELECT 1 FROM users LIMIT 1') !== null;
}

function require_login(): array
{
    $user = auth_user();
    if ($user === null) {
        $back = $_SERVER['REQUEST_URI'] ?? '';
        redirect(url('login.php', $back !== '' ? ['next' => $back] : []));
    }
    // Pagine con dati dei clienti: mai in cache del browser/proxy.
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    return $user;
}

/** Per le pagine di login/setup: se già autenticato → panoramica clienti. */
function redirect_if_logged_in(): void
{
    if (auth_user() !== null) {
        redirect(url('clients.php'));
    }
}

function validate_password(string $pw): ?string
{
    $min = (int) config('security.password_min_len', 10);
    if (mb_strlen($pw) < $min) {
        return "La password deve contenere almeno $min caratteri.";
    }
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) {
        return 'La password deve contenere almeno una lettera e un numero.';
    }
    if (strlen($pw) > 200) {
        return 'Password troppo lunga.';
    }
    return null;
}

/**
 * Installazione iniziale: crea il primo utente, UNA SOLA VOLTA.
 * Richiede il codice di installazione definito in config.php (security.setup_code),
 * così nessun estraneo può impossessarsi di un'installazione appena caricata.
 *
 * @return array{errors:array<string,string>,user_id:int}
 */
function auth_setup(array $in): array
{
    $errors = [];
    $name  = trim((string) ($in['name'] ?? ''));
    $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
    $pw    = (string) ($in['password'] ?? '');
    $pw2   = (string) ($in['password2'] ?? '');
    $code  = (string) ($in['setup_code'] ?? '');
    $expected = (string) config('security.setup_code', '');

    if ($expected === '' || str_starts_with($expected, 'CAMBIA_')) {
        $errors['setup_code'] = 'Imposta prima un codice di installazione in config.php (security.setup_code).';
    } elseif (!hash_equals($expected, $code)) {
        $errors['setup_code'] = 'Codice di installazione errato.';
    }
    if ($name === '' || mb_strlen($name) > 120) {
        $errors['name'] = 'Inserisci il tuo nome e cognome.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        $errors['email'] = 'Inserisci un indirizzo e-mail valido.';
    }
    if (($err = validate_password($pw)) !== null) {
        $errors['password'] = $err;
    } elseif ($pw !== $pw2) {
        $errors['password2'] = 'Le due password non coincidono.';
    }
    if ($errors) {
        return ['errors' => $errors, 'user_id' => 0];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Blocca la tabella vuota/non vuota: due richieste concorrenti non creano due admin.
        $count = (int) db_val('SELECT COUNT(*) FROM users FOR UPDATE');
        if ($count > 0) {
            $pdo->rollBack();
            return ['errors' => ['setup_code' => 'L\'installazione è già stata completata.'], 'user_id' => 0];
        }
        $userId = db_insert('users', [
            'name'          => $name,
            'email'         => $email,
            'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
        ]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    }
    return ['errors' => [], 'user_id' => $userId];
}

/** Apre la sessione per l'utente (con rigenerazione ID anti session-fixation). */
function auth_start_session_for(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    unset($_SESSION['client_id'], $_SESSION['csrf']);
    db_exec('UPDATE users SET last_login_at = NOW(), last_login_ip = ?, failed_logins = 0, locked_until = NULL WHERE id = ?', [client_ip(), $userId]);
}

/**
 * Tenta il login. Restituisce un messaggio d'errore, oppure null se riuscito.
 * Il messaggio è volutamente generico e il tempo di risposta è simile anche
 * per e-mail inesistenti.
 */
function auth_login(string $email, string $password): ?string
{
    $generic = 'Credenziali non valide oppure account temporaneamente bloccato.';
    $email = mb_strtolower(trim($email));

    $u = db_one('SELECT id, password_hash, is_active, failed_logins, locked_until FROM users WHERE email = ?', [$email]);
    if ($u === null) {
        // Stesso costo computazionale di un login reale: nessuna differenza di tempo
        // che riveli se l'e-mail esiste.
        password_verify($password, password_hash('syclab-dummy', PASSWORD_DEFAULT));
        return $generic;
    }
    if (!$u['is_active']) {
        return $generic;
    }
    if ($u['locked_until'] !== null && strtotime((string) $u['locked_until']) > time()) {
        return $generic;
    }
    if (!password_verify($password, (string) $u['password_hash'])) {
        $max   = (int) config('security.max_failed_logins', 5);
        $fails = (int) $u['failed_logins'] + 1;
        if ($fails >= $max) {
            $lock = (int) config('security.lockout_minutes', 15);
            db_exec('UPDATE users SET failed_logins = 0, locked_until = DATE_ADD(NOW(), INTERVAL ' . $lock . ' MINUTE) WHERE id = ?', [$u['id']]);
        } else {
            db_exec('UPDATE users SET failed_logins = ? WHERE id = ?', [$fails, $u['id']]);
        }
        return $generic;
    }
    if (password_needs_rehash((string) $u['password_hash'], PASSWORD_DEFAULT)) {
        db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    auth_start_session_for((int) $u['id']);
    return null;
}

function auth_logout(bool $redirect = true): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600, 'path' => $p['path'], 'domain' => $p['domain'],
                'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
        session_destroy();
    }
    if ($redirect) {
        redirect(url('login.php'));
    }
}
