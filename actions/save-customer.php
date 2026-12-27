<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/passwords.php';
require_once __DIR__ . '/../includes/locations.php';

// Only accept form submissions, not direct visits
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url('pages/register-customer.php'));
    exit;
}

// Collect and trim the submitted fields
$fullName = trim($_POST['fullName'] ?? '');
$email    = trim($_POST['email'] ?? '');
$phone    = trim($_POST['phone'] ?? '');
$state    = trim($_POST['state'] ?? '');
$city     = trim($_POST['city'] ?? '');
$password = $_POST['password'] ?? '';
$confirm  = $_POST['confirmPassword'] ?? '';

// If something is wrong, the page shows the details again instead of an empty
// form. Not the passwords: those never leave this script.
$_SESSION['sign_up'] = array_map(
    fn (string $detail): string => mb_substr($detail, 0, 255),
    ['fullName' => $fullName, 'email' => $email, 'phone' => $phone, 'state' => $state, 'city' => $city]
);

// Basic server-side validation (the form already validates on the client,
// this is the safety net in case someone bypasses it)
if (
    $fullName === '' || $email === '' || $phone === '' || $state === '' || $city === ''
    || $password === '' || $confirm === ''
) {
    header('Location: ' . url('pages/register-customer.php?error=missing_fields'));
    exit;
}

if (!isFullName($fullName)) {
    header('Location: ' . url('pages/register-customer.php?error=invalid_name'));
    exit;
}

if (!isEmailAddress($email)) {
    header('Location: ' . url('pages/register-customer.php?error=invalid_email'));
    exit;
}

$phone = phoneNumber($phone, true); // the form has a fixed +60
if ($phone === null) {
    header('Location: ' . url('pages/register-customer.php?error=invalid_phone'));
    exit;
}

if (!isCityInState($city, $state)) {
    header('Location: ' . url('pages/register-customer.php?error=invalid_location'));
    exit;
}

if ($passwordError = newPasswordError($password, [$fullName, $email])) {
    header('Location: ' . url('pages/register-customer.php?error=' . $passwordError));
    exit;
}

if ($password !== $confirm) {
    header('Location: ' . url('pages/register-customer.php?error=password_mismatch'));
    exit;
}

if (empty($_POST['terms'])) {
    header('Location: ' . url('pages/register-customer.php?error=missing_terms'));
    exit;
}

// Check whether this email is already registered (as a customer or an expert)
$checkStmt = mysqli_prepare($conn, "SELECT customer_id FROM customers WHERE email = ?");
mysqli_stmt_bind_param($checkStmt, 's', $email);
mysqli_stmt_execute($checkStmt);
mysqli_stmt_store_result($checkStmt);

$emailTaken = mysqli_stmt_num_rows($checkStmt) > 0;
mysqli_stmt_close($checkStmt);

if (!$emailTaken) {
    $checkExpertStmt = mysqli_prepare($conn, "SELECT expert_id FROM experts WHERE email = ?");
    mysqli_stmt_bind_param($checkExpertStmt, 's', $email);
    mysqli_stmt_execute($checkExpertStmt);
    mysqli_stmt_store_result($checkExpertStmt);

    $emailTaken = mysqli_stmt_num_rows($checkExpertStmt) > 0;
    mysqli_stmt_close($checkExpertStmt);
}

if ($emailTaken) {
    header('Location: ' . url('pages/register-customer.php?error=duplicate_email'));
    exit;
}

// Never store plain-text passwords — hash it first
$hashedPassword = hashPassword($password);

// Insert the new customer account. A profile photo can be added in My Account.
$insertStmt = mysqli_prepare(
    $conn,
    "INSERT INTO customers (full_name, email, phone, state, city, password)
     VALUES (?, ?, ?, ?, ?, ?)"
);

mysqli_stmt_bind_param(
    $insertStmt,
    'ssssss',
    $fullName,
    $email,
    $phone,
    $state,
    $city,
    $hashedPassword
);

if (mysqli_stmt_execute($insertStmt)) {
    mysqli_stmt_close($insertStmt);
    mysqli_close($conn);

    unset($_SESSION['sign_up']);
    header('Location: ' . url('pages/login.php?registered=1'));
    exit;
} else {
    mysqli_stmt_close($insertStmt);
    mysqli_close($conn);

    header('Location: ' . url('pages/register-customer.php?error=server_error'));
    exit;
}
