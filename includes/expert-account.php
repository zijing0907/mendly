<?php
// My account of an expert (pages/profile.php): what customers see of them, the email, phone number
// and password behind it, and what becomes of an account that is deleted. The forms of that page go
// to update-profile.php, update-contact.php, update-password.php and delete-account.php in
// actions/. What they do is in here.
require_once __DIR__ . '/expert-profile.php';   // photoOfExpert(), yearsOfWork(), requestState()
require_once __DIR__ . '/locations.php';
require_once __DIR__ . '/login-guard.php';      // passwordMatches(), allowResetLink()
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/ai.php';               // photoRejectionReason()

const WORKSHOP_MB = 5;    // for the photo
const YEARS_BACK  = 70;   // where the list of starting years ends
const LINK_HOURS  = 24;   // how long the link for a new email works

// What the page shows of an account, or null if it is gone. The portrait is usually the same photo
// as the one of the workshop, and then it doesn't count as one of its own.
function expertAccount(mysqli $conn, int $expertId): ?array
{
    $isPhoto = "IN ('image/jpeg', 'image/png', 'image/webp')";   // as in api/expert-photo.php
    return allRows($conn, "SELECT expert_id, full_name, email, phone, state, city, business_name, description,
            repairing_since, experience, years_experience, approval_status, rejection_reason,
            UNIX_TIMESTAMP(created_at) AS joined_time,
            LENGTH(photo_path) > 0 AND photo_path_mime $isPhoto AS has_photo,
            LENGTH(avatar) > 0 AND avatar_mime $isPhoto AND NOT avatar <=> photo_path AS has_portrait
        FROM experts WHERE expert_id = ?", [$expertId])[0] ?? null;
}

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
    redirect('pages/profile.php' . ($form === 'profile' ? '' : '?tab=security'));
}

function wrongField(string $field, string $words): Refusal
{
    return new Refusal($words, 422, ['errors' => [$field => $words]]);
}

// The password once more, before something important changes. Guessing it is as slow here as at the
// login. $wrong is what to say then. Returns the account.
function withPassword(mysqli $conn, int $expertId, string $field, string $wrong): array
{
    $account = allRows($conn, 'SELECT full_name, business_name, email, password FROM experts WHERE expert_id = ?', [$expertId])[0]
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
// The public profile
// ---------------------------------------------------------------------
// The years to choose from, the latest first. The one that is saved is always among them.
function startingYears(?int $saved): array
{
    $now   = (int) malaysianTime()->format('Y');
    $years = range($now, $now - YEARS_BACK);
    return $saved === null || in_array($saved, $years, true) ? $years : [...$years, $saved];
}

// What came with the form: [the words, what is wrong with each field]. An account from before there
// was a starting year can go on without one, but nobody can take one back.
function sentProfile(?int $savedYear): array
{
    $words = [];
    foreach (['fullName', 'repairingSince', 'businessName', 'state', 'city', 'description'] as $field) {
        $words[$field] = sentText($field);
    }
    $isYear  = in_array($words['repairingSince'], array_map('strval', startingYears($savedYear)), true);
    $isState = isset((STATES + FEDERAL_TERRITORIES)[$words['state']]);

    return [$words, array_filter([
        'fullName'       => isFullName($words['fullName']) ? '' : INVALID_NAME_MESSAGE,
        'repairingSince' => $isYear || $words['repairingSince'] === '' && $savedYear === null ? '' : 'Please choose the year you started.',
        'businessName'   => $words['businessName'] === '' || isBusinessName($words['businessName']) ? '' : INVALID_BUSINESS_NAME_MESSAGE,
        'state'          => $isState ? '' : 'Please select your state.',
        'city'           => isCityInState($words['city'], $words['state']) ? '' : 'Please select your city or area.',
        'description'    => isDescription($words['description']) ? '' : 'Please write 20 to 300 characters about your work.',
    ])];
}

// The new photo of the workshop, as [its bytes, its type], or null if none came along. What it is,
// the file says itself, not its name.
function sentWorkshopPhoto(): ?array
{
    $file  = $_FILES['businessPhoto'] ?? [];
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $type = $error === UPLOAD_ERR_OK ? (@getimagesize($file['tmp_name']) ?: [])[2] ?? 0 : 0;
    $why  = match (true) {
        in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > WORKSHOP_MB * 1024 * 1024
            => 'Please choose a photo of up to ' . uploadLimitMB(WORKSHOP_MB) . ' MB.',
        $error !== UPLOAD_ERR_OK                                => 'We couldn’t read that photo. Please try again.',
        !in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) => 'Please choose a JPG or PNG photo.',
        photoRejectionReason($file['tmp_name']) !== null        => 'That photo didn’t pass our safety check. Please choose a different one.',
        default                                                 => '',
    };
    if ($why !== '') {
        throw wrongField('businessPhoto', $why);
    }
    return [(string) file_get_contents($file['tmp_name']), image_type_to_mime_type($type)];
}

// All of it is saved, or nothing. The earlier photo only goes together with that. The approval, the
// reviews and the numbers of an expert aren't touched, and neither is the experience from the
// sign-up form, which counts as long as there is no starting year (yearsOfWork in experts.php).
function saveProfile(mysqli $conn, int $expertId): array
{
    $savedYear        = allRows($conn, 'SELECT repairing_since FROM experts WHERE expert_id = ?', [$expertId])[0]['repairing_since'] ?? null;
    [$words, $errors] = sentProfile($savedYear);
    if ($errors) {
        throw new Refusal(reset($errors), 422, ['errors' => $errors]);
    }
    $photo     = sentWorkshopPhoto();
    $isRemoved = !$photo && !empty($_POST['removePhoto']);

    try {
        inTransaction($conn, function () use ($conn, $expertId, $words, $photo, $isRemoved): void {
            runSql($conn, 'UPDATE experts SET full_name = ?, repairing_since = ?, business_name = ?, state = ?, city = ?, description = ? WHERE expert_id = ?', [
                $words['fullName'], $words['repairingSince'] ?: null, $words['businessName'], $words['state'], $words['city'], $words['description'], $expertId,
            ]);
            // The small photo in the header and in the chat is the same one
            if ($photo) {
                runSql($conn, 'UPDATE experts SET photo_path = ?, photo_path_mime = ? WHERE expert_id = ?', [...$photo, $expertId]);
                runSql($conn, 'UPDATE experts SET avatar = photo_path, avatar_mime = photo_path_mime WHERE expert_id = ?', [$expertId]);
            } elseif ($isRemoved) {
                runSql($conn, 'UPDATE experts SET avatar = NULL, avatar_mime = NULL WHERE expert_id = ? AND avatar = photo_path', [$expertId]);
                runSql($conn, 'UPDATE experts SET photo_path = NULL, photo_path_mime = NULL WHERE expert_id = ?', [$expertId]);
            }
        });
    } catch (RuntimeException $problem) {
        // Some databases take less at once than a photo can have (max_allowed_packet)
        if ($photo && in_array($problem->getCode(), [1153, 2006], true)) {
            throw wrongField('businessPhoto', 'This photo is too large for us. Please choose a smaller one.');
        }
        throw $problem;
    }

    // The header shows both on every page
    $_SESSION['full_name'] = $words['fullName'];
    if ($photo || $isRemoved) {
        ['avatar' => $data, 'avatar_mime' => $type] = allRows($conn, 'SELECT avatar, avatar_mime FROM experts WHERE expert_id = ?', [$expertId])[0];
        $_SESSION['avatar'] = imageDataUri($data, $type);
    }
    return ['done' => 'Profile saved', 'hasAvatar' => !empty($_SESSION['avatar'])];
}

// ---------------------------------------------------------------------
// The phone number and the password
// ---------------------------------------------------------------------
// "0123456789" as people in Malaysia write it: "+60 12-345 6789". After 08 the area has one digit
// more. What isn't such a number stays as it is.
function phoneInWords(string $phone): string
{
    $number = phoneNumber($phone);
    if ($number === null) {
        return $phone;
    }
    preg_match($number[1] === '8' ? '/^0(8\d)(\d{3})(\d{3})$/' : '/^0(1\d|\d)(\d{3,4})(\d{4})$/', $number, $part);
    return "+60 {$part[1]}-{$part[2]} {$part[3]}";
}

function changePhone(mysqli $conn, int $expertId): array
{
    $phone = phoneNumber(sentText('phone')) ?? throw wrongField('phone', INVALID_PHONE_MESSAGE);
    runSql($conn, 'UPDATE experts SET phone = ? WHERE expert_id = ?', [$phone, $expertId]);
    return ['done' => 'Phone number saved'];
}

function changePassword(mysqli $conn, int $expertId): array
{
    $account = withPassword($conn, $expertId, 'currentPassword', 'That isn’t your current password.');
    $new     = is_string($_POST['newPassword'] ?? null) ? $_POST['newPassword'] : '';
    $mistake = newPasswordError($new, [$account['full_name'], $account['business_name'], $account['email']]);
    if ($mistake !== null) {
        throw wrongField('newPassword', PASSWORD_ERROR_MESSAGES[$mistake]);
    }
    $hash = hashPassword($new);
    runSql($conn, 'UPDATE experts SET password = ? WHERE expert_id = ?', [$hash, $expertId]);

    // Every other browser is logged out now. "Remember me" and the links that wait in an inbox are
    // over too, and only this browser stays in (includes/auth.php).
    forgetAllLogins($conn, 'expert', $expertId);
    forgetLogin($conn);
    cancelResetLinks($conn, 'expert', $account['email']);
    renewLogin($hash);
    return ['done' => 'Password changed'];
}

// ---------------------------------------------------------------------
// The email
// ---------------------------------------------------------------------
// A new one only counts once its owner has opened the link that we send there. Until then they log
// in with the old one, and here is what waits: the email, whether its link still works, and how many
// seconds it takes until the next one may go out. Null if nothing waits.
function waitingEmail(mysqli $conn, int $expertId): ?array
{
    $row = allRows($conn, 'SELECT new_email AS email, expires_at > NOW() AS is_open FROM email_changes WHERE expert_id = ?', [$expertId])[0] ?? null;
    return $row ? $row + ['wait' => resetWait($row['email'])] : null;
}

// An email belongs to one account only, of a customer or of an expert
function isEmailTaken(mysqli $conn, string $email, int $expertId): bool
{
    return (bool) allRows($conn, 'SELECT 1 FROM customers WHERE email = ? UNION ALL SELECT 1 FROM experts WHERE email = ? AND expert_id <> ?', [$email, $email, $expertId]);
}

function changeEmail(mysqli $conn, int $expertId): array
{
    $email = sentText('newEmail');
    if (!isEmailAddress($email) || mb_strlen($email) > 100) {
        throw wrongField('newEmail', 'Please enter a valid email address.');
    }
    $account = withPassword($conn, $expertId, 'emailPassword', 'That isn’t your password.');
    if (strcasecmp($email, $account['email']) === 0) {
        throw wrongField('newEmail', 'This is the email you have now.');
    }
    if (isEmailTaken($conn, $email, $expertId)) {
        throw wrongField('newEmail', 'Another Mendly account uses this email.');
    }
    sendEmailLink($conn, $expertId, $email);
    return ['done' => 'We’ve sent you a link'];
}

function sendEmailAgain(mysqli $conn, int $expertId): array
{
    $email = waitingEmail($conn, $expertId)['email'] ?? throw new Refusal('There is no new email to confirm any more.', 409);
    if (isEmailTaken($conn, $email, $expertId)) {
        throw new Refusal('Another Mendly account uses this email now. Please choose a different one.', 409);
    }
    sendEmailLink($conn, $expertId, $email);
    return ['done' => 'We’ve sent you a new link'];
}

function keepOldEmail(mysqli $conn, int $expertId): array
{
    runSql($conn, 'DELETE FROM email_changes WHERE expert_id = ?', [$expertId]);
    unset($_SESSION['email_link']);
    return ['done' => 'Your email stays the same'];
}

// The email goes out first, and what its link is for is written down after that. So if it can't be
// delivered, all stays as it was, also an earlier link. The limits are those of the links for a new
// password. Only a hash of the link is kept, so nobody can read it in the database.
function sendEmailLink(mysqli $conn, int $expertId, string $email): void
{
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
    runSql($conn, 'REPLACE INTO email_changes (expert_id, new_email, token_hash, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ' . LINK_HOURS . ' HOUR)', [
        $expertId, $email, hash('sha256', $token),
    ]);
    // Demo mode, as for a new password (actions/send-reset-link.php): the page shows the link
    $_SESSION['email_link'] = mailConfigured() ? null : $link;
}

// What a link is for, or null if it doesn't work (any more). The account is locked with it if it is
// about to change.
function emailChangeOf(mysqli $conn, string $token, bool $isToChange = false): ?array
{
    return allRows($conn, 'SELECT c.expert_id, c.new_email, u.email FROM email_changes c INNER JOIN experts u ON u.expert_id = c.expert_id
        WHERE c.token_hash = ? AND c.expires_at > NOW()' . ($isToChange ? ' FOR UPDATE' : ''), [hash('sha256', $token)])[0] ?? null;
}

// The link was opened, and whoever did it wants the new email. A link works once. Returns what
// happened ('done', 'expired', or 'taken' if another account has that email by now), and the old one.
function confirmEmail(mysqli $conn, string $token): array
{
    $old = '';
    try {
        $result = inTransaction($conn, function () use ($conn, $token, &$old): string {
            $change = emailChangeOf($conn, $token, true);
            if (!$change) {
                return 'expired';
            }
            ['expert_id' => $expertId, 'new_email' => $email, 'email' => $old] = $change;
            runSql($conn, 'DELETE FROM email_changes WHERE expert_id = ?', [$expertId]);
            if (isEmailTaken($conn, $email, $expertId)) {
                return 'taken';
            }
            runSql($conn, 'UPDATE experts SET email = ? WHERE expert_id = ?', [$email, $expertId]);
            cancelResetLinks($conn, 'expert', $old);
            return 'done';
        });
    } catch (RuntimeException $problem) {
        if ($problem->getCode() !== 1062) {   // another expert has just got it
            throw $problem;
        }
        $result = 'taken';
    }
    unset($_SESSION['email_link']);
    return [$result, $old];
}

// ---------------------------------------------------------------------
// Deleting the account
// ---------------------------------------------------------------------
// What is still open, and how many: 'repairs' to finish, 'requests' to answer, and 'quotes' that
// wait for an answer of the customer
function openWork(mysqli $conn, int $expertId): array
{
    $open = ['repairs' => 0, 'requests' => 0, 'quotes' => 0];
    foreach (allRows($conn, "SELECT rq.status,
            (SELECT q.status FROM quotations q WHERE q.request_id = rq.request_id ORDER BY q.version DESC LIMIT 1) AS quotation
        FROM repair_requests rq INNER JOIN services s ON s.service_id = rq.service_id
        WHERE s.expert_id = ? AND COALESCE(rq.status, '') NOT IN ('Completed', 'Cancelled')", [$expertId]) as $request) {
        $open[match (requestState($request['status'], $request['quotation'])) {
            'awaiting' => 'requests',
            'quoted'   => 'quotes',
            default    => 'repairs',
        }]++;
    }
    return array_filter($open);
}

// Why an account can't be deleted now, for the dialog that says so: its title, its words, and
// whether the expert can still stop taking new requests. Null if nothing is open.
function whyNotDelete(mysqli $conn, int $expertId): ?array
{
    $open = openWork($conn, $expertId);
    if (!$open) {
        return null;
    }
    $words = [
        'repairs'  => ['finish 1 repair', 'finish %d repairs'],
        'requests' => ['answer 1 request', 'answer %d requests'],
        'quotes'   => ['wait for the answer to 1 quote', 'wait for the answers to %d quotes'],
    ];
    $steps = array_map(fn(string $what, int $number): string => sprintf($words[$what][$number === 1 ? 0 : 1], $number), array_keys($open), $open);
    $last  = array_pop($steps);
    return [
        'title'    => isset($open['repairs']) ? 'You have open repairs' : 'You have open requests',
        'text'     => ucfirst($steps ? implode(', ', $steps) . " and $last" : $last) . ', then you can delete your account.',
        'canPause' => (bool) allRows($conn, "SELECT 1 FROM experts WHERE expert_id = ? AND approval_status = 'approved' AND accepting_requests", [$expertId]),
    ];
}

// The account goes, and with it the public page, the photos, and every service that nobody ever
// asked for. What customers have keeps its place: their requests, quotes, photos and reviews, and
// the conversations of those who had something repaired here. For them the row of the expert and the
// services of those requests stay, but empty: without a name, contact details, photos or words, and
// with a password that nobody knows. Without such a request nothing stays.
function deleteExpert(mysqli $conn, int $expertId): array
{
    withPassword($conn, $expertId, 'deletePassword', 'That isn’t your password.');

    $files = inTransaction($conn, function () use ($conn, $expertId): array {
        // A new request waits for this row (saveRequest in requests.php), so nothing can come in
        // between the last look at what is open and the end
        $email = allRows($conn, 'SELECT email FROM experts WHERE expert_id = ? FOR UPDATE', [$expertId])[0]['email'];
        if ($why = whyNotDelete($conn, $expertId)) {
            throw new Refusal($why['text'], 409, ['blocked' => $why]);
        }

        $isOver = 'c.expert_id = ? AND NOT EXISTS (SELECT 1 FROM repair_requests rq INNER JOIN services s ON s.service_id = rq.service_id
            WHERE s.expert_id = c.expert_id AND rq.customer_id = c.customer_id)';
        $files  = serviceUploads($conn, $expertId) + applicationUploads($conn, $expertId) + array_column(allRows($conn, "SELECT m.attachment_path AS path, 'chat/chat_[0-9]+' AS owner
            FROM messages m INNER JOIN conversations c ON c.conversation_id = m.conversation_id
            WHERE m.attachment_path IS NOT NULL AND $isOver", [$expertId]), 'owner', 'path');

        runSql($conn, "DELETE c FROM conversations c WHERE $isOver", [$expertId]);
        runSql($conn, 'DELETE s FROM services s WHERE s.expert_id = ? AND NOT EXISTS (SELECT 1 FROM repair_requests rq WHERE rq.service_id = s.service_id)', [$expertId]);
        runSql($conn, "DELETE FROM password_resets WHERE role = 'expert' AND email = ?", [$email]);
        runSql($conn, "DELETE FROM remember_tokens WHERE user_type = 'expert' AND user_id = ?", [$expertId]);

        if (!allRows($conn, 'SELECT service_id FROM services WHERE expert_id = ? LIMIT 1', [$expertId])) {
            runSql($conn, 'DELETE FROM experts WHERE expert_id = ?', [$expertId]);
            return $files;
        }
        runSql($conn, 'DELETE f FROM favorites f INNER JOIN services s ON s.service_id = f.service_id WHERE s.expert_id = ?', [$expertId]);
        runSql($conn, 'DELETE i FROM service_images i INNER JOIN services s ON s.service_id = i.service_id WHERE s.expert_id = ?', [$expertId]);
        runSql($conn, 'DELETE FROM expert_favorites WHERE expert_id = ?', [$expertId]);
        runSql($conn, 'DELETE FROM email_changes WHERE expert_id = ?', [$expertId]);
        runSql($conn, 'DELETE FROM application_actions WHERE expert_id = ?', [$expertId]);
        runSql($conn, "UPDATE services SET status = 'inactive', description = NULL WHERE expert_id = ?", [$expertId]);
        runSql($conn, "UPDATE experts SET full_name = ?, email = ?, password = ?, phone = '', state = '', city = '', business_name = '',
                experience = '', repairing_since = NULL, years_experience = 0, description = NULL, bio = NULL,
                photo_path = NULL, photo_path_mime = NULL, avatar = NULL, avatar_mime = NULL,
                completed_repairs = 0, response_rate = 0, average_response_time = NULL, verified = FALSE, accepting_requests = FALSE,
                approval_status = 'rejected', rejection_reason = NULL, reviewed_at = NULL, deleted_at = CURRENT_TIMESTAMP
            WHERE expert_id = ?", [FORMER_EXPERT, "deleted-expert-$expertId", hashPassword(bin2hex(random_bytes(32))), $expertId]);
        return $files;
    });

    // The files go last, when nothing can go wrong any more. Photos that were uploaded for a service
    // and never saved are among them.
    deleteUploads($conn, $files);
    foreach (glob(dirname(__DIR__) . "/uploads/services/draft_{$expertId}_*") ?: [] as $file) {
        @unlink($file);
    }
    forgetLogin($conn);
    session_unset();
    session_destroy();
    return ['next' => 'pages/login.php?deleted=1'];
}
