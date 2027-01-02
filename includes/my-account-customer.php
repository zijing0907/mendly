<?php
// My account of a customer: a card with who they are, beside the login and the way out.
// pages/profile.php includes this page, and for experts my-account-expert.php. What the forms do is
// in customer-account.php and account.php. assets/js/customer-details.js and account-security.js
// save without loading the page again, and without them the forms work too.
require_once __DIR__ . '/customer-account.php';
/** @var mysqli $conn */

$customerId  = requireRole('customer');
$currentPage = 'account';
$account     = customerAccount($conn, $customerId);
if (!$account) {
    redirect('actions/logout.php');
}
$name = $account['full_name'];

// The header shows both too, and another browser can have changed them
$_SESSION['full_name'] = $name;
$_SESSION['avatar']    = $account['photo'];

// Without scripts: what has become of the form that was sent, once
$note = $_SESSION['account_note'] ?? [];
unset($_SESSION['account_note']);
$isWrong = isset($note['problem']);
$typed   = $isWrong ? $note['typed'] : [];
$mistake = fn(string $field): string => '<p class="field-error" id="' . $field . '_error"></p>';
$close   = '<button type="button" data-close aria-label="Close">' . icon('close') . '</button>';

// The form starts with these each time it opens
$saved  = [
    'fullName' => $name,
    'phone'    => phoneInWords($account['phone'], false),
    'state'    => $account['state'],
    'city'     => $account['city'],
];
$values = ($isWrong && $note['form'] === 'details' ? $typed : []) + $saved;

// The photo, or the first letter of the name
$letter = mb_strtoupper(mb_substr($name, 0, 1));
$face   = fn(string $more = ''): string => '<div class="account-face"' . $more . '>'
    . ($account['photo'] ? '<img src="' . e($account['photo']) . '" alt="">' : '')
    . '<span aria-hidden="true">' . e($letter) . '</span></div>';

$waiting  = waitingEmail($conn, 'customer', $customerId);
$isDemo   = !mailConfigured();
$demoLink = $isDemo ? ($_SESSION['email_link'] ?? null) : null;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <!-- cover: a sheet at the bottom of a phone reaches around its home line -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>My account | Mendly</title>
    <meta name="description" content="Your details, and how you log in to Mendly.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'forms', 'home-shared', 'details-shared', 'request-fields', 'request-dialogs', 'expert-shared', 'add-service', 'my-account', 'customer-account'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/home-header.php'; ?>

<main class="details expert-page customer-account" id="main-content">
    <div id="account">
        <h1 tabindex="-1">My account</h1>

        <?php if (($note['done'] ?? $note['problem'] ?? '') !== ''): ?>
            <p class="message<?php echo $isWrong ? ' message-error' : ''; ?>" role="status"><?php echo e($note['done'] ?? $note['problem']); ?></p>
        <?php endif; ?>

        <div class="account-cards">
            <section class="account-card profile-card" aria-labelledby="profileName">
                <?php echo embroidery(); ?>
                <?php echo $face(); ?>
                <h2 id="profileName"><?php echo e($name); ?></h2>
                <p>Member since <?php echo malaysianTime('@' . $account['joined_time'])->format('Y'); ?></p>
                <ul role="list">
                    <li><?php echo icon('phone'); ?><span><span class="visually-hidden">Phone number:</span> <?php echo e($saved['phone']); ?></span></li>
                    <li><?php echo icon('map-pin'); ?><span><span class="visually-hidden">Area:</span> <?php echo e(placeName($account)); ?></span></li>
                </ul>
                <button type="button" class="btn btn-main" id="editDetails" data-saved="<?php echo e((string) json_encode($saved)); ?>" aria-haspopup="dialog"><?php echo icon('pencil'); ?> Edit profile</button>
            </section>

            <!-- A click anywhere on a row does what its button does -->
            <div class="account-settings">
                <section class="account-card" aria-labelledby="loginTitle">
                    <h2 id="loginTitle">Login &amp; security</h2>
                    <div class="setting" id="emailRow">
                        <?php echo icon('mail'); ?>
                        <h3>Email</h3>
                        <p><?php echo e($account['email']); ?></p>
                        <button type="button" class="setting-open" data-opens="emailSheet" aria-haspopup="dialog">Change<span class="visually-hidden"> email</span><?php echo icon('chevron-right'); ?></button>
                        <?php if ($waiting): ?>
                            <form class="email-waiting" action="actions/update-contact.php" method="POST">
                                <?php echo csrfField(); ?>
                                <?php if (!$waiting['is_open']): ?>
                                    <p><strong>Your link has expired</strong> <?php echo e($waiting['email']); ?> isn’t confirmed yet. Until then, log in with your old one.</p>
                                <?php elseif ($isDemo): ?>
                                    <!-- Nothing was sent, so nobody is told that it was -->
                                    <p><strong>Confirm your new email</strong> No email is sent in demo mode.
                                        <?php if ($demoLink): ?>
                                            <a href="<?php echo e($demoLink); ?>">Open the link for <?php echo e($waiting['email']); ?></a>.
                                        <?php else: ?>
                                            Ask for another link for <?php echo e($waiting['email']); ?>, and it will be here.
                                        <?php endif; ?>
                                        Until then, log in with your old one.</p>
                                <?php else: ?>
                                    <p><strong>Confirm your new email</strong> Open the link we sent to <?php echo e($waiting['email']); ?>. Until then, log in with your old one.</p>
                                <?php endif; ?>
                                <button name="step" value="again" class="text-button" data-wait="<?php echo $waiting['wait']; ?>">Send again</button>
                                <button name="step" value="keep" class="text-button">Keep old email</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <div class="setting" id="passwordRow">
                        <?php echo icon('lock'); ?>
                        <h3>Password</h3>
                        <!-- Always eight dots, whatever its length -->
                        <p class="password-dots"><span class="visually-hidden">Hidden</span><span aria-hidden="true">••••••••</span></p>
                        <button type="button" class="setting-open" data-opens="passwordSheet" aria-haspopup="dialog">Change<span class="visually-hidden"> password</span><?php echo icon('chevron-right'); ?></button>
                    </div>
                </section>

                <section class="account-card" aria-labelledby="actionsTitle">
                    <h2 id="actionsTitle">Account actions</h2>
                    <div class="setting" id="logoutRow">
                        <?php echo icon('log-out'); ?>
                        <h3>Log out</h3>
                        <a class="setting-open" href="actions/logout.php"><span class="visually-hidden">Log out</span><?php echo icon('chevron-right'); ?></a>
                    </div>
                    <div class="setting" id="deleteRow">
                        <?php echo icon('trash'); ?>
                        <h3>Delete account</h3>
                        <button type="button" class="setting-open" id="deleteAccount" aria-haspopup="dialog"><span class="visually-hidden">Delete account</span><?php echo icon('chevron-right'); ?></button>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <!-- 1. The details -->
    <dialog class="sheet work-sheet account-sheet" id="detailsSheet" aria-labelledby="detailsTitle">
        <div class="sheet-head">
            <h2 id="detailsTitle">Edit profile</h2>
            <?php echo $close; ?>
        </div>
        <form class="sheet-body soft-fields" id="detailsForm" action="actions/update-profile.php" method="POST" enctype="multipart/form-data" autocomplete="off">
            <?php echo csrfField(); ?>
            <!-- When nothing could be saved. What was typed is still there. -->
            <div class="save-problem" id="saveProblem" role="alert" tabindex="-1" hidden>
                <?php echo icon('alert-circle'); ?>
                <p><strong>Your changes weren’t saved</strong> <span id="problemText"></span></p>
            </div>

            <!-- The file field lies over "Add a photo". What is chosen or removed only counts once it is saved. -->
            <div class="form-field account-photo">
                <?php echo $face(' id="chosenFace"'); ?>
                <div class="photo-ways">
                    <span class="photo-choose">
                        <strong id="photoWords"><?php echo $account['photo'] ? 'Change photo' : 'Add a photo'; ?></strong>
                        <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png" data-max="<?php echo ACCOUNT_PHOTO_MB; ?>" aria-labelledby="photoWords" aria-describedby="photoNote photoTypes avatar_error">
                    </span>
                    <button type="button" class="text-button" id="removePhoto"<?php echo $account['photo'] ? '' : ' hidden'; ?>>Remove<span class="visually-hidden"> photo</span></button>
                    <p id="photoNote">Experts see this in messages.</p>
                </div>
                <p class="visually-hidden" id="photoTypes">A JPG or PNG photo of up to <?php echo ACCOUNT_PHOTO_MB; ?> MB</p>
                <?php echo $mistake('avatar'); ?>
                <?php if ($account['photo']): ?>
                    <noscript><label><input type="checkbox" name="removePhoto" value="1"> Remove the photo</label></noscript>
                <?php endif; ?>
            </div>

            <div class="form-field">
                <label class="field-label" for="fullName">Full name</label>
                <input type="text" class="field" id="fullName" name="fullName" value="<?php echo e($values['fullName']); ?>" maxlength="100" autocomplete="name" aria-describedby="fullName_error" required>
                <?php echo $mistake('fullName'); ?>
            </div>
            <div class="form-field">
                <label class="field-label" for="phone">Phone number</label>
                <input type="text" inputmode="tel" class="field" id="phone" name="phone" value="<?php echo e($values['phone']); ?>" maxlength="30" autocomplete="tel" data-short="This number is too short." aria-describedby="phone_error" required>
                <?php echo $mistake('phone'); ?>
            </div>
            <?php locationFields($values['state'], $values['city'], 'Area'); ?>

            <div class="sheet-actions">
                <button type="submit" class="btn btn-main" data-ready data-busy="Saving…">Save changes</button>
            </div>
        </form>
    </dialog>

    <!-- 2. Before something that was typed gets lost -->
    <?php
    $leaveWords = 'Your old details will stay.';
    include __DIR__ . '/leave-sheet.php';
    ?>

    <!-- 3. A new email -->
    <dialog class="sheet work-sheet account-sheet" id="emailSheet" aria-labelledby="emailTitle">
        <div class="sheet-head">
            <h2 id="emailTitle">Change email</h2>
            <?php echo $close; ?>
        </div>
        <form class="sheet-body soft-fields" id="emailForm" action="actions/update-contact.php" method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="step" value="email">
            <div class="form-field">
                <label class="field-label" for="newEmail">New email</label>
                <input type="email" class="field" id="newEmail" name="newEmail" value="<?php echo e($typed['newEmail'] ?? ''); ?>" maxlength="100" autocomplete="email" aria-describedby="newEmail_error" required>
                <?php echo $mistake('newEmail'); ?>
            </div>
            <div class="form-field">
                <label class="field-label" for="emailPassword">Your password</label>
                <div class="password-wrap">
                    <input type="password" class="field" id="emailPassword" name="emailPassword" autocomplete="current-password" aria-describedby="emailPassword_error" required>
                    <?php echo eyeButton(); ?>
                </div>
                <?php echo $mistake('emailPassword'); ?>
            </div>
            <p class="sheet-note"><?php echo $isDemo ? 'No email is sent in demo mode. The link will be on this page.' : 'We’ll email you a link to confirm it’s yours.'; ?></p>
            <p class="message message-error" role="alert" hidden></p>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-main" data-ready data-busy="Sending…">Send link</button>
            </div>
        </form>
    </dialog>

    <!-- 4. A new password -->
    <dialog class="sheet work-sheet account-sheet" id="passwordSheet" aria-labelledby="passwordTitle">
        <div class="sheet-head">
            <h2 id="passwordTitle">Change password</h2>
            <?php echo $close; ?>
        </div>
        <form class="sheet-body soft-fields" id="passwordForm" action="actions/update-password.php" method="POST">
            <?php echo csrfField(); ?>
            <!-- Tells a password manager which login to update; not sent -->
            <input type="text" autocomplete="username" value="<?php echo e($account['email']); ?>" hidden>
            <div class="form-field">
                <label class="field-label" for="currentPassword">Current password</label>
                <div class="password-wrap">
                    <input type="password" class="field" id="currentPassword" name="currentPassword" autocomplete="current-password" aria-describedby="currentPassword_error" required>
                    <?php echo eyeButton(); ?>
                </div>
                <?php echo $mistake('currentPassword'); ?>
            </div>
            <a class="text-button" href="pages/forgot-password.php">Forgot it?</a>
            <div class="form-field">
                <label class="field-label" for="newPassword">New password</label>
                <div class="password-wrap">
                    <input type="password" class="field" id="newPassword" name="newPassword" autocomplete="new-password" data-rules="<?php echo e(passwordRules()); ?>" data-about="<?php echo e("$name {$account['email']}"); ?>" data-short="Use at least <?php echo PASSWORD_MIN_LENGTH; ?> characters." aria-describedby="newLength newPassword_error" required>
                    <?php echo eyeButton(); ?>
                </div>
                <ul class="password-rules" id="newLength" role="list">
                    <li><span class="visually-hidden">Not yet:</span> At least <?php echo PASSWORD_MIN_LENGTH; ?> characters</li>
                </ul>
                <?php echo $mistake('newPassword'); ?>
            </div>
            <p class="message message-error" role="alert" hidden></p>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-main" data-ready data-busy="Changing…">Change password</button>
                <p>You’ll be logged out on your other devices.</p>
            </div>
        </form>
    </dialog>

    <!-- 5. Why the account can't be deleted yet. The server says it each time. -->
    <dialog class="sheet work-sheet" id="blockedSheet" aria-labelledby="blockedTitle" aria-describedby="blockedText">
        <div class="sheet-head">
            <h2 id="blockedTitle">One repair is open</h2>
            <?php echo $close; ?>
        </div>
        <div class="sheet-body">
            <ul class="open-repairs" id="openRepairs" role="list" hidden></ul>
            <p id="blockedText"></p>
            <div class="sheet-actions">
                <a class="btn btn-main" id="seeRepairs" href="pages/my-requests.php">See my repair</a>
                <button type="button" class="btn btn-quiet" data-close>Keep my account</button>
            </div>
        </div>
    </dialog>

    <!-- 6. Deleting it -->
    <dialog class="sheet work-sheet account-sheet" id="deleteSheet" aria-labelledby="deleteTitle" aria-describedby="deleteText">
        <div class="sheet-head">
            <h2 id="deleteTitle">Delete your account?</h2>
            <?php echo $close; ?>
        </div>
        <form class="sheet-body soft-fields" id="deleteForm" action="actions/delete-account.php" method="POST">
            <?php echo csrfField(); ?>
            <p id="deleteText">Your details and saved experts will be removed. Experts keep their repair records, without your name. You can’t undo this.</p>
            <div class="form-field">
                <label class="field-label" for="deletePassword">Your password</label>
                <div class="password-wrap">
                    <input type="password" class="field" id="deletePassword" name="deletePassword" autocomplete="current-password" aria-describedby="deletePassword_error" required>
                    <?php echo eyeButton(); ?>
                </div>
                <?php echo $mistake('deletePassword'); ?>
            </div>
            <p class="message message-error" role="alert" hidden></p>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-danger" data-ready data-busy="Deleting…">Delete account</button>
                <button type="button" class="btn btn-quiet" data-close>Keep my account</button>
            </div>
        </form>
    </dialog>
</main>

<div class="toasts"><div role="status"></div></div>

<?php include __DIR__ . '/home-footer.php'; ?>

<?php foreach (['pick-list', 'forms', 'tools', 'sheet', 'leave-guard', 'service-photos', 'customer-details', 'account-security'] as $script): ?>
    <script src="<?php echo asset("assets/js/$script.js"); ?>"></script>
<?php endforeach; ?>

</body>

</html>
