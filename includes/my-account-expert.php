<?php
// My account of an expert, in two tabs. "Public profile" is what customers see of them, with the
// form to change it. "Account & security" is the email, phone number and password behind it, and
// the way out. pages/profile.php includes this page, and for customers my-account-customer.php. What
// the forms do is in expert-account.php and account.php. assets/js/public-profile.js and account-security.js save
// without loading the page again, and without them the forms work too.
require_once __DIR__ . '/expert-account.php';
require_once __DIR__ . '/availability.php';   // accountNotice()
/** @var mysqli $conn */

$expertId    = requireRole('expert');
$currentPage = 'account';
$isProfile   = ($_GET['tab'] ?? '') !== 'security';
$account     = expertAccount($conn, $expertId);
if (!$account) {
    redirect('actions/logout.php');
}
$name = $account['full_name'];

// Without scripts: what has become of the form that was sent, once
$note = $_SESSION['account_note'] ?? [];
unset($_SESSION['account_note']);
$isWrong = isset($note['problem']);
$typed   = $isWrong ? $note['typed'] : [];
$mistake = fn(string $field): string => '<p class="field-error" id="' . $field . '_error"></p>';
$close   = '<button type="button" data-close aria-label="Close">' . icon('close') . '</button>';

if ($isProfile) {
    $year   = $account['repairing_since'];
    $values = ($isWrong && $note['form'] === 'profile' ? $typed : []) + [
        'fullName'       => $name,
        'repairingSince' => (string) $year,
        'businessName'   => $account['business_name'],
        'state'          => $account['state'],
        'city'           => $account['city'],
        'description'    => (string) $account['description'],
    ];
    $address  = 'pages/expert-profile.php?id=' . $expertId;
    $workshop = $account['has_photo'] ? "api/expert-photo.php?id=$expertId" : '';
    $years    = yearsOfWork($account);

    // What customers see instead, as long as there is no photo of the workshop
    $otherwise = (string) photoOfExpert(['has_photo' => 0] + $account, servicesOf($conn, $expertId));
    $line      = fn(string $part, string $words, string $class = ''): string =>
        "<p data-part=\"$part\"" . ($class === '' ? '' : " class=\"$class\"") . ($words === '' ? ' hidden>' : '>' . e($words)) . '</p>';
    $preview   = '<div class="preview profile-preview" data-preview data-photo="' . e($otherwise) . '">
        <div class="preview-photo"><span aria-hidden="true">' . e(nameInitials($name)) . '</span>' . ($workshop . $otherwise === '' ? '' : '<img src="' . e($workshop ?: $otherwise) . '" alt="">') . '</div>
        <h3>' . e($name) . '</h3>'
        . $line('business', $account['business_name'] === $name ? '' : $account['business_name'])
        . '<div class="preview-line">' . icon('map-pin') . $line('place', placeName($account)) . '</div>
        <div class="preview-line">' . icon('briefcase') . $line('years', $years === '' ? '' : "$years of experience") . '</div>'
        . $line('words', trim((string) $account['description']), 'preview-words') . '
    </div>';
    // In a new tab, so nothing that was typed gets lost
    $seeIt = '<a class="btn btn-quiet public-link" href="' . $address . '" target="_blank" rel="noopener">View public profile '
        . icon('arrow-up-right') . '<span class="visually-hidden">(opens in a new tab)</span></a>';
} else {
    $waiting  = waitingEmail($conn, 'expert', $expertId);
    $demoLink = mailConfigured() ? null : ($_SESSION['email_link'] ?? null);
    $phone    = phoneInWords($account['phone']);
}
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
    <title><?php echo $isProfile ? 'My account' : 'Account &amp; security'; ?> | Mendly</title>
    <meta name="description" content="What customers see of you on Mendly, and the account behind it.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'forms', 'home-shared', 'details-shared', 'request-fields', 'photo-picker', 'request-dialogs', 'expert-shared', 'add-service', 'my-account'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/home-header.php'; ?>

<main class="details expert-page" id="main-content">
    <div id="account">
        <h1 tabindex="-1">My account</h1>

        <nav class="tabs account-tabs" aria-label="My account">
            <a href="pages/profile.php"<?php echo $isProfile ? ' aria-current="page"' : ''; ?>><?php echo icon('user'); ?> Public profile</a>
            <a href="pages/profile.php?tab=security"<?php echo $isProfile ? '' : ' aria-current="page"'; ?>><?php echo icon('shield-check'); ?> Account &amp; security</a>
        </nav>

        <?php if (($note['done'] ?? '') !== ''): ?>
            <p class="message" role="status"><?php echo e($note['done']); ?></p>
        <?php endif; ?>

        <?php if ($isProfile): ?>
            <!-- When nothing could be saved. What was typed is still there. -->
            <div class="save-problem" id="saveProblem" role="alert" tabindex="-1"<?php echo $isWrong ? '' : ' hidden'; ?>>
                <?php echo icon('alert-circle'); ?>
                <p><strong>Your changes weren’t saved</strong> <span id="problemText"><?php echo e($note['problem'] ?? ''); ?></span></p>
            </div>
            <?php echo accountNotice(accountState($conn, $account['expert_id'])); ?>

            <div class="service-columns">
                <form class="soft-fields service-form profile-form" id="profileForm" action="actions/update-profile.php" method="POST" enctype="multipart/form-data" autocomplete="off">
                    <?php echo csrfField(); ?>
                    <h2>Profile details</h2>

                    <!-- One file field for both: it lies over "Change photo", or over the dashed box that
                         is there instead of a photo. What is chosen or removed only counts once it is saved. -->
                    <div class="form-field workshop<?php echo $workshop === '' ? '' : ' has-photo'; ?>">
                        <img id="workshopPhoto" alt="Your workshop"<?php echo $workshop === '' ? '' : ' src="' . $workshop . '"'; ?>>
                        <p class="field-label" id="workshopLabel">Workshop photo</p>
                        <div class="photo-add">
                            <?php echo icon('image-plus') . icon('camera'); ?>
                            <strong id="photoWords"><?php echo $workshop === '' ? 'Add a workshop photo' : 'Change photo'; ?></strong>
                            <input type="file" id="businessPhoto" name="businessPhoto" accept="image/jpeg,image/png" data-max="<?php echo ACCOUNT_PHOTO_MB; ?>" aria-labelledby="photoWords" aria-describedby="photoTypes businessPhoto_error">
                        </div>
                        <button type="button" class="text-button" id="removePhoto">Remove<span class="visually-hidden"> workshop photo</span></button>
                        <p class="workshop-why">Customers like to see where their item is going.</p>
                        <p class="visually-hidden" id="photoTypes">A JPG or PNG photo of up to <?php echo ACCOUNT_PHOTO_MB; ?> MB</p>
                        <?php echo $mistake('businessPhoto'); ?>
                        <?php if ($workshop !== ''): ?>
                            <noscript><label><input type="checkbox" name="removePhoto" value="1"> Remove the photo</label></noscript>
                        <?php endif; ?>
                    </div>

                    <div class="form-row">
                        <div class="form-field">
                            <label class="field-label" for="fullName">Full name</label>
                            <input type="text" class="field" id="fullName" name="fullName" value="<?php echo e($values['fullName']); ?>" maxlength="100" autocomplete="name" aria-describedby="fullName_error" required>
                            <?php echo $mistake('fullName'); ?>
                        </div>
                        <div class="form-field">
                            <label class="field-label" for="repairingSince">Repairing since</label>
                            <span class="select-wrap">
                                <select class="field" id="repairingSince" name="repairingSince" aria-describedby="repairingSince_error<?php echo $year === null && $years !== '' ? ' sinceNote' : ''; ?>" data-pick>
                                    <?php if ($year === null): ?>
                                        <option value="" data-years="<?php echo e($years); ?>">Choose a year</option>
                                    <?php endif; ?>
                                    <?php foreach (startingYears($year) as $one): ?>
                                        <option data-years="<?php echo yearsOfWork(['repairing_since' => $one] + $account); ?>"<?php echo (string) $one === $values['repairingSince'] ? ' selected' : ''; ?>><?php echo $one; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </span>
                            <?php echo $mistake('repairingSince'); ?>
                            <?php if ($year === null && $years !== ''): ?>
                                <p class="field-note" id="sinceNote">Until then, customers see “<?php echo e($years); ?>”.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="businessName">Business name <span class="field-optional">(optional)</span></label>
                        <input type="text" class="field" id="businessName" name="businessName" value="<?php echo e($values['businessName']); ?>" maxlength="150" autocomplete="organization" aria-describedby="businessName_error">
                        <?php echo $mistake('businessName'); ?>
                    </div>

                    <?php locationFields($values['state'], $values['city'], 'City'); ?>

                    <div class="form-field">
                        <label class="field-label" for="description">About your work</label>
                        <textarea class="field" data-counted id="description" name="description" rows="2" maxlength="300" aria-describedby="description_error descriptionLeft" required><?php echo e($values['description']); ?></textarea>
                        <?php echo $mistake('description'); ?>
                        <p class="field-note" id="descriptionLeft" hidden></p>
                    </div>

                    <div class="service-actions">
                        <button type="button" class="details-link" id="checkLooks" aria-haspopup="dialog"><span>Check how it looks</span></button>
                        <a class="details-link" id="cancel" href="pages/profile.php"><span>Cancel</span></a>
                        <button type="submit" class="btn btn-main" data-busy="Saving…">Save changes</button>
                    </div>
                </form>

                <aside class="account-card preview-side" aria-labelledby="previewTitle">
                    <h2 id="previewTitle"><?php echo icon('eye'); ?> Profile preview</h2>
                    <?php echo $preview . $seeIt; ?>
                    <p class="private-note"><?php echo icon('lock'); ?> Your email and phone number stay private.</p>
                </aside>
            </div>

        <?php else: ?>
            <?php if ($isWrong): ?>
                <p class="message message-error" role="alert"><?php echo e($note['problem']); ?></p>
            <?php endif; ?>

            <div class="account-cards">
                <section class="account-card profile-card" aria-labelledby="profileName">
                    <?php echo embroidery(); ?>
                    <div class="account-face" aria-hidden="true"><?php echo e(mb_strtoupper(mb_substr($name, 0, 1))); ?></div>
                    <h2 id="profileName"><?php echo e($name); ?></h2>
                    <p>Repair expert</p>
                    <p>Member since <?php echo malaysianTime('@' . $account['joined_time'])->format('Y'); ?></p>
                    <p class="private-note"><?php echo icon('lock'); ?> Customers can’t see your contact or login details.</p>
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
                                    <?php if ($waiting['is_open']): ?>
                                        <p><strong>Confirm your new email</strong> Open the link we sent to <?php echo e($waiting['email']); ?>. Until then, log in with your old one.</p>
                                        <?php if ($demoLink): ?>
                                            <p>Demo mode: no email is sent. <a href="<?php echo e($demoLink); ?>">Open the link</a></p>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <p><strong>Your link has expired</strong> You didn’t open the one we sent to <?php echo e($waiting['email']); ?> in time. Until you confirm it, log in with your old email.</p>
                                    <?php endif; ?>
                                    <button name="step" value="again" class="text-button" data-wait="<?php echo $waiting['wait']; ?>">Send again</button>
                                    <button name="step" value="keep" class="text-button">Keep old email</button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <div class="setting" id="phoneRow">
                            <?php echo icon('phone'); ?>
                            <h3>Phone number</h3>
                            <p id="phoneNow"><?php echo e($phone); ?></p>
                            <button type="button" class="setting-open" data-opens="phoneSheet" aria-haspopup="dialog">Change<span class="visually-hidden"> phone number</span><?php echo icon('chevron-right'); ?></button>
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
        <?php endif; ?>
    </div>

    <?php if ($isProfile): ?>
        <!-- 1. What customers see, on a smaller screen -->
        <dialog class="sheet work-sheet" id="previewSheet" aria-labelledby="previewSheetTitle">
            <div class="sheet-head">
                <h2 id="previewSheetTitle">Profile preview</h2>
                <?php echo $close; ?>
            </div>
            <div class="sheet-body">
                <?php echo $preview; ?>
                <div class="sheet-actions">
                    <?php echo $seeIt; ?>
                    <button type="button" class="text-button" data-close>Back to editing</button>
                </div>
            </div>
        </dialog>

        <!-- 2. Before something that was typed gets lost -->
        <?php
        $leaveWords = $account['approval_status'] === 'approved' ? 'Customers will still see your old profile.' : 'Your changes will be lost.';
        include __DIR__ . '/leave-sheet.php';
        ?>

    <?php else: ?>
        <!-- 1. A new email -->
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
                <p class="sheet-note">We’ll email you a link to confirm it’s yours.</p>
                <p class="message message-error" role="alert" hidden></p>
                <div class="sheet-actions">
                    <button type="submit" class="btn btn-main" data-busy="Sending…">Send link</button>
                </div>
            </form>
        </dialog>

        <!-- 2. A new phone number -->
        <dialog class="sheet work-sheet account-sheet" id="phoneSheet" aria-labelledby="phoneTitle">
            <div class="sheet-head">
                <h2 id="phoneTitle">Change phone number</h2>
                <?php echo $close; ?>
            </div>
            <form class="sheet-body soft-fields" id="phoneForm" action="actions/update-contact.php" method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="step" value="phone">
                <div class="form-field">
                    <label class="field-label" for="phone">Phone number</label>
                    <input type="text" inputmode="tel" class="field" id="phone" name="phone" value="<?php echo e(($typed['phone'] ?? '') ?: $phone); ?>" autocomplete="tel" aria-describedby="phoneNote phone_error" required>
                    <?php echo $mistake('phone'); ?>
                </div>
                <p class="sheet-note" id="phoneNote">Only Mendly uses this, to reach you about repairs.</p>
                <p class="message message-error" role="alert" hidden></p>
                <div class="sheet-actions">
                    <button type="submit" class="btn btn-main" data-busy="Saving…">Save number</button>
                </div>
            </form>
        </dialog>

        <!-- 3. A new password -->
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
                        <input type="password" class="field" id="newPassword" name="newPassword" autocomplete="new-password" data-rules="<?php echo e(passwordRules()); ?>" data-about="<?php echo e(implode(' ', [$name, $account['business_name'], $account['email']])); ?>" aria-describedby="newLength newPassword_error" required>
                        <?php echo eyeButton(); ?>
                    </div>
                    <ul class="password-rules" id="newLength" role="list">
                        <li><span class="visually-hidden">Not yet:</span> At least <?php echo PASSWORD_MIN_LENGTH; ?> characters</li>
                    </ul>
                    <?php echo $mistake('newPassword'); ?>
                </div>
                <p class="message message-error" role="alert" hidden></p>
                <div class="sheet-actions">
                    <button type="submit" class="btn btn-main" data-busy="Changing…">Change password</button>
                    <p>You’ll be logged out on your other devices.</p>
                </div>
            </form>
        </dialog>

        <!-- 4. Why the account can't be deleted yet. The server says it each time. -->
        <dialog class="sheet work-sheet" id="blockedSheet" aria-labelledby="blockedTitle" aria-describedby="blockedText">
            <div class="sheet-head">
                <h2 id="blockedTitle">You have open repairs</h2>
                <?php echo $close; ?>
            </div>
            <div class="sheet-body">
                <p id="blockedText"></p>
                <p class="message message-error" role="alert" hidden></p>
                <div class="sheet-actions">
                    <a class="btn btn-main" href="pages/my-requests-expert.php">See my requests</a>
                    <button type="button" class="btn btn-quiet" id="stopRequests" hidden>Stop taking new requests</button>
                </div>
            </div>
        </dialog>

        <!-- 5. Deleting it -->
        <dialog class="sheet work-sheet account-sheet" id="deleteSheet" aria-labelledby="deleteTitle" aria-describedby="deleteText">
            <div class="sheet-head">
                <h2 id="deleteTitle">Delete your account?</h2>
                <?php echo $close; ?>
            </div>
            <form class="sheet-body soft-fields" id="deleteForm" action="actions/delete-account.php" method="POST">
                <?php echo csrfField(); ?>
                <p id="deleteText">Your profile, photos and services will be removed. Customers keep their repair records, without your name. You can’t undo this.</p>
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
                    <button type="submit" class="btn btn-danger" data-busy="Deleting…">Delete account</button>
                    <button type="button" class="btn btn-quiet" data-close>Keep my account</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>
</main>

<div class="toasts"><div role="status"></div></div>

<?php include __DIR__ . '/home-footer.php'; ?>

<?php foreach ([...($isProfile ? ['pick-list'] : []), 'forms', 'tools', 'sheet', ...($isProfile ? ['leave-guard', 'service-photos', 'public-profile'] : ['account-security'])] as $script): ?>
    <script src="<?php echo asset("assets/js/$script.js"); ?>"></script>
<?php endforeach; ?>

</body>

</html>
