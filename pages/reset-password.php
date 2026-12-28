<?php
// Steps 3 and 4 of the way back into an account: a new password, and the end. The way
// to step 3 is the link in the email, and nothing else.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';        // resetLinkAccount()
require_once __DIR__ . '/../includes/passwords.php';
require_once __DIR__ . '/../includes/recovery.php';

if (isset($_GET['done'])) {

    // ------------------------------------------------------------------
    // Step 4: the password is changed (actions/update-reset-password.php)
    // ------------------------------------------------------------------
    // Only for somebody who has done it in the last ten minutes
    if (time() - ($_SESSION['reset_done'] ?? 0) > 600) {
        redirect('pages/login.php');
    }

    recoveryStart('success', 'key', 'You’re all set!', 'Your password has been updated.');
    ?>
        <a class="btn btn-main" href="pages/login.php">Continue to log in <?php echo icon('arrow-right'); ?></a>
    <?php
    recoveryEnd(4);
    exit;
}

// Whose password this link may change, or null when it doesn't work (any more)
$token   = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$account = resetLinkAccount($conn, $token);

if (!$account) {
    recoveryStart(
        'envelope',
        'key',
        'This link is no longer valid',
        'Your password reset link has expired or has already been used.'
    );
    ?>
        <a class="btn btn-main" href="pages/forgot-password.php">Request a new link <?php echo icon('arrow-right'); ?></a>

        <?php backToLogin(); ?>
    <?php
    recoveryEnd();
    exit;
}

// ----------------------------------------------------------------------
// Step 3: a new password
// ----------------------------------------------------------------------
$formError = null;
if (is_string($_GET['error'] ?? null)) {
    $formError = [
        'missing_fields'    => 'Please fill in both password fields.',
        'password_mismatch' => 'Passwords don’t match. Try typing it again.',
        'server_error'      => 'Something went wrong on our end. Please try again.',
    ][$_GET['error']] ?? PASSWORD_ERROR_MESSAGES[$_GET['error']] ?? null;
}

recoveryStart('lock', 'success', 'Create a new password', '', $formError !== null);
?>
        <form id="resetPasswordForm" method="post" action="actions/update-reset-password.php" novalidate>
            <?php echo csrfField(); ?>
            <input type="hidden" name="token" value="<?php echo e($token); ?>">

            <!-- Tells a password manager which login to update; not sent -->
            <input type="text" autocomplete="username" value="<?php echo e($account['email']); ?>" hidden>

            <?php if ($formError): ?>
                <p class="message message-error" role="alert"><?php echo e($formError); ?></p>
            <?php endif; ?>

            <div class="form-fields">
                <?php newPasswordFields('newPassword', 'New password', [
                    $account['full_name'], $account['business_name'], $account['email'],
                ], 'short', 'Confirm new password'); ?>
            </div>

            <button type="submit" class="btn btn-main" aria-disabled="true" data-busy="Resetting password…">
                Reset password <?php echo icon('arrow-right'); ?>
            </button>
        </form>
<?php
recoveryEnd(3);
