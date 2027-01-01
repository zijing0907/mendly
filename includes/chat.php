<?php
// Conversations and their messages, as the database keeps them. A conversation is about one
// thing: a repair request, or a service that a customer asks about. It starts with the first
// message, never before. What the pages show of it is in includes/messages.php.
require_once __DIR__ . '/db.php';

const MESSAGE_LENGTH = 2000;

// What can be sent with a message: the type of the file => how its name ends
const CHAT_FILES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
    'video/mp4'  => 'mp4',
];
const CHAT_FILE_MB = 15;

// ---------------------------------------------------------------------
// The conversation
// ---------------------------------------------------------------------
// Who is asking, for an endpoint that both customers and experts use: [role, number]
function chatUser(): array
{
    if (!in_array(currentRole(), ['customer', 'expert'], true)) {
        throw new Refusal('Please log in first.', 401);
    }
    return [currentRole(), (int) $_SESSION['user_id']];
}

// The conversation that somebody asks for, by its own number ("conversation") or by the
// "request" or "service" it is about. Then it may not have started yet, and its
// conversation_id is null. Only its two people get it. Everybody else hears the same as for
// one that doesn't exist, so the answer says nothing about who writes to whom.
//
// A customer can ask about any service that is offered, and go on in an enquiry when it no
// longer is. An expert only writes to customers who have sent something first.
function askedConversation(mysqli $conn, string $role, int $userId, array $asked): array
{
    $number = fn(string $name): int => is_scalar($asked[$name] ?? null) ? (int) $asked[$name] : 0;
    $rows   = [];
    if ($id = $number('conversation')) {
        $rows = allRows($conn, "SELECT conversation_id, customer_id, expert_id, service_id, request_id
            FROM conversations WHERE conversation_id = ? AND {$role}_id = ?", [$id, $userId]);
    } elseif ($id = $number('request')) {
        $rows = allRows($conn, 'SELECT c.conversation_id, rq.customer_id, s.expert_id, NULL AS service_id, rq.request_id
            FROM repair_requests rq
            INNER JOIN services s ON s.service_id = rq.service_id
            LEFT JOIN conversations c ON c.request_id = rq.request_id
            WHERE rq.request_id = ? AND ' . ($role === 'customer' ? 'rq.customer_id' : 's.expert_id') . ' = ?', [$id, $userId]);
    } elseif (($id = $number('service')) && $role === 'customer') {
        $rows = allRows($conn, "SELECT c.conversation_id, ? AS customer_id, s.expert_id, s.service_id, NULL AS request_id
            FROM services s
            INNER JOIN experts u ON u.expert_id = s.expert_id
            LEFT JOIN conversations c ON c.customer_id = ? AND c.expert_id = s.expert_id AND c.service_id = s.service_id
            WHERE s.service_id = ?
              AND (c.conversation_id IS NOT NULL OR s.status = 'active' AND u.approval_status = 'approved')", [$userId, $userId, $id]);
    }
    if (!$rows) {
        throw new Refusal('This conversation isn’t available.', 403);
    }
    return array_map(fn(mixed $id): ?int => $id === null ? null : (int) $id, $rows[0]);
}

// The conversation of a request that is known already, as startConversation() takes it
function aboutRequest(array $request): array
{
    return ['customer_id' => $request['customer_id'], 'expert_id' => $request['expert_id'], 'request_id' => $request['request_id']];
}

// Its number in the database. If it isn't there yet, this starts it: two first messages at the
// same moment start one conversation, not two.
function startConversation(mysqli $conn, array $conversation): int
{
    if (isset($conversation['conversation_id'])) {
        return $conversation['conversation_id'];
    }
    runSql($conn, 'INSERT INTO conversations (customer_id, expert_id, service_id, request_id) VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE conversation_id = LAST_INSERT_ID(conversation_id)', [
        $conversation['customer_id'], $conversation['expert_id'], $conversation['service_id'] ?? null, $conversation['request_id'] ?? null,
    ]);
    return (int) mysqli_insert_id($conn);
}

// ---------------------------------------------------------------------
// Messages
// ---------------------------------------------------------------------
// Saves a message, and puts its conversation at the top of the list. $message has the
// sender_type and sender_id, and a text, or the type of something that happened to a repair
// with the request_id, quotation_id or preference_id it is about. $file is a photo or video
// that belongs to it (see sentAttachment).
//
// Its send_key makes another try safe: the same key once more is the same message, after a
// second click or when the answer to the first try got lost. Returns [number, is it new?].
// This belongs into a transaction, with a file into savingFiles().
function saveMessage(mysqli $conn, int $conversationId, array $message, ?array $file = null, array &$paths = []): array
{
    // One message after the other. So their numbers come in the order in which they appear, and
    // somebody who asks for everything after number 7 doesn't miss one.
    allRows($conn, 'SELECT conversation_id FROM conversations WHERE conversation_id = ? FOR UPDATE', [$conversationId]);

    $text  = $message['text'] ?? '';
    $stmt  = runSql($conn, 'INSERT INTO messages (conversation_id, sender_type, sender_id, message_type, message_text,
            request_id, quotation_id, preference_id, send_key)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE message_id = LAST_INSERT_ID(message_id)', [
        $conversationId, $message['sender_type'], $message['sender_id'], $message['type'] ?? 'text', $text === '' ? null : $text,
        $message['request_id'] ?? null, $message['quotation_id'] ?? null, $message['preference_id'] ?? null, $message['send_key'] ?? null,
    ]);
    $isNew  = mysqli_stmt_affected_rows($stmt) === 1;
    $number = (int) mysqli_insert_id($conn);
    if ($isNew) {
        if ($file) {
            $path = $paths[] = keepFile("chat/chat_$conversationId", $file);
            runSql($conn, 'UPDATE messages SET attachment_path = ? WHERE message_id = ?', [$path, $number]);
        }
        runSql($conn, 'UPDATE conversations SET last_message_at = CURRENT_TIMESTAMP WHERE conversation_id = ?', [$conversationId]);
    }
    return [$number, $isNew];
}

// Something happened to a request: it goes into its conversation, in the name of the one who
// did it. $request has its request_id, customer_id and expert_id, and $about the quotation_id
// or preference_id it is about, or the "text" that goes with it. Its key is made of what
// happened, so nothing is there twice. The x keeps it apart from the keys that a browser
// makes up.
function saveEvent(mysqli $conn, array $request, string $type, string $sender, array $about = []): int
{
    $conversationId = startConversation($conn, aboutRequest($request));
    saveMessage($conn, $conversationId, $about + [
        'type'        => $type,
        'sender_type' => $sender,
        'sender_id'   => $request[$sender . '_id'],
        'request_id'  => $request['request_id'],
        'send_key'    => 'x' . substr(md5(serialize([$type, (int) $request['request_id'], array_map('strval', $about)])), 1),
    ]);
    return $conversationId;
}

// A key as the browser makes it up: 32 letters and digits. Null without one.
function sentKey(mixed $key): ?string
{
    return is_string($key) && preg_match('/^[0-9a-f]{32}$/D', $key) ? $key : null;
}

// Somebody has seen a conversation up to this message: what the other one wrote is read
function markRead(mysqli $conn, int $conversationId, string $role, int $lastSeen): void
{
    runSql($conn, 'UPDATE messages SET is_read = TRUE
        WHERE conversation_id = ? AND is_read = FALSE AND sender_type = ? AND message_id <= ?', [
        $conversationId, $role === 'customer' ? 'expert' : 'customer', $lastSeen,
    ]);
}

// How many conversations have something new for somebody. The navigation shows it on every page.
function unreadConversations(mysqli $conn, string $role, int $userId): int
{
    return (int) allRows($conn, "SELECT COUNT(DISTINCT m.conversation_id) AS number
        FROM conversations c
        INNER JOIN messages m ON m.conversation_id = c.conversation_id AND m.is_read = FALSE AND m.sender_type = ?
        WHERE c.{$role}_id = ?", [$role === 'customer' ? 'expert' : 'customer', $userId])[0]['number'];
}

// ---------------------------------------------------------------------
// Photos and videos
// ---------------------------------------------------------------------
// The file that came with a message: [where it is now, how its name will end], or null
// without one. Its type comes from the file itself, never from its name or from what the
// browser says about it, and an image has to be one that can be opened.
function sentAttachment(): ?array
{
    $file = $_FILES['attachment'] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $limit = uploadLimitMB(CHAT_FILE_MB);
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_OK && $file['size'] > $limit * 1024 * 1024) {
        throw new Refusal("That file is larger than $limit MB.", 422);
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new Refusal('That file didn’t arrive. Please try again.', 422);
    }

    $type = (string) mime_content_type($file['tmp_name']);
    if (!isset(CHAT_FILES[$type])) {
        throw new Refusal('Please choose a JPG, PNG, WebP or GIF photo, or an MP4 video.', 422);
    }
    if (str_starts_with($type, 'image/')) {
        $size = @getimagesize($file['tmp_name']);
        if (!$size || $size['mime'] !== $type) {
            throw new Refusal('That photo can’t be opened. Please choose another one.', 422);
        }
        // AI safety check (skipped if AI is off). Videos aren't checked: they're too large to
        // send inline on Gemini's free tier.
        require_once __DIR__ . '/ai.php';
        $rejection = photoRejectionReason($file['tmp_name']);
        if ($rejection !== null) {
            throw new Refusal($rejection, 422);
        }
    }
    return [$file['tmp_name'], CHAT_FILES[$type]];
}

// Puts a file into uploads/, with a name that nobody can guess. $name is how it begins
// ("chat/chat_7", "reviews/review_12"), and $file is [where it is now, how its name will end].
// Returns its path.
function keepFile(string $name, array $file): string
{
    $path   = "uploads/{$name}_" . bin2hex(random_bytes(8)) . '.' . $file[1];
    $target = dirname(__DIR__) . '/' . $path;
    if (!is_dir(dirname($target))) {
        @mkdir(dirname($target), 0755, true);
    }
    if (!copy($file[0], $target)) {
        @unlink($target);   // it can be half written
        throw new RuntimeException("can't save $path");
    }
    return $path;
}

// A transaction whose $work also puts files into uploads/ (keepFile). It gets a list for
// their paths: if nothing is saved in the end, the files go again.
function savingFiles(mysqli $conn, callable $work): mixed
{
    $paths  = [];
    $forget = function () use (&$paths): void {
        foreach ($paths as $path) {
            @unlink(dirname(__DIR__) . '/' . $path);
        }
        $paths = [];
    };
    try {
        return inTransaction($conn, function () use ($work, $forget, &$paths): mixed {
            $forget();   // those of a try that the database has stopped
            return $work($paths);
        });
    } catch (Throwable $problem) {
        $forget();
        throw $problem;
    }
}
