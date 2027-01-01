<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/login-guard.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url('pages/login.php'));
    exit;
}

$email    = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

// The login page shows the email again if something is wrong. Never the password.
$_SESSION['login_email'] = mb_substr($email, 0, 255);

if ($email === '' || $password === '') {
    header('Location: ' . url('pages/login.php?error=missing_fields'));
    exit;
}

// Too many wrong passwords recently (for this email or from this IP)?
// Checked before the password, so a locked account can't be probed.
$waitMinutes = loginLockedMinutes('login', $email);
if ($waitMinutes > 0) {
    redirect('pages/login.php?error=locked&wait=' . $waitMinutes);
}

// Look up the account by email — check customers first, then experts,
// since accounts now live in two separate tables instead of one. Only what
// the check needs: loginUser() loads the rest once the password is right.
$stmt = mysqli_prepare($conn, "SELECT customer_id AS id, password FROM customers WHERE email = ?");

mysqli_stmt_bind_param($stmt, 's', $email);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$account = mysqli_fetch_assoc($result);
$role    = 'customer';

mysqli_stmt_close($stmt);

if (!$account) {
    $stmt = mysqli_prepare($conn, "SELECT expert_id AS id, password, first_login_done, approval_status FROM experts WHERE email = ?");

    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $account = mysqli_fetch_assoc($result);
    $role    = 'expert';

    mysqli_stmt_close($stmt);
}

// Checks the submitted password against the stored hash (includes/login-guard.php)
$passwordOk = passwordMatches($password, $account['password'] ?? null);
recordLoginAttempt('login', $email, $passwordOk);

if ($passwordOk) {
    unset($_SESSION['login_email']);

    // Fresh session ID + user details in the session (includes/auth.php)
    loginUser($conn, $role, (int) $account['id']);

    // "Remember me" ticked: keep this browser logged in for 30 days
    if (!empty($_POST['remember'])) {
        rememberLogin($conn, $role, (int) $account['id']);
    }

    // First-ever login for a newly registered expert: send them to set
    // up their first service listing instead of the home page. This is a
    // one-time nudge — mark it done right away so it never happens again
    // on future logins, whether or not they actually add a service now.
    $sendToAddService = $role === 'expert' && empty($account['first_login_done']);

    if ($sendToAddService) {
        $expertId = (int) $account['id'];

        $markDoneStmt = mysqli_prepare($conn, "UPDATE experts SET first_login_done = TRUE WHERE expert_id = ?");
        mysqli_stmt_bind_param($markDoneStmt, 'i', $expertId);
        mysqli_stmt_execute($markDoneStmt);
        mysqli_stmt_close($markDoneStmt);
    }

    // A visitor who has pressed "Save" on a service finds it saved
    [$wishedService, $wish] = $_SESSION['wish'] ?? [0, ''];
    if ($wish === 'save' && $role === 'customer') {
        $saveStmt = mysqli_prepare($conn, "INSERT IGNORE INTO favorites (customer_id, service_id)
            SELECT ?, s.service_id FROM services s INNER JOIN experts e ON e.expert_id = s.expert_id
            WHERE s.service_id = ? AND s.status = 'active' AND e.approval_status = 'approved'");
        $customerId = (int) $account['id'];
        mysqli_stmt_bind_param($saveStmt, 'ii', $customerId, $wishedService);
        mysqli_stmt_execute($saveStmt);
        mysqli_stmt_close($saveStmt);
    }

    // Everybody else goes to what they wanted (includes/auth.php), or else to their start: the
    // Dashboard for experts whom customers can see, the home page for all others
    $isLive   = $role === 'expert' && $account['approval_status'] === 'approved';
    $nextPage = pageAfterLogin($isLive ? 'pages/dashboard.php' : 'index.php');
    mysqli_close($conn);
    redirect($sendToAddService ? 'pages/add-service.php?welcome=1' : $nextPage);
} else {
    mysqli_close($conn);

    header('Location: ' . url('pages/login.php?error=invalid_credentials'));
    exit;
}
?>
