<?php
// What My account of a customer and of an expert have in common (pages/profile.php): how its forms
// are answered, a new photo, a new password, a new email, and logging out for good. What only one
// of them has is in customer-account.php and expert-account.php. $role is 'customer' or 'expert'
// here, and $id the number of the account.
require_once __DIR__ . '/login-guard.php';      // passwordMatches(), allowResetLink()
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/ai.php';               // photoRejectionReason()

const ACCOUNT_PHOTO_MB = 5;
const LINK_HOURS       = 24;   // how long the link for a new email works

// Where the accounts of each role are: the table, its number, and the emails that wait for a link.
// Those of customers and experts are apart, so a link can only ever change the account it is for.
const ACCOUNTS = [
    'customer' => ['customers', 'customer_id', 'customer_email_changes'],
    'expert'   => ['experts', 'expert_id', 'email_changes'],
];

// ---------------------------------------------------------------------
// The forms
// ---------------------------------------------------------------------
// How each of them is answered. A script gets JSON: "done", what to say now that it has worked, or
// "errors", what is wrong with each field. Without scripts the page loads again and says it once,
// with what was typed. "next" leads to another page.
function answerForm(string $form, callable $work): never
{
    if (wantsJson()) {
        answerJson(fn(): array => ['success' => true] + $work());
    }
    try {
        $answer = $work();
    } catch (Refusal $refusal) {
        if ($refusal->getCode() === 401) {
            redirect('pages/login.php');
        }
        $answer = ['problem' => implode(' ', $refusal->more['errors'] ?? [$refusal->getMessage()])];
    } catch (RuntimeException $problem) {
        error_log('Mendly: ' . $problem->getMessage());
        $answer = ['problem' => 'Something went wrong. Please try again.'];
    }
    if (isset($answer['next'])) {
        redirect($answer['next']);
    }

    // Never a password
    $texts = ['fullName', 'repairingSince', 'businessName', 'state', 'city', 'description', 'phone', 'newEmail'];
    $_SESSION['account_note'] = $answer + ['form' => $form, 'typed' => array_map('sentText', array_combine($texts, $texts))];
    redirect('pages/profile.php' . ($form === 'profile' || currentRole() === 'customer' ? '' : '?tab=security'));
}

function wrongField(string $field, string $words): Refusal
{
    return new Refusal($words, 422, ['errors' => [$field => $words]]);
}

// The password once more, before something important changes. Guessing it is as slow here as at the
// login. $wrong is what to say then. Returns the account.
function withPassword(mysqli $conn, string $role, int $id, string $field, string $wrong): array
{
    [$table, $number] = ACCOUNTS[$role];
    $names   = $role === 'expert' ? 'full_name, business_name' : 'full_name';
    $account = allRows($conn, "SELECT $names, email, password FROM $table WHERE $number = ? AND deleted_at IS NULL", [$id])[0]
        ?? throw new Refusal('Please log in first.', 401);
    $typed   = is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
    if ($typed === '') {
        throw wrongField($field, 'Please enter your password.');
    }
    if ($minutes = loginLockedMinutes('login', $account['email'])) {
        throw wrongField($field, 'Too many tries. Please wait ' . ($minutes === 1 ? '1 minute' : "$minutes minutes") . ', then try again.');
    }
    $isRight = passwordMatches($typed, $account['password']);
    recordLoginAttempt('login', $account['email'], $isRight);
    return $isRight ? $account : throw wrongField($field, $wrong);
}

// ---------------------------------------------------------------------
// A photo
// ---------------------------------------------------------------------
// The one that came with the form, as [its bytes, its type], or null if none did. What it is, the
// file says itself, not its name.
function sentPhoto(string $field): ?array
{
    $file  = $_FILES[$field] ?? [];
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $type = $error === UPLOAD_ERR_OK ? (@getimagesize($file['tmp_name']) ?: [])[2] ?? 0 : 0;
    $why  = match (true) {
        in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > ACCOUNT_PHOTO_MB * 1024 * 1024
            => 'Please choose a photo of up to ' . uploadLimitMB(ACCOUNT_PHOTO_MB) . ' MB.',
        $error !== UPLOAD_ERR_OK                                => 'We couldn’t read that photo. Please try again.',
        !in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) => 'Please choose a JPG or PNG photo.',
        photoRejectionReason($file['tmp_name']) !== null        => 'That photo didn’t pass our safety check. Please choose a different one.',
        default                                                 => '',
    };
    if ($why !== '') {
        throw wrongField($field, $why);
    }
    return [(string) file_get_contents($file['tmp_name']), image_type_to_mime_type($type)];
}

// Saves it ($work), or says that it is too large: some databases take less at once than a photo can
// have (max_allowed_packet)
function savingPhoto(string $field, ?array $photo, callable $work): void
{
    try {
        $work();
    } catch (RuntimeException $problem) {
        if ($photo && in_array($problem->getCode(), [1153, 2006], true)) {
            throw wrongField($field, 'This photo is too large for us. Please choose a smaller one.');
        }
        throw $problem;
    }
}

// The photo at the top of the card that says whose account it is, on both pages
function embroidery(): string
{
    return '<img class="profile-cover" src="assets/images/account/embroidery.webp"
        srcset="assets/images/account/embroidery-640.webp 640w, assets/images/account/embroidery.webp 1280w"
        sizes="(max-width: 760px) 100vw, 460px" width="1280" height="720" alt="">';
}

// ---------------------------------------------------------------------
// The phone number and the password
// ---------------------------------------------------------------------
// "0123456789" as people in Malaysia write it: "+60 12-345 6789", or "012-345 6789" without the
// code of the country. After 08 the area has one digit more. What isn't such a number stays as it is.
function phoneInWords(string $phone, bool $hasCode = true): string
{
    $number = phoneNumber($phone);
    if ($number === null) {
        return $phone;
    }
    preg_match($number[1] === '8' ? '/^0(8\d)(\d{3})(\d{3})$/' : '/^0(1\d|\d)(\d{3,4})(\d{4})$/', $number, $part);
    return ($hasCode ? '+60 ' : '0') . "{$part[1]}-{$part[2]} {$part[3]}";
}

function changePassword(mysqli $conn, string $role, int $id): array
{
    $account = withPassword($conn, $role, $id, 'currentPassword', 'That isn’t your current password.');
    $new     = is_string($_POST['newPassword'] ?? null) ? $_POST['newPassword'] : '';
    $mistake = newPasswordError($new, [$account['full_name'], $account['business_name'] ?? '', $account['email']]);
    if ($mistake !== null) {
        throw wrongField('newPassword', mb_strlen($new) < PASSWORD_MIN_LENGTH
            ? 'Use at least ' . PASSWORD_MIN_LENGTH . ' characters.' : PASSWORD_ERROR_MESSAGES[$mistake]);
    }
    [$table, $number] = ACCOUNTS[$role];
    $hash = hashPassword($new);
    runSql($conn, "UPDATE $table SET password = ? WHERE $number = ? AND deleted_at IS NULL", [$hash, $id]);

    // Every other browser is logged out now. "Remember me" and the links that wait in an inbox are
    // over too, and only this browser stays in (includes/auth.php).
    forgetAllLogins($conn, $role, $id);
    forgetLogin($conn);
    cancelResetLinks($conn, $role, $account['email']);
    renewLogin($hash);
    return ['done' => 'Password changed'];
}

// ---------------------------------------------------------------------
// The email
// ---------------------------------------------------------------------
// A new one only counts once its owner has opened the link that we send there. Until then they log
// in with the old one, and here is what waits: the email, whether its link still works, and how many
// seconds it takes until the next one may go out. Null if nothing waits.
function waitingEmail(mysqli $conn, string $role, int $id): ?array
{
    [, $number, $changes] = ACCOUNTS[$role];
    $row = allRows($conn, "SELECT new_email AS email, expires_at > NOW() AS is_open FROM $changes WHERE $number = ?", [$id])[0] ?? null;
    return $row ? $row + ['wait' => resetWait($row['email'])] : null;
}

// An email belongs to one account only, of a customer or of an expert. Before it changes
// ($isToChange) nobody else can take it until the end of the transaction.
function isEmailTaken(mysqli $conn, string $role, int $id, string $email, bool $isToChange = false): bool
{
    foreach (ACCOUNTS as $each => [$table, $number]) {
        if (allRows($conn, "SELECT 1 FROM $table WHERE email = ? AND $number <> ?" . ($isToChange ? ' FOR UPDATE' : ''), [$email, $each === $role ? $id : 0])) {
            return true;
        }
    }
    return false;
}

function changeEmail(mysqli $conn, string $role, int $id): array
{
    $email = sentText('newEmail');
    if (!isEmailAddress($email) || mb_strlen($email) > 100) {
        throw wrongField('newEmail', 'Please enter a valid email address.');
    }
    $account = withPassword($conn, $role, $id, 'emailPassword', 'That isn’t your password.');
    if (strcasecmp($email, $account['email']) === 0) {
        throw wrongField('newEmail', 'This is the email you have now.');
    }
    if (isEmailTaken($conn, $role, $id, $email)) {
        throw wrongField('newEmail', 'Another Mendly account uses this email.');
    }
    sendEmailLink($conn, $role, $id, $email);
    return ['done' => mailConfigured() ? 'We’ve sent you a link' : 'Your link is ready'];
}

function sendEmailAgain(mysqli $conn, string $role, int $id): array
{
    $email = waitingEmail($conn, $role, $id)['email'] ?? throw new Refusal('There is no new email to confirm any more.', 409);
    if (isEmailTaken($conn, $role, $id, $email)) {
        throw new Refusal('Another Mendly account uses this email now. Please choose a different one.', 409);
    }
    sendEmailLink($conn, $role, $id, $email);
    return ['done' => mailConfigured() ? 'We’ve sent you a new link' : 'Your new link is ready'];
}

function keepOldEmail(mysqli $conn, string $role, int $id): array
{
    [, $number, $changes] = ACCOUNTS[$role];
    runSql($conn, "DELETE FROM $changes WHERE $number = ?", [$id]);
    unset($_SESSION['email_link']);
    return ['done' => 'Your email stays the same'];
}

// The email goes out first, and what its link is for is written down after that. So if it can't be
// delivered, all stays as it was, also an earlier link. The limits are those of the links for a new
// password. Only a hash of the link is kept, so nobody can read it in the database.
function sendEmailLink(mysqli $conn, string $role, int $id, string $email): void
{
    if (!mailConfigured() && !mayShowLink()) {
        throw new Refusal(NO_EMAIL . ' Your email stays the same.', 503);
    }
    if (!allowResetLink($email)) {
        $wait = resetWait($email);
        throw new Refusal('Please wait ' . ($wait > 60 ? ceil($wait / 60) . ' minutes' : 'a minute') . ', then ask for another link.', 429);
    }
    $token = bin2hex(random_bytes(32));
    $link  = appUrl("pages/confirm-email.php?token=$token");
    if (mailConfigured() && !sendMail(
        $email,
        'Confirm your new Mendly email',
        "Hi,\n\n"
        . "Somebody (hopefully you) wants to use this email for their Mendly account.\n\n"
        . "Confirm that it's yours here:\n$link\n\n"
        . 'This link works once and expires in ' . LINK_HOURS . " hours. If this wasn't you, you can ignore this email.\n\n"
        . "- The Mendly team\n"
    )) {
        throw new Refusal('We couldn’t send the email. Please try again in a minute.', 503);
    }
    [, $number, $changes] = ACCOUNTS[$role];
    runSql($conn, "REPLACE INTO $changes ($number, new_email, token_hash, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL " . LINK_HOURS . ' HOUR)', [
        $id, $email, hash('sha256', $token),
    ]);
    // Demo mode, as for a new password (actions/send-reset-link.php): the page shows the link
    $_SESSION['email_link'] = mayShowLink() ? $link : null;
}

// What a link is for, or null if it doesn't work (any more): the role and the number of the
// account, its email, and the new one. The account is locked with it if it is about to change.
function emailChangeOf(mysqli $conn, string $token, bool $isToChange = false): ?array
{
    foreach (ACCOUNTS as $role => [$table, $number, $changes]) {
        $change = allRows($conn, "SELECT c.$number AS id, c.new_email, u.email FROM $changes c INNER JOIN $table u ON u.$number = c.$number
            WHERE c.token_hash = ? AND c.expires_at > NOW() AND u.deleted_at IS NULL" . ($isToChange ? ' FOR UPDATE' : ''), [hash('sha256', $token)])[0] ?? null;
        if ($change) {
            return ['role' => $role] + $change;
        }
    }
    return null;
}

// The link was opened, and whoever did it wants the new email. A link works once. Returns what
// happened ('done', 'expired', or 'taken' if another account has that email by now), and the old one.
function confirmEmail(mysqli $conn, string $token): array
{
    $old = '';
    try {
        reserveEmail($conn, emailChangeOf($conn, $token)['new_email'] ?? '');
        $result = inTransaction($conn, function () use ($conn, $token, &$old): string {
            $change = emailChangeOf($conn, $token, true);
            if (!$change) {
                return 'expired';
            }
            ['role' => $role, 'id' => $id, 'new_email' => $email, 'email' => $old] = $change;
            [$table, $number, $changes] = ACCOUNTS[$role];
            runSql($conn, "DELETE FROM $changes WHERE $number = ?", [$id]);
            if (isEmailTaken($conn, $role, $id, $email, true)) {
                return 'taken';
            }
            runSql($conn, "UPDATE $table SET email = ? WHERE $number = ?", [$email, $id]);
            cancelResetLinks($conn, $role, $old);
            return 'done';
        });
    } catch (RuntimeException $problem) {
        if ($problem->getCode() !== 1062) {   // somebody else has just got it
            throw $problem;
        }
        $result = 'taken';
    }
    unset($_SESSION['email_link']);
    return [$result, $old];
}

// ---------------------------------------------------------------------
// The end of an account
// ---------------------------------------------------------------------
// Everything in it that could still let somebody in
function revokeAccess(mysqli $conn, string $role, int $id, string $email): void
{
    runSql($conn, 'DELETE FROM password_resets WHERE role = ? AND email = ?', [$role, $email]);
    runSql($conn, 'DELETE FROM remember_tokens WHERE user_type = ? AND user_id = ?', [$role, $id]);
    runSql($conn, 'DELETE FROM ' . ACCOUNTS[$role][2] . ' WHERE ' . ACCOUNTS[$role][1] . ' = ?', [$id]);
}

// A password that nobody knows, for a row that stays for the other side of its repairs. It also
// ends the sessions in other browsers.
function lostPassword(): string
{
    return hashPassword(bin2hex(random_bytes(32)));
}

// The files go last, when nothing can go wrong any more, and so does the login of this browser
function leaveMendly(mysqli $conn, array $files): array
{
    deleteUploads($conn, $files);
    forgetLogin($conn);
    session_unset();
    session_destroy();
    return ['next' => 'pages/login.php?deleted=1'];
}
