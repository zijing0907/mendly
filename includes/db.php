<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/env.php';   // the settings in .env

// ---------------------------------------------------------------------
// Database configuration
// ---------------------------------------------------------------------
// The defaults match a stock XAMPP install: localhost, port 3306, user root,
// empty password. Everything else comes from .env (see .env.example).
$dbHost     = getenv('DB_HOST') ?: 'localhost';
$dbPort     = (int) (getenv('DB_PORT') ?: 3306);
$dbUsername = getenv('DB_USERNAME') ?: 'root';
$dbPassword = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : '';
$dbName     = getenv('DB_NAME') ?: 'mendly_db';

// On PHP 8.1+, mysqli throws an exception on connection/query failure by
// default, which skips our own error handling and shows a raw stack
// trace. This restores the classic behaviour (functions return false) so
// the checks below and in each page actually run.
mysqli_report(MYSQLI_REPORT_OFF);

$conn = mysqli_connect($dbHost, $dbUsername, $dbPassword, $dbName, $dbPort);

if (!$conn) {
    http_response_code(500);
    die(
        'Could not connect to the database: ' . e(mysqli_connect_error()) . '. '
        . 'Check the DB_* settings in your .env file (see .env.example) and '
        . 'that database/mendly-schema.sql has been imported.'
    );
}

// utf8mb4 so emoji in chat messages and reviews survive the round trip
mysqli_set_charset($conn, 'utf8mb4');

// Make the connection global even when this file is first loaded from
// inside a function (the "Remember me" check in auth.php does that).
$GLOBALS['conn'] = $conn;

// mysqli_prepare() returns false (not a mysqli_stmt) if the SQL fails to
// prepare, e.g. a typo in a column/table name. Routing every prepare
// through this helper means that failure surfaces as a clean JSON error
// instead of a fatal "call to a member function on false".
function prepareOrFail(mysqli $conn, string $sql): mysqli_stmt
{
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt === false) {
        http_response_code(500);
        echo json_encode(['error' => 'Database query failed to prepare: ' . mysqli_error($conn)]);
        exit;
    }
    return $stmt;
}

// One statement with its values. What goes wrong is an exception here, so that a
// transaction stops at once and a page can say it in its own words.
function runSql(mysqli $conn, string $sql, array $values = []): mysqli_stmt
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        throw new RuntimeException(mysqli_error($conn), mysqli_errno($conn));
    }
    if (!mysqli_stmt_execute($stmt, $values ?: null)) {
        throw new RuntimeException(mysqli_stmt_error($stmt), mysqli_stmt_errno($stmt));
    }
    return $stmt;
}

// The rows of a query
function allRows(mysqli $conn, string $sql, array $values = []): array
{
    return mysqli_fetch_all(mysqli_stmt_get_result(runSql($conn, $sql, $values)), MYSQLI_ASSOC);
}

// "?, ?, ?" for an IN () with these values
function marksFor(array $values): string
{
    return implode(', ', array_fill(0, count($values), '?'));
}

// Everything that $work does is saved, or nothing of it. Two people who change the same rows
// at the same moment can block each other. The database then stops one of them (error 1213),
// who simply starts again.
function inTransaction(mysqli $conn, callable $work): mixed
{
    for ($try = 1; ; $try++) {
        mysqli_begin_transaction($conn);
        try {
            $result = $work();
            if (!mysqli_commit($conn)) {
                throw new RuntimeException(mysqli_error($conn), mysqli_errno($conn));
            }
            return $result;
        } catch (Throwable $problem) {
            mysqli_rollback($conn);
            if ($problem->getCode() !== 1213 || $try === 3) {
                throw $problem;
            }
        }
    }
}

// Has an admin approved this expert yet? Customers only see approved experts
// and their services (see admin/experts.php), so an expert still under review
// must not be told that a service is live.
// Returns approval_status and rejection_reason, and whether the expert takes new requests.
function expertApproval(mysqli $conn, int $expertId): ?array
{
    $stmt = prepareOrFail($conn, "SELECT approval_status, rejection_reason, accepting_requests FROM experts WHERE expert_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $expertId);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}
