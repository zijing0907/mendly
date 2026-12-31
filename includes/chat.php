<?php
// The chat of a customer and an expert. They have one conversation, however many repairs
// they have together, and a message can say which of these it is about (request_id).
require_once __DIR__ . '/db.php';

// Their conversation. The first message starts it.
function conversationOf(mysqli $conn, int $customerId, int $expertId): int
{
    runSql($conn, 'INSERT INTO conversations (customer_id, expert_id) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE conversation_id = LAST_INSERT_ID(conversation_id)', [$customerId, $expertId]);
    return (int) mysqli_insert_id($conn);
}

// Saves a message, and puts its conversation at the top of the list. $message has the
// sender_type and sender_id, a text or an attachment, and the request_id if it is about one.
// Its send_key is made up by the browser: the same key once more is the same message, after
// a second click or when the answer to the first try got lost. Returns [number, is it new?].
function saveMessage(mysqli $conn, int $conversationId, array $message): array
{
    $stmt = runSql($conn, 'INSERT INTO messages
            (conversation_id, sender_type, sender_id, message_text, attachment_path, request_id, send_key)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE message_id = LAST_INSERT_ID(message_id)', [
        $conversationId, $message['sender_type'], $message['sender_id'], $message['text'] ?? null,
        $message['attachment'] ?? null, $message['request_id'] ?? null, $message['send_key'] ?? null,
    ]);
    $number = (int) mysqli_insert_id($conn);
    $isNew  = mysqli_stmt_affected_rows($stmt) === 1;
    if ($isNew) {
        runSql($conn, 'UPDATE conversations SET last_message_at = CURRENT_TIMESTAMP WHERE conversation_id = ?', [$conversationId]);
    }
    return [$number, $isNew];
}

// What Mendly writes into the chat when something happens to a request, in the name of the
// one who did it. $request has its request_id, customer_id and expert_id.
function sendAutoMessage(mysqli $conn, array $request, string $text, string $senderType = 'expert'): int
{
    $conversationId = conversationOf($conn, (int) $request['customer_id'], (int) $request['expert_id']);
    saveMessage($conn, $conversationId, [
        'sender_type' => $senderType,
        'sender_id'   => $request[$senderType . '_id'],
        'text'        => $text,
        'request_id'  => $request['request_id'],
    ]);
    return $conversationId;
}

// A key as the browser makes it up: 32 letters and digits. Null without one.
function sentKey(mixed $key): ?string
{
    return is_string($key) && preg_match('/^[0-9a-f]{32}$/D', $key) ? $key : null;
}

// Is this repair one of the two?
function isTheirRequest(mysqli $conn, int $requestId, int $customerId, int $expertId): bool
{
    return (bool) allRows($conn, 'SELECT 1 FROM repair_requests rq
        INNER JOIN services s ON s.service_id = rq.service_id
        WHERE rq.request_id = ? AND rq.customer_id = ? AND s.expert_id = ?', [$requestId, $customerId, $expertId]);
}
