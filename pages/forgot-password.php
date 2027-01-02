<?php
// Steps 1 and 2 of the way back into an account: which email it has, and what happens
// once the link is on its way.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/recovery.php';

// What this browser has asked for (actions/send-reset-link.php)
$request = $_SESSION['reset_request'] ?? null;

if (isset($_GET['sent']) && $request) {

    // ------------------------------------------------------------------
    // Step 2: the link is on its way
    // ------------------------------------------------------------------
    require_once __DIR__ . '/../includes/login-guard.php';

    // In seconds, or in minutes after too many links
    $wait      = resetWait($request['email']);
    $countdown = $wait > 60 ? ceil($wait / 60) . ' min' : $wait . 's';

    // The page looks the same as before, so this is only said to a screen reader, once
    $isAgain = !empty($request['is_again']);
    unset($_SESSION['reset_request']['is_again']);

    recoveryStart(
        'envelope',
        'lock',
        'Check your email',
        'If this email matches a Mendly account, we’ll send a password reset link.',
        $isAgain
    );
    ?>
        <p class="recovery-email">
            <strong><?php echo e($request['email']); ?></strong>
            <a class="text-link" href="pages/forgot-password.php?change=1"><?php echo icon('pencil'); ?> Change email</a>
        </p>

        <form method="post" action="actions/send-reset-link.php">
            <?php echo csrfField(); ?>
            <input type="hidden" name="email" value="<?php echo e($request['email']); ?>">

            <p class="recovery-help">No email yet? Check your spam folder.</p>

            <button
                type="submit"
                class="btn btn-main"
                data-wait="<?php echo $wait; ?>"
                data-busy="Sending link…"
                data-news="<?php echo $isAgain ? 'If this email matches a Mendly account, another link is on its way.' : ''; ?>"
                <?php echo $wait > 0 ? 'disabled' : ''; ?>
            >
                <?php echo icon('clock'); ?>
                <span>Resend email<?php echo $wait > 0 ? " ($countdown)" : ''; ?></span>
            </button>
        </form>

        <?php backToLogin(); ?>

        <?php if (isset($request['link'])): ?>
            <p class="recovery-demo">
                Demo mode: no email is sent.
                <a class="text-link" href="<?php echo e($request['link']); ?>">Open the reset link</a>
            </p>
        <?php endif; ?>
    <?php
    recoveryEnd(2);

} else {

    // ------------------------------------------------------------------
    // Step 1: the email address
    // ------------------------------------------------------------------
    $error       = $_GET['error'] ?? '';
    $isWrong     = $error === 'invalid_email';
    $isTooMany   = $error === 'too_many';
    $isNoEmail   = $error === 'no_email';   // the site can't send any (actions/send-reset-link.php)
    $isChange    = isset($_GET['change']);
    $waitMinutes = max(1, (int) ($_GET['wait'] ?? 15));

    // Filled in again after a mistake, or to change it. Otherwise the field is empty.
    $email = '';
    if ($isWrong || $isTooMany || $isNoEmail) {
        $email = $_SESSION['reset_typed'] ?? '';
    } elseif ($isChange) {
        $email = $request['email'] ?? '';
    }

    recoveryStart(
        'key',
        'envelope',
        'Forgot your password?',
        'Enter your email and we’ll send you a reset link.',
        $isWrong || $isTooMany || $isNoEmail
    );
    ?>
        <form id="forgotPasswordForm" method="post" action="actions/send-reset-link.php" novalidate>
            <?php echo csrfField(); ?>

            <?php if ($isTooMany): ?>
                <p class="message message-error" role="alert">
                    Too many reset requests for that email. Please wait
                    <?php echo $waitMinutes === 1 ? '1 minute' : "$waitMinutes minutes"; ?> and try again.
                </p>
            <?php endif; ?>

            <?php if ($isNoEmail): ?>
                <div class="message message-error" role="alert">
                    <p>We can’t send emails at the moment, so there is no reset link yet.
                    Please <a class="text-link" href="pages/contact.php">contact us</a>.</p>
                </div>
            <?php endif; ?>

            <div class="form-field<?php echo $isWrong ? ' is-wrong' : ''; ?>">
                <label class="field-label" for="email">Email address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    class="field"
                    value="<?php echo e($email); ?>"
                    autocomplete="email"
                    placeholder="you@example.com"
                    required
                    aria-describedby="emailError"
                    <?php echo $isWrong || $isChange ? 'autofocus' : ''; ?>
                >
                <?php echo icon('mail', 'field-icon'); ?>
                <span id="emailError" class="field-error"><?php echo $isWrong ? 'Enter a full email address, like name@email.com.' : ''; ?></span>
            </div>

            <button type="submit" class="btn btn-main" data-ready data-busy="Sending link…">
                Send reset link <?php echo icon('arrow-right'); ?>
            </button>
        </form>

        <?php backToLogin(); ?>
    <?php
    recoveryEnd(1);
}
