<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

if (!isset($_SESSION['user_id'])) {
    if (wantsJson()) {
        answerJson(fn() => throw new Refusal('Please log in first.', 401));
    }
    header('Location: ' . url('pages/login.php'));
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/uploads.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url('pages/profile.php'));
    exit;
}

$userId   = (int) $_SESSION['user_id'];
$role     = $_SESSION['role'] ?? 'customer';
$password = $_POST['deletePassword'] ?? '';

// An expert can go as soon as nothing is open any more, and the repairs of their customers stay.
// "check" only asks whether that is possible now.
if ($role === 'expert') {
    require_once __DIR__ . '/../includes/expert-account.php';
    answerForm('delete', fn(): array => isset($_POST['check'])
        ? ['blocked' => whyNotDelete($conn, sentBy('expert'))]
        : deleteExpert($conn, sentBy('expert')));
}

if ($password === '') {
    header('Location: ' . url('pages/profile.php?delete_error=missing_password'));
    exit;
}

// Look up the current password hash to confirm it's really them
$stmt = mysqli_prepare($conn, "SELECT password FROM customers WHERE customer_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$account = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$account || !password_verify($password, $account['password'])) {
    mysqli_close($conn);
    header('Location: ' . url('pages/profile.php?delete_error=wrong_password'));
    exit;
}

// Don't allow deletion if there's repair history tied to this account —
// deleting it silently would lose that record for the expert they worked with.
$checkStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM repair_requests WHERE customer_id = ?");

mysqli_stmt_bind_param($checkStmt, 'i', $userId);
mysqli_stmt_execute($checkStmt);
$requestCount = mysqli_fetch_assoc(mysqli_stmt_get_result($checkStmt))['total'];
mysqli_stmt_close($checkStmt);

if ($requestCount > 0) {
    mysqli_close($conn);
    header('Location: ' . url('pages/profile.php?delete_error=has_requests'));
    exit;
}

// The files that go with the account: what was sent in its chats
$files = chatUploads($conn, $role, $userId);

// Clear to delete — favorites cascade automatically via their foreign keys, so
// this is the only DELETE statement needed.
$deleteStmt = mysqli_prepare($conn, "DELETE FROM customers WHERE customer_id = ?");
mysqli_stmt_bind_param($deleteStmt, 'i', $userId);

if (mysqli_stmt_execute($deleteStmt)) {
    forgetAllLogins($conn, $role, $userId);
    forgetLogin($conn);
    deleteUploads($conn, $files);

    mysqli_stmt_close($deleteStmt);
    mysqli_close($conn);

    session_unset();
    session_destroy();

    header('Location: ' . url('pages/login.php?deleted=1'));
    exit;
} else {
    mysqli_stmt_close($deleteStmt);
    mysqli_close($conn);

    header('Location: ' . url('pages/profile.php?delete_error=server_error'));
    exit;
}
?>
