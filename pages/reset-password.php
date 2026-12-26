<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/passwords.php';

$token = $_GET['token'] ?? '';
$tokenValid = false;

if ($token !== '') {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT reset_id FROM password_resets
         WHERE token = ? AND used = FALSE AND expires_at > NOW()"
    );
    mysqli_stmt_bind_param($stmt, 's', $token);
    mysqli_stmt_execute($stmt);
    $tokenValid = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) !== null;
    mysqli_stmt_close($stmt);
}

mysqli_close($conn);

$errorMessages = [
    'missing_fields'    => 'Please fill in both password fields.',
    'password_mismatch' => 'Passwords do not match.',
    'invalid_token'     => 'This reset link is invalid or has expired. Please request a new one.',
    'server_error'      => 'Something went wrong on our end. Please try again.',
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
    <link rel="stylesheet" href="<?php echo asset('assets/css/login.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forgot-password.css'); ?>">
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <main class="sign-in sign-in-oat">

        <img class="sign-in-photo" src="assets/images/services/clothing-alteration.jpg" alt="" width="1600" height="1068">

        <section class="sign-in-label sewn">

            <h1>Reset Password</h1>

            <?php if (!$tokenValid): ?>

                <p class="message message-error" role="alert">
                    This reset link is invalid or has expired. Please request a new one.
                </p>

                <p class="sign-in-more">
                    <a class="text-link" href="pages/forgot-password.php">Request a new reset link</a>
                </p>

            <?php else: ?>

                <form id="resetPasswordForm" method="post" action="actions/update-reset-password.php" novalidate>
                    <?php echo csrfField(); ?>

                    <input type="hidden" name="token" value="<?php echo e($token); ?>">

                    <p class="form-intro">Choose a New Password</p>

                    <?php if ($formError): ?>
                        <p class="message message-error" role="alert"><?php echo e($formError); ?></p>
                    <?php endif; ?>

                    <div class="form-fields">
                        <div class="form-field">
                            <label class="field-label" for="newPassword">New Password</label>
                            <div class="password-wrap">
                                <input
                                    type="password"
                                    id="newPassword"
                                    name="newPassword"
                                    class="field"
                                    autocomplete="new-password"
                                    required
                                    <?php echo newPasswordRules(); ?>
                                    aria-describedby="newPasswordNote newPasswordError">
                                <button type="button" id="showNewPassword" aria-label="Show new password">Show</button>
                            </div>
                            <span id="newPasswordNote" class="field-note">At least <?php echo PASSWORD_MIN_LENGTH; ?> characters</span>
                            <span id="newPasswordError" class="field-error"></span>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="confirmNewPassword">Confirm New Password</label>
                            <div class="password-wrap">
                                <input
                                    type="password"
                                    id="confirmNewPassword"
                                    name="confirmNewPassword"
                                    class="field"
                                    autocomplete="new-password"
                                    required
                                    aria-describedby="confirmNewPasswordError">
                                <button type="button" id="showConfirmNewPassword" aria-label="Show confirmed password">Show</button>
                            </div>
                            <span id="confirmNewPasswordError" class="field-error"></span>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-main" aria-disabled="true">Reset Password</button>
                </form>

            <?php endif; ?>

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
    <script src="<?php echo asset('assets/js/reset-password.js'); ?>"></script>

</body>

</html>
