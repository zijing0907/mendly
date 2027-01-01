<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/passwords.php';   // eyeButton()
require_once __DIR__ . '/../includes/social-login.php';
require_once __DIR__ . '/../includes/auth.php';   // keepWish()

// "Request a repair", "Chat" or "Save" on Service Details or on the profile of an expert
// brought them here. Somebody who has logged in meanwhile, in another tab, goes right on, and
// somebody who wants a new account (join=1) makes that first.
keepWish();
if (currentRole() !== 'guest' && isset($_SESSION['wish'])) {
    redirect(pageAfterLogin());
}
if (isset($_GET['join'], $_SESSION['wish'])) {
    redirect('pages/create-account.php');
}

$errorMessages = [
    'missing_fields'      => 'Please enter your email and password.',
    'invalid_credentials' => 'Incorrect email or password. After 5 wrong tries, login pauses for 15 minutes.',
];

// Locked out after too many wrong passwords (actions/process-login.php)
$waitMinutes = max(1, (int) ($_GET['wait'] ?? 15));
$errorMessages['locked'] = "Too many wrong passwords. Please wait {$waitMinutes} minute"
    . ($waitMinutes === 1 ? '' : 's') . ', or reset your password.';

$formError      = $errorMessages[$_GET['error'] ?? ''] ?? null;
$justRegistered = isset($_GET['registered']);
$justDeleted    = isset($_GET['deleted']);

// After a mistake the email is still there (actions/process-login.php). After a
// wrong password only that is missing, so the cursor waits there, and a screen
// reader reads the message together with the field.
if (!$formError) {
    unset($_SESSION['login_email']);
}
$typedEmail = $_SESSION['login_email'] ?? '';
$isRetry    = $formError && $typedEmail !== '' && $_GET['error'] === 'invalid_credentials';

// Shown above the form after coming from another page
$notice = '';
if (($_GET['registered'] ?? '') === 'expert') {
    $notice = 'Expert account created! Sign in to set up your services. The Mendly team will review '
        . 'your profile before customers can see it (usually within 1-2 working days).';
} elseif ($justRegistered) {
    $notice = 'Account registered successfully! Please sign in to continue.';
} elseif ($justDeleted) {
    $notice = 'Your account has been deleted. We’re sorry to see you go.';
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Mendly</title>
    <meta name="description" content="Sign in to your Mendly account to request repairs, or to manage your repair services.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/auth-header.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/register.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/social-login.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/auth-form.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/login.css'); ?>">
</head>

<body>

<?php
$headerLink = 'home';
include __DIR__ . '/../includes/auth-header.php';
?>

<main class="join login">

    <section class="join-form auth-form login-form">

        <h1>Welcome back</h1>
        <p class="login-lead">Log in to your Mendly account.</p>

        <form id="loginForm" method="post" action="actions/process-login.php" novalidate>
            <?php echo csrfField(); ?>

            <p class="message" role="status"><?php echo e($notice); ?></p>

            <?php if ($formError): ?>
                <p class="message message-error" role="alert" id="loginError"><?php echo e($formError); ?></p>
            <?php endif; ?>

            <div class="form-fields">
                <div class="form-field">
                    <label class="field-label" for="email">Email address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="field"
                        value="<?php echo e($typedEmail); ?>"
                        autocomplete="email"
                        placeholder="you@example.com"
                        required
                        aria-describedby="emailError"
                    >
                    <span id="emailError" class="field-error"></span>
                </div>

                <div class="form-field">
                    <label class="field-label" for="password">Password</label>
                    <div class="password-wrap">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="field"
                            autocomplete="current-password"
                            placeholder="Enter your password"
                            required
                            aria-describedby="<?php echo $isRetry ? 'loginError ' : ''; ?>passwordError"
                            <?php echo $isRetry ? 'autofocus' : ''; ?>
                        >
                        <?php echo eyeButton(); ?>
                    </div>
                    <span id="passwordError" class="field-error"></span>
                </div>
            </div>

            <div class="login-row">
                <label class="check">
                    <input type="checkbox" name="remember">
                    <span>Remember me</span>
                </label>

                <a class="text-link" href="pages/forgot-password.php">Forgot password?</a>
            </div>

            <button type="submit" class="btn btn-main" data-ready data-busy="Logging in…">
                Log in <?php echo icon('arrow-right'); ?>
            </button>
        </form>

        <?php socialLogin(); ?>

        <p class="login-more">
            Don’t have an account? <a class="text-link" href="pages/create-account.php">Sign up</a>
        </p>

    </section>

    <!-- Two prints on a piece of linen. A phone doesn't show them, and doesn't load them. -->
    <aside class="join-side login-side">
        <div class="linen">
            <div class="scene">

                <!-- The thread runs under the prints and comes out beside them -->
                <svg class="thread" viewBox="0 0 740 900" aria-hidden="true" focusable="false">
                    <?php foreach ([
                        'loop' => 'M420 226C470 244 536 274 596 270C652 266 688 230 686 184C684 148 662 126 632 128C594 131 574 170 576 212C578 266 612 294 636 330C660 366 662 398 642 446',
                        'tail' => 'M306 340C312 470 292 580 240 650C204 698 214 756 288 767C360 777 428 744 510 752C588 760 610 804 674 784',
                    ] as $part => $line): ?>
                        <g class="thread-<?php echo $part; ?>">
                            <path class="thread-shade" pathLength="700" d="<?php echo $line; ?>"/>
                            <path class="thread-yarn" pathLength="700" d="<?php echo $line; ?>"/>
                            <path class="thread-twist" pathLength="700" d="<?php echo $line; ?>"/>
                        </g>
                    <?php endforeach; ?>
                    <g class="needle">
                        <path class="needle-shade" d="M0-14C5-14 6-8 5 2L3 44C2 86 1 112 0 134C-1 112-2 86-3 44L-5 2C-6-8-5-14 0-14z"/>
                        <path class="needle-steel" d="M0-14C5-14 6-8 5 2L3 44C2 86 1 112 0 134C-1 112-2 86-3 44L-5 2C-6-8-5-14 0-14zM0-9C-2.4-9-2.8-4-2.4 3L-1.2 19C-.8 22 .8 22 1.2 19L2.4 3C2.8-4 2.4-9 0-9z"/>
                        <path class="needle-shine" d="M-3.6 4L-1.9 44C-1.2 80-.6 100-.2 116"/>
                    </g>
                </svg>

                <div class="print print-bag">
                    <img src="assets/images/services/bag-refurbishment-print.webp" alt="" width="900" height="1111" loading="lazy">
                </div>
                <div class="print print-shoe">
                    <img src="assets/images/services/footwear-repair-print.webp" alt="" width="680" height="636" loading="lazy">
                </div>

                <p class="scene-caption">Repair, don’t replace.</p>
            </div>
        </div>
    </aside>

</main>

<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/login.js'); ?>"></script>

</body>

</html>
