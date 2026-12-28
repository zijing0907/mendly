<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/passwords.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/forgot-password.php');
}

// Anything that isn't text ("token[]=x") counts as not filled in
[$token, $newPassword, $confirmNewPassword] = array_map(
    fn ($name) => is_string($_POST[$name] ?? null) ? $_POST[$name] : '',
    ['token', 'newPassword', 'confirmNewPassword']
);

function backWithError(string $token, string $error): never
{
    redirect('pages/reset-password.php?token=' . urlencode($token) . '&error=' . $error);
}

// Look at the token again, even though pages/reset-password.php already did:
// never trust a value just because it was in a previous page's form.
$account = resetLinkAccount($conn, $token);

if (!$account) {
    backWithError($token, 'invalid_token');
}

if ($newPassword === '' || $confirmNewPassword === '') {
    backWithError($token, 'missing_fields');
}

if ($passwordError = newPasswordError($newPassword, [
    $account['full_name'], $account['business_name'], $account['email'],
])) {
    backWithError($token, $passwordError);
}

if ($newPassword !== $confirmNewPassword) {
    backWithError($token, 'password_mismatch');
}

$hashedPassword = hashPassword($newPassword);

if ($account['role'] === 'expert') {
    $updateStmt = mysqli_prepare($conn, "UPDATE experts SET password = ? WHERE expert_id = ?");
} else {
    $updateStmt = mysqli_prepare($conn, "UPDATE customers SET password = ? WHERE customer_id = ?");
}

mysqli_stmt_bind_param($updateStmt, 'si', $hashedPassword, $account['id']);

if (!mysqli_stmt_execute($updateStmt)) {
    backWithError($token, 'server_error');
}
mysqli_stmt_close($updateStmt);

// Password was reset (maybe because the account was compromised):
// log out every "Remember me" device. Sessions that are still open end
// by themselves, because their password isn't the current one any more.
forgetAllLogins($conn, $account['role'], (int) $account['id']);

// This link and every older one are used up
cancelResetLinks($conn, $account['role'], $account['email']);

mysqli_close($conn);

// Step 4 is only for somebody who has just done this. They aren't logged in yet.
unset($_SESSION['reset_request'], $_SESSION['reset_typed']);
$_SESSION['reset_done'] = time();
redirect('pages/reset-password.php?done=1');
