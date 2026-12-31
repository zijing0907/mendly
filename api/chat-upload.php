<?php
require_once __DIR__ . '/../includes/helpers.php';    // starts the session, answerJson()
require_once __DIR__ . '/../includes/messages.php';   // writeMessage(), sentAttachment()
/** @var mysqli $conn */

// Sends a photo or video, and what somebody writes about it, as one message. It is a form
// with the fields "attachment", "text" (may be empty) and "send_key", and the conversation as
// in api/chat-fetch.php. Which files are taken is in includes/chat.php.
answerJson(function () use ($conn): array {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        throw new Refusal('This only takes messages.', 405);
    }
    [$role, $userId] = chatUser();
    $conversation = askedConversation($conn, $role, $userId, $_POST);
    return writeMessage($conn, $conversation, $role, sentText('text'), sentKey($_POST['send_key'] ?? null), sentAttachment(...));
});
