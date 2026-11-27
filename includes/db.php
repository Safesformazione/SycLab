<?php
/**
 * SycLab — accesso al database (PDO + prepared statements nativi).
 *
 * Nota: con ATTR_EMULATE_PREPARES=false lo stesso segnaposto con nome non può
 * comparire due volte nella stessa query, e i valori di LIMIT/OFFSET vanno
 * scritti come interi già castati (mai come parametri).
 */

declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = (array) config('db');
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $c['host'],
        (int) $c['port'],
        $c['name'],
        $c['charset'] ?? 'utf8mb4'
    );
    $pdo = new PDO($dsn, (string) $c['user'], (string) $c['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ]);
    // Allinea il fuso orario della sessione MySQL a quello di PHP, così
    // CURRENT_TIMESTAMP e le date calcolate in PHP coincidono.
    $offset = (new DateTimeImmutable('now'))->format('P');
    $pdo->exec("SET time_zone = '" . $offset . "'");
    return $pdo;
}

/** @return array<int,array<string,mixed>> */
function db_all(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** @return array<string,mixed>|null */
function db_one(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

/** Primo campo della prima riga (o null). */
function db_val(string $sql, array $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}

/** Esegue INSERT/UPDATE/DELETE; restituisce le righe coinvolte. */
function db_exec(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}

/** INSERT di una riga da array associativo; restituisce l'ID. I nomi colonna sono whitelisted dal chiamante. */
function db_insert(string $table, array $data): int
{
    $cols = array_keys($data);
    foreach ($cols as $c) {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', (string) $c)) {
            throw new InvalidArgumentException('Nome colonna non valido: ' . $c);
        }
    }
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES ('
        . implode(',', array_fill(0, count($cols), '?')) . ')';
    $st = db()->prepare($sql);
    $st->execute(array_values($data));
    return (int) db()->lastInsertId();
}
