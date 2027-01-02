<?php
// My account of a customer (pages/profile.php): their details, and what becomes of an account that
// is deleted. Its forms go to update-profile.php, update-contact.php, update-password.php and
// delete-account.php in actions/. What they do is in here, and in account.php, as far as it is the
// same for an expert.
require_once __DIR__ . '/account.php';
require_once __DIR__ . '/messages.php';   // requestsWith(), itemInQuestion()
require_once __DIR__ . '/locations.php';

// What the page shows of an account, or null if it is gone. "photo" goes into an <img>.
function customerAccount(mysqli $conn, int $customerId): ?array
{
    $account = allRows($conn, 'SELECT full_name, email, phone, state, city, avatar, avatar_mime, UNIX_TIMESTAMP(created_at) AS joined_time
        FROM customers WHERE customer_id = ? AND deleted_at IS NULL', [$customerId])[0] ?? null;
    return $account ? $account + ['photo' => imageDataUri($account['avatar'], $account['avatar_mime'])] : null;
}

// ---------------------------------------------------------------------
// The details
// ---------------------------------------------------------------------
// What came with the form: [the words, what is wrong with each field]. The page has the same rules
// (assets/js/customer-details.js).
function sentDetails(): array
{
    $words = [];
    foreach (['fullName', 'phone', 'state', 'city'] as $field) {
        $words[$field] = sentText($field);
    }
    $number  = phoneNumber($words['phone']);
    $digits  = strlen(preg_replace('/\D/', '', $words['phone']));
    $isState = isset((STATES + FEDERAL_TERRITORIES)[$words['state']]);

    return [['phone' => (string) $number] + $words, array_filter([
        'fullName' => isFullName($words['fullName']) ? '' : INVALID_NAME_MESSAGE,
        'phone'    => match (true) {
            $number !== null => '',
            $digits === 0    => 'Please enter your phone number.',
            $digits < 9      => 'This number is too short.',
            default          => INVALID_PHONE_MESSAGE,
        },
        'state'    => $isState ? '' : 'Please select your state.',
        'city'     => isCityInState($words['city'], $words['state']) ? '' : 'Please select your city or area.',
    ])];
}

// All of it is saved, or nothing, and the earlier photo only goes together with that. An email that
// is sent along doesn't count: a new one has to be confirmed first (changeEmail in account.php).
function saveDetails(mysqli $conn, int $customerId): array
{
    [$words, $errors] = sentDetails();
    if ($errors) {
        throw new Refusal(reset($errors), 422, ['errors' => $errors]);
    }
    $photo     = sentPhoto('avatar');
    $isRemoved = !$photo && !empty($_POST['removePhoto']);

    $columns = ['full_name' => $words['fullName'], 'phone' => $words['phone'], 'state' => $words['state'], 'city' => $words['city']];
    if ($photo || $isRemoved) {
        [$columns['avatar'], $columns['avatar_mime']] = $photo ?? [null, null];
    }
    savingPhoto('avatar', $photo, fn() => runSql(
        $conn,
        'UPDATE customers SET ' . implode(' = ?, ', array_keys($columns)) . ' = ? WHERE customer_id = ? AND deleted_at IS NULL',
        [...array_values($columns), $customerId]
    ));

    // The header shows both on every page
    $_SESSION['full_name'] = $words['fullName'];
    if ($photo || $isRemoved) {
        $_SESSION['avatar'] = $photo ? imageDataUri(...$photo) : null;
    }
    return ['done' => 'Details saved', 'hasAvatar' => !empty($_SESSION['avatar'])];
}

// ---------------------------------------------------------------------
// Deleting the account
// ---------------------------------------------------------------------
// Why an account can't be deleted now, for the dialog that says so: its title and words, the repairs
// if there are several, and the way to them. Null if nothing is open. Nothing is ever cancelled here.
function openRepairs(mysqli $conn, int $customerId): ?array
{
    $open = requestsWith($conn, "rq.customer_id = ? AND COALESCE(rq.status, '') NOT IN ('Completed', 'Cancelled')", [$customerId]);
    if (!$open) {
        return null;
    }
    if (count($open) > 1) {
        usort($open, fn(array $one, array $other): int => $other['request_id'] <=> $one['request_id']);
        $numbers = [2 => 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine'];
        return [
            'title' => ($numbers[count($open)] ?? count($open)) . ' repairs are open',
            'text'  => 'Finish or cancel them first.',
            'list'  => array_map(fn(array $one): array => [itemName($one), $one['expert_name'], REQUEST_STATES[$one['state']]['name']], $open),
            'see'   => ['words' => 'See my requests', 'href' => 'pages/my-requests.php'],
        ];
    }

    [$one]  = $open;
    $expert = $one['expert_name'];
    [$item, $isMany] = itemInQuestion(itemName($one));
    return [
        'title' => 'One repair is open',
        'text'  => match ($one['state']) {
            'awaiting' => "You’ve asked $expert about your $item. Cancel that request first.",
            'quoted'   => "$expert has sent a quote for your $item. Cancel that request first.",
            'accepted' => "$expert has accepted your $item. Finish or cancel that repair first.",
            'progress' => "$expert is repairing your $item. Finish that repair first.",
            'ready'    => "$expert has finished your $item. Collect " . ($isMany ? 'them' : 'it') . ' first.',
        },
        'list'  => [],
        'see'   => ['words' => 'See my repair', 'href' => "pages/my-requests.php?request={$one['request_id']}#request-{$one['request_id']}"],
    ];
}

// The account goes, and with it the photo, the saved experts and services, and the conversations with
// experts who never got a request. What an expert has of a repair keeps its place: the request, its
// quotes, photos and review, and the conversations with that customer. For them the row stays, but
// empty: without a name, contact details or photo, and with a password that nobody knows. Without any
// request nothing stays.
function deleteCustomer(mysqli $conn, int $customerId): array
{
    withPassword($conn, 'customer', $customerId, 'deletePassword', 'That isn’t your password.');

    $files = inTransaction($conn, function () use ($conn, $customerId): array {
        // A new request waits for this row (saveRequest in requests.php), so nothing can come in
        // between the last look at what is open and the end
        $email = allRows($conn, 'SELECT email FROM customers WHERE customer_id = ? AND deleted_at IS NULL FOR UPDATE', [$customerId])[0]['email']
            ?? throw new Refusal('Please log in first.', 401);
        if ($open = openRepairs($conn, $customerId)) {
            throw new Refusal("{$open['title']}. {$open['text']}", 409, ['blocked' => $open]);
        }

        $isOver = 'c.customer_id = ? AND NOT EXISTS (SELECT 1 FROM repair_requests rq INNER JOIN services s ON s.service_id = rq.service_id
            WHERE s.expert_id = c.expert_id AND rq.customer_id = c.customer_id)';
        $files  = array_column(allRows($conn, "SELECT m.attachment_path AS path, 'chat/chat_[0-9]+' AS owner
            FROM messages m INNER JOIN conversations c ON c.conversation_id = m.conversation_id
            WHERE m.attachment_path IS NOT NULL AND $isOver", [$customerId]), 'owner', 'path');

        runSql($conn, "DELETE c FROM conversations c WHERE $isOver", [$customerId]);
        runSql($conn, 'DELETE FROM favorites WHERE customer_id = ?', [$customerId]);
        runSql($conn, 'DELETE FROM expert_favorites WHERE customer_id = ?', [$customerId]);
        revokeAccess($conn, 'customer', $customerId, $email);

        if (!allRows($conn, 'SELECT request_id FROM repair_requests WHERE customer_id = ? LIMIT 1', [$customerId])) {
            runSql($conn, 'DELETE FROM customers WHERE customer_id = ?', [$customerId]);
            return $files;
        }
        runSql($conn, "UPDATE customers SET full_name = ?, email = ?, password = ?, phone = '', state = '', city = '',
                avatar = NULL, avatar_mime = NULL, deleted_at = CURRENT_TIMESTAMP
            WHERE customer_id = ?", [FORMER_CUSTOMER, "deleted-customer-$customerId", lostPassword(), $customerId]);
        return $files;
    });
    return leaveMendly($conn, $files);
}
