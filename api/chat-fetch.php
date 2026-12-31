<?php
require_once __DIR__ . '/../includes/helpers.php';    // starts the session, answerJson()
require_once __DIR__ . '/../includes/messages.php';   // what the pages show of conversations
/** @var mysqli $conn */

// What there is to read in Messages, for a customer or an expert. It never changes anything:
// what somebody has seen is up to api/chat-read.php. A conversation is asked for by its
// number, or by the request or service it is about: conversation=7, request=5 or service=2.
//
//   ?action=list            their conversations. With search=... and tab=unread
//   ?action=messages        what a conversation is about, and its last messages. With
//                           before=120 the older ones
//   ?action=poll            what is new since the last time. A page asks every few seconds:
//                           after=131 is the last message it has. "about" and "list" are the
//                           stamps it got with what it shows, and only what has changed since
//                           comes again
//   ?action=unread          how many conversations have something new
answerJson(function () use ($conn): array {
    [$role, $userId] = chatUser();
    session_write_close();   // it only reads, so other questions of this visitor don't wait

    $action = $_GET['action'] ?? 'list';
    $text   = fn(string $name): string => is_string($_GET[$name] ?? null) ? trimmed(mb_scrub($_GET[$name])) : '';
    $list   = function () use ($conn, $role, $userId, $text): array {
        $rows = conversationList($conn, $role, $userId, mb_substr($text('search'), 0, 100), $text('tab') === 'unread', $text('open'));
        return ['rows' => $rows, 'stamp' => stampOf($rows)];
    };
    $unread = fn(): int => unreadConversations($conn, $role, $userId);

    if ($action === 'unread') {
        return ['unread' => $unread()];
    }
    if ($action === 'list') {
        return ['list' => $list(), 'unread' => $unread()];
    }
    if ($action !== 'messages' && $action !== 'poll') {
        throw new Refusal('Unknown action', 400);
    }

    $answer = [];
    if (isset($_GET['conversation']) || isset($_GET['request']) || isset($_GET['service'])) {
        $conversation = askedConversation($conn, $role, $userId, $_GET);
        $number       = $conversation['conversation_id'];
        $about        = aboutConversation($conn, $role, $conversation);
        $firstName    = $about['person']['first'];
        if ($action === 'messages' && isset($_GET['before'])) {
            return conversationMessages($conn, $number, $role, $firstName, before: (int) $_GET['before']);
        }

        $answer = $action === 'messages'
            ? conversationMessages($conn, $number, $role, $firstName)
            : conversationMessages($conn, $number, $role, $firstName, after: (int) ($_GET['after'] ?? 0));
        $answer['read'] = lastRead($conn, $number, $role);
        if ($text('about') !== stampOf($about)) {
            $answer += ['about' => $about, 'stamp' => stampOf($about)];
        }
    } elseif ($action === 'messages') {
        throw new Refusal('Which conversation?', 400);
    }

    if ($action === 'poll') {
        $answer['unread'] = $unread();
        if (isset($_GET['list']) && ($new = $list())['stamp'] !== $text('list')) {
            $answer['list'] = $new;
        }
    }
    return $answer;
});
