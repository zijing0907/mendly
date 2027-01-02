<?php
// Sends a file that can't be opened directly, for api/chat-file.php and api/photo.php. Who may have
// it is up to them, and so is $cache: whether the browser may keep it. A video is asked for in
// parts ("bytes=0-1023"): Safari doesn't play it any other way.
function sendFile(string $file, string $type, string $cache): never
{
    $size  = (int) filesize($file);
    $first = 0;
    $last  = $size - 1;
    header("Content-Type: $type");
    header('Content-Disposition: inline');
    header("Cache-Control: $cache");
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
    exit;
}
