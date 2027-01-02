<?php
// My account of an expert (pages/profile.php): what customers see of them, their phone number, and
// what becomes of an account that is deleted. The forms of that page go to update-profile.php,
// update-contact.php, update-password.php and delete-account.php in actions/. What they do is in
// here, and in account.php, as far as it is the same for a customer.
require_once __DIR__ . '/account.php';
require_once __DIR__ . '/expert-profile.php';   // photoOfExpert(), yearsOfWork(), requestState()
require_once __DIR__ . '/locations.php';

const YEARS_BACK = 70;   // where the list of starting years ends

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
    $photo     = sentPhoto('businessPhoto');
    $isRemoved = !$photo && !empty($_POST['removePhoto']);

    savingPhoto('businessPhoto', $photo, fn() => inTransaction($conn, function () use ($conn, $expertId, $words, $photo, $isRemoved): void {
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
    }));

    // The header shows both on every page
    $_SESSION['full_name'] = $words['fullName'];
    if ($photo || $isRemoved) {
        ['avatar' => $data, 'avatar_mime' => $type] = allRows($conn, 'SELECT avatar, avatar_mime FROM experts WHERE expert_id = ?', [$expertId])[0];
        $_SESSION['avatar'] = imageDataUri($data, $type);
    }
    return ['done' => 'Profile saved', 'hasAvatar' => !empty($_SESSION['avatar'])];
}

// ---------------------------------------------------------------------
// The phone number
// ---------------------------------------------------------------------
function changePhone(mysqli $conn, int $expertId): array
{
    $phone = phoneNumber(sentText('phone')) ?? throw wrongField('phone', INVALID_PHONE_MESSAGE);
    runSql($conn, 'UPDATE experts SET phone = ? WHERE expert_id = ?', [$phone, $expertId]);
    return ['done' => 'Phone number saved'];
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
    withPassword($conn, 'expert', $expertId, 'deletePassword', 'That isn’t your password.');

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
        revokeAccess($conn, 'expert', $expertId, $email);

        if (!allRows($conn, 'SELECT service_id FROM services WHERE expert_id = ? LIMIT 1', [$expertId])) {
            runSql($conn, 'DELETE FROM experts WHERE expert_id = ?', [$expertId]);
            return $files;
        }
        runSql($conn, 'DELETE f FROM favorites f INNER JOIN services s ON s.service_id = f.service_id WHERE s.expert_id = ?', [$expertId]);
        runSql($conn, 'DELETE i FROM service_images i INNER JOIN services s ON s.service_id = i.service_id WHERE s.expert_id = ?', [$expertId]);
        runSql($conn, 'DELETE FROM expert_favorites WHERE expert_id = ?', [$expertId]);
        runSql($conn, 'DELETE FROM application_actions WHERE expert_id = ?', [$expertId]);
        runSql($conn, "UPDATE services SET status = 'inactive', description = NULL WHERE expert_id = ?", [$expertId]);
        runSql($conn, "UPDATE experts SET full_name = ?, email = ?, password = ?, phone = '', state = '', city = '', business_name = '',
                experience = '', repairing_since = NULL, years_experience = 0, description = NULL, bio = NULL,
                photo_path = NULL, photo_path_mime = NULL, avatar = NULL, avatar_mime = NULL,
                completed_repairs = 0, response_rate = 0, average_response_time = NULL, verified = FALSE, accepting_requests = FALSE,
                approval_status = 'rejected', rejection_reason = NULL, reviewed_at = NULL, deleted_at = CURRENT_TIMESTAMP
            WHERE expert_id = ?", [FORMER_EXPERT, "deleted-expert-$expertId", lostPassword(), $expertId]);
        return $files;
    });

    // Also those that were uploaded for a service and never saved
    foreach (glob(dirname(__DIR__) . "/uploads/services/draft_{$expertId}_*") ?: [] as $file) {
        @unlink($file);
    }
    return leaveMendly($conn, $files);
}
