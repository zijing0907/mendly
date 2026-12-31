<?php
require_once __DIR__ . '/../includes/helpers.php';    // starts the session, answerJson()
require_once __DIR__ . '/../includes/messages.php';   // writeMessage()
/** @var mysqli $conn */

// Sends a text, as JSON: {"request": 5, "text": "...", "send_key": "..."}. The conversation is
// asked for as in api/chat-fetch.php, and starts with its first message. "send_key" makes
// another try safe: a message with the same key is only saved once.
// A photo or video, with or without words, goes to api/chat-upload.php.
answerJson(function () use ($conn): array {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        throw new Refusal('This only takes messages.', 405);
    }
    [$role, $userId] = chatUser();
    $input = json_decode((string) file_get_contents('php://input'), true);
    $input = is_array($input) ? $input : [];
    $text  = is_string($input['text'] ?? null) ? trimmed(str_replace("\r\n", "\n", mb_scrub($input['text']))) : '';

    $conversation = askedConversation($conn, $role, $userId, $input);
    return writeMessage($conn, $conversation, $role, $text, sentKey($input['send_key'] ?? null));
});
