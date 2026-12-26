<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/passwords.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url('pages/forgot-password.php'));
    exit;
}

$token              = $_POST['token'] ?? '';
$newPassword        = $_POST['newPassword'] ?? '';
$confirmNewPassword = $_POST['confirmNewPassword'] ?? '';

if ($newPassword === '' || $confirmNewPassword === '') {
    header('Location: ' . url('pages/reset-password.php?token=' . urlencode($token) . '&error=missing_fields'));
    exit;
}

// Look at the token again, even though pages/reset-password.php already did:
// never trust a value just because it was in a previous page's form.
$account = resetLinkAccount($conn, $token);

if (!$account) {
    header('Location: ' . url('pages/reset-password.php?token=' . urlencode($token) . '&error=invalid_token'));
    exit;
}

if ($passwordError = newPasswordError($newPassword, [
    $account['full_name'], $account['business_name'], $account['email'],
])) {
    header('Location: ' . url('pages/reset-password.php?token=' . urlencode($token) . '&error=' . $passwordError));
    exit;
}

if ($newPassword !== $confirmNewPassword) {
    header('Location: ' . url('pages/reset-password.php?token=' . urlencode($token) . '&error=password_mismatch'));
    exit;
}

$hashedPassword = hashPassword($newPassword);

if ($account['role'] === 'expert') {
    $updateStmt = mysqli_prepare($conn, "UPDATE experts SET password = ? WHERE expert_id = ?");
} else {
    $updateStmt = mysqli_prepare($conn, "UPDATE customers SET password = ? WHERE customer_id = ?");
}

mysqli_stmt_bind_param($updateStmt, 'si', $hashedPassword, $account['id']);

if (mysqli_stmt_execute($updateStmt)) {
    mysqli_stmt_close($updateStmt);

    // Password was reset (maybe because the account was compromised):
    // log out every "Remember me" device. Sessions that are still open end
    // by themselves, because their password isn't the current one any more.
    forgetAllLogins($conn, $account['role'], (int) $account['id']);

    // This link and every older one are used up
    cancelResetLinks($conn, $account['role'], $account['email']);

    mysqli_close($conn);

    header('Location: ' . url('pages/login.php?reset=1'));
    exit;
} else {
    mysqli_stmt_close($updateStmt);
    mysqli_close($conn);

    header('Location: ' . url('pages/reset-password.php?token=' . urlencode($token) . '&error=server_error'));
    exit;
}
?>
