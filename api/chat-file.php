<?php
require_once __DIR__ . '/../includes/helpers.php';    // starts the session
require_once __DIR__ . '/../includes/messages.php';   // askedConversation(), CHAT_FILES
/** @var mysqli $conn */

// A photo or video from a conversation (?message=12), or the profile photo of the other person
// (?of=request&number=5). Only its two people get it. The files are in uploads/chat/, where
// nobody can open them directly (uploads/.htaccess).
function refuseFile(int $status): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit($status === 401 ? 'Please log in first.' : 'This file isn’t available.');
}

try {
    [$role, $userId] = chatUser();
    session_write_close();   // a video takes its time, and nothing else should wait for it

    if (isset($_GET['of'])) {
        $conversation = askedConversation($conn, $role, $userId, [(string) $_GET['of'] => $_GET['number'] ?? 0]);
        $other        = otherRole($role);
        $person       = allRows($conn, "SELECT avatar, avatar_mime FROM {$other}s WHERE {$other}_id = ?", [$conversation[$other . '_id']])[0];
        $type         = (string) $person['avatar_mime'];
        if (!$person['avatar'] || !isset(CHAT_FILES[$type]) || !str_starts_with($type, 'image/')) {
            refuseFile(404);
        }
        header("Content-Type: $type");
        header('Content-Length: ' . strlen($person['avatar']));
        header('Cache-Control: private, max-age=86400');
        exit($person['avatar']);
    }

    $path = allRows($conn, "SELECT m.attachment_path FROM messages m
        INNER JOIN conversations c ON c.conversation_id = m.conversation_id
        WHERE m.message_id = ? AND c.{$role}_id = ?", [(int) ($_GET['message'] ?? 0), $userId])[0]['attachment_path'] ?? '';
} catch (Refusal $refusal) {
    refuseFile($refusal->getCode() === 401 ? 401 : 404);
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    refuseFile(500);
}

$file = dirname(__DIR__) . '/' . $path;
$type = array_search(pathinfo($path, PATHINFO_EXTENSION), CHAT_FILES, true);
if ($type === false || !preg_match('~^uploads/chat/[\w-]+\.\w+$~D', $path) || !is_file($file)) {
    refuseFile(404);
}

// A message keeps its file for good, so the browser needs it only once. A video is asked for
// in parts ("bytes=0-1023"): Safari doesn't play it any other way.
$size  = (int) filesize($file);
$first = 0;
$last  = $size - 1;
header("Content-Type: $type");
header('Content-Disposition: inline');
header('Cache-Control: private, max-age=31536000, immutable');
header('Accept-Ranges: bytes');
if (preg_match('/^bytes=(\d*)-(\d*)$/D', $_SERVER['HTTP_RANGE'] ?? '', $part) && $part[1] . $part[2] !== '') {
    $first = $part[1] === '' ? max(0, $size - (int) $part[2]) : (int) $part[1];
    $last  = $part[1] === '' || $part[2] === '' ? $last : min($last, (int) $part[2]);
    if ($first > $last) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes $first-$last/$size");
}
header('Content-Length: ' . ($last - $first + 1));
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
    exit;
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
$stream = fopen($file, 'rb');
fseek($stream, $first);
for ($left = $last - $first + 1; $left > 0 && !connection_aborted(); $left -= strlen($chunk)) {
    $chunk = (string) fread($stream, min($left, 262144));
    if ($chunk === '') {
        break;
    }
    echo $chunk;
    flush();
}
