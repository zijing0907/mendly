<?php
require_once __DIR__ . '/../includes/helpers.php';    // starts the session, answerJson()
require_once __DIR__ . '/../includes/messages.php';   // markRead(), askedConversation()
/** @var mysqli $conn */

// Somebody has seen a conversation: everything up to the message "up_to" is read. The page
// says so itself, when the conversation is open and its last messages are in view. The
// answer is how many conversations still have something new.
answerJson(function () use ($conn): array {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        throw new Refusal('This only takes forms.', 405);
    }
    [$role, $userId] = chatUser();
    session_write_close();
    $conversation = askedConversation($conn, $role, $userId, $_POST);
    if ($conversation['conversation_id'] !== null) {
        markRead($conn, $conversation['conversation_id'], $role, (int) ($_POST['up_to'] ?? 0));
    }
    return ['unread' => unreadConversations($conn, $role, $userId)];
});
