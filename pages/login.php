<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/passwords.php';   // eyeButton()

$errorMessages = [
    'missing_fields'      => 'Please enter both your email and password.',
    'invalid_credentials' => 'That email or password doesn’t match our records. (After 5 wrong tries, logging in pauses for 15 minutes.)',
];

// Locked out after too many wrong passwords (actions/process-login.php)
$waitMinutes = max(1, (int) ($_GET['wait'] ?? 15));
$errorMessages['locked'] = "Too many wrong passwords. For your security, please wait {$waitMinutes} minute"
    . ($waitMinutes === 1 ? '' : 's') . ' before trying again, or reset your password.';

$formError      = $errorMessages[$_GET['error'] ?? ''] ?? null;
$justRegistered = isset($_GET['registered']);
$justReset      = isset($_GET['reset']);
$justDeleted    = isset($_GET['deleted']);

// Shown above the form after coming from another page
$notice = '';
if (($_GET['registered'] ?? '') === 'expert') {
    $notice = 'Expert account created! Sign in to set up your services. The Mendly team will review '
        . 'your profile before customers can see it (usually within 1-2 working days).';
} elseif ($justRegistered) {
    $notice = 'Account registered successfully! Please sign in to continue.';
} elseif ($justReset) {
    $notice = 'Password reset successfully! Please sign in with your new password.';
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
    <link rel="stylesheet" href="<?php echo asset('assets/css/login.css'); ?>">
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <main class="sign-in">

        <img class="sign-in-photo" src="assets/images/services/bag-refurbishment.jpg" alt="" width="1600" height="893">

        <section class="sign-in-label sewn">

            <form id="loginForm" method="post" action="actions/process-login.php" novalidate>
                <?php echo csrfField(); ?>

                <h1>Login</h1>

                <p class="form-intro"><strong>Welcome Back!</strong> Sign in to continue to your account.</p>

                <p class="message" role="status"><?php echo e($notice); ?></p>

                <?php if ($formError): ?>
                    <p class="message message-error" role="alert"><?php echo e($formError); ?></p>
                <?php endif; ?>

                <div class="form-fields">
                    <div class="form-field">
                        <label class="field-label" for="email">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="field"
                            autocomplete="email"
                            required
                            aria-describedby="emailError">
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
                                required
                                aria-describedby="passwordError">
                            <?php echo eyeButton(); ?>
                        </div>
                        <span id="passwordError" class="field-error"></span>
                    </div>
                </div>

                <div class="sign-in-row">
                    <label class="check">
                        <input type="checkbox" name="remember">
                        <span>Remember me</span>
                    </label>

                    <a class="text-link" href="pages/forgot-password.php">Forgot password?</a>
                </div>

                <button type="submit" class="btn btn-main" aria-disabled="true">Login</button>

                <p class="sign-in-more">
                    <span>Don’t have an account? <a class="text-link" href="pages/create-account.php">Register Here</a></span>
                </p>
            </form>

        </section>

        <section class="sign-in-intro">
            <h2>Repair,<br>Don’t Replace.</h2>

            <p>
                Mendly connects you with skilled craft repair experts
                who bring treasured items back to life.
            </p>

            <div class="points">
                <div>
                    <h3>Find Trusted Experts</h3>
                    <p>Discover specialists in niche repair services.</p>
                </div>

                <div>
                    <h3>Quality &amp; Care</h3>
                    <p>Every repair is completed with care and precision.</p>
                </div>

                <div>
                    <h3>Sustainable Choice</h3>
                    <p>Repair more, waste less and keep items longer.</p>
                </div>
            </div>
        </section>

    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/login.js'); ?>"></script>

</body>

</html>
