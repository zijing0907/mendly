<?php
// Sign-in page for the admin area. Admin accounts live in their own
// `admins` table and are tracked with $_SESSION['admin_id'], separate from
// customer/expert logins.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/login-guard.php';

if (isset($_SESSION['admin_id'])) {
    header('Location: inquiries.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sentText('username');
    $password = sentPassword('password');
    $isDemo   = $password === DEMO_PASSWORD && !isDevelopment();

    // Same brute-force protection as the customer login (includes/login-guard.php)
    $waitMinutes = loginLockedMinutes('admin', $username);

    $admin = null;
    if ($waitMinutes === 0) {
        $stmt = mysqli_prepare($conn, "SELECT admin_id, username, password FROM admins WHERE username = ?");
        mysqli_stmt_bind_param($stmt, 's', $username);
        mysqli_stmt_execute($stmt);
        $admin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    }

    $passwordOk = $waitMinutes === 0 && passwordMatches($password, $admin['password'] ?? null) && !$isDemo;
    if ($waitMinutes === 0) {
        recordLoginAttempt('admin', $username, $passwordOk);
    }

    if ($passwordOk) {
        // New session ID on privilege change, so a pre-planted session
        // cookie can't be reused to ride along on this login.
        session_regenerate_id(true);
        $_SESSION['admin_id']       = (int) $admin['admin_id'];
        $_SESSION['admin_username'] = $admin['username'];
        $_SESSION['admin_key']      = loginKey($admin['password']);
        header('Location: inquiries.php');
        exit;
    }

    // Anybody can read the demo password on GitHub, so this is no secret, whoever tries it
    $error = $isDemo && $waitMinutes === 0
        ? 'The demo password only works on your own computer, with APP_ENV=development in the .env file.'
        : ($waitMinutes > 0
        ? "Too many failed attempts. Please wait {$waitMinutes} minute" . ($waitMinutes === 1 ? '' : 's') . '.'
        : 'Incorrect username or password.');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login | Mendly</title>
    <link rel="stylesheet" href="../<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/admin.css'); ?>">
</head>

<body>
    <main class="admin-login">
        <form method="post" action="login.php" class="sewn">
            <?php echo csrfField(); ?>
            <h1>Mendly Admin</h1>

            <?php if ($error): ?>
                <div class="message message-error" role="alert">
                    <?php echo icon('alert-circle'); ?>
                    <p><?php echo e($error); ?></p>
                </div>
            <?php endif; ?>

            <div class="form-fields">
                <div class="form-field">
                    <label class="field-label" for="username">Username</label>
                    <input class="field" type="text" id="username" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" required aria-describedby="usernameError">
                    <span class="field-error" id="usernameError"></span>
                </div>

                <div class="form-field">
                    <label class="field-label" for="password">Password</label>
                    <input class="field" type="password" id="password" name="password" autocomplete="current-password" required aria-describedby="passwordError">
                    <span class="field-error" id="passwordError"></span>
                </div>
            </div>

            <button type="submit" class="btn btn-main" data-busy="Signing in…" aria-disabled="true">Sign in</button>
            <a class="text-link" href="../index.php">Back to Mendly</a>
        </form>
    </main>

    <script src="../<?php echo asset('assets/js/forms.js'); ?>"></script>
    <script src="../<?php echo asset('assets/js/admin-login.js'); ?>"></script>
</body>

</html>
