<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';        // resetLinkAccount()
require_once __DIR__ . '/../includes/passwords.php';

// Whose password this link may change, or null when it doesn't work (any more)
$token   = $_GET['token'] ?? '';
$account = is_string($token) ? resetLinkAccount($conn, $token) : null;

mysqli_close($conn);

$errorMessages = [
    'missing_fields' => 'Please fill in both password fields.',
    'server_error'   => 'Something went wrong on our end. Please try again.',
] + PASSWORD_ERROR_MESSAGES;

$formError = $errorMessages[$_GET['error'] ?? ''] ?? null;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reset Password | Mendly</title>
    <meta name="description" content="Choose a new password for your Mendly account.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/reset-password.css'); ?>">
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <main class="reset">

        <section class="reset-card sewn">

            <h1>Reset Password</h1>

            <?php if (!$account): ?>

                <p class="message message-error" role="alert">
                    This reset link is invalid or has expired. Please request a new one.
                </p>

                <a class="btn btn-main" href="pages/forgot-password.php">Request a New Link</a>

            <?php else: ?>

                <p class="reset-intro">
                    Almost done. Choose a new password for
                    <strong><?php echo e($account['email']); ?></strong>.
                </p>

                <?php if ($formError): ?>
                    <p class="message message-error" role="alert"><?php echo e($formError); ?></p>
                <?php endif; ?>

                <form id="resetPasswordForm" method="post" action="actions/update-reset-password.php" novalidate>
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="token" value="<?php echo e($token); ?>">

                    <!-- Tells a password manager which login to update; not sent -->
                    <input type="text" autocomplete="username" value="<?php echo e($account['email']); ?>" hidden>

                    <div class="form-fields">
                        <?php newPasswordFields('newPassword', 'New Password', [
                            $account['full_name'], $account['business_name'], $account['email'],
                        ]); ?>
                    </div>

                    <button type="submit" class="btn btn-main" aria-disabled="true">Reset Password</button>
                </form>

            <?php endif; ?>

            <p class="reset-more">
                <a class="text-link" href="pages/login.php">Back to Login</a>
            </p>

        </section>

    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/reset-password.js'); ?>"></script>

</body>

</html>
