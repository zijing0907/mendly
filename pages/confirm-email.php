<?php
// Where the link in the email for a new address leads (My account of an expert). Opening it changes
// nothing yet, because some mail programs open every link by themselves. The button does.
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/expert-account.php';
require_once __DIR__ . '/../includes/recovery.php';
/** @var mysqli $conn */

$about     = 'Confirm the new email of your Mendly account.';
$toAccount = '<a class="btn btn-main" href="pages/profile.php?tab=security">Go to my account ' . icon('arrow-right') . '</a>';

// ----------------------------------------------------------------------
// What the button has done (actions/confirm-email.php)
// ----------------------------------------------------------------------
if (isset($_GET['done'])) {
    $result = $_SESSION['email_result'] ?? null;
    [$bear, $title, $words] = match ($result) {
        'done'    => ['success', 'Your new email is ready', 'From now on, log in to Mendly with it.'],
        'taken'   => ['envelope', 'Your email stays the same', 'Another Mendly account uses the new one by now. You can choose a different one.'],
        'failed'  => ['envelope', 'That didn’t work', 'Please open the link in your email again.'],
        'expired' => ['envelope', 'This link is no longer valid', 'It has expired, or it has been used already.'],
        default   => redirect('pages/profile.php?tab=security'),
    };
    recoveryStart($bear, 'key', $title, $words, false, $about);
    echo $toAccount;
    recoveryEnd();
    exit;
}

// ----------------------------------------------------------------------
// The link
// ----------------------------------------------------------------------
$token  = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$change = emailChangeOf($conn, $token);

if (!$change) {
    recoveryStart('envelope', 'key', 'This link is no longer valid', 'It has expired, or it has been used already.', false, $about);
    echo $toAccount;
    recoveryEnd();
    exit;
}

recoveryStart('envelope', 'success', 'Confirm your new email', 'From then on, you log in to Mendly with it.', false, $about);
?>
        <p class="recovery-email"><strong><?php echo e($change['new_email']); ?></strong></p>

        <form method="post" action="actions/confirm-email.php">
            <?php echo csrfField(); ?>
            <input type="hidden" name="token" value="<?php echo e($token); ?>">
            <button type="submit" class="btn btn-main" data-ready data-busy="Confirming…">Confirm email</button>
        </form>
<?php
recoveryEnd();
