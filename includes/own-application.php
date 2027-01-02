<?php
// The application of an expert: what has happened to it so far, and the details that an admin asks
// for. The expert sends them from pages/application.php. What admins do about applications is in
// applications.php.
//
// An application waits ("pending") until an admin decides about it, also while details are missing.
// So nobody else sees the expert meanwhile, and the place in the queue stays the same.
require_once __DIR__ . '/messages.php';   // malaysianTime(), sentPhotos(), keepFile()
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/ai.php';         // photoRejectionReason()

const DETAILS_LENGTH = 1000;   // of what an admin asks for, and of the answer
const DETAILS_PHOTOS = 5;
const DETAILS_MB     = 5;      // for one photo

// Everything that has happened, the first thing first, each with the numbers of its photos
function applicationSteps(mysqli $conn, int $expertId): array
{
    $photos = [];
    foreach (allRows($conn, 'SELECT p.photo_id, p.action_id FROM application_photos p
        INNER JOIN application_actions n ON n.action_id = p.action_id WHERE n.expert_id = ? ORDER BY p.photo_id', [$expertId]) as $photo) {
        $photos[$photo['action_id']][] = $photo['photo_id'];
    }
    return array_map(fn(array $step): array => $step + ['photos' => $photos[$step['action_id']] ?? []],
        allRows($conn, 'SELECT n.action_id, n.action, n.note, n.is_emailed, n.admin_id, a.username, UNIX_TIMESTAMP(n.created_at) AS time
            FROM application_actions n LEFT JOIN admins a ON a.admin_id = n.admin_id
            WHERE n.expert_id = ? ORDER BY n.action_id', [$expertId]));
}

// The last thing that an admin has asked for, or that the expert has answered, or null
function lastDetails(array $steps): ?array
{
    return array_values(array_filter(array_reverse($steps), fn(array $step): bool => in_array($step['action'], ['asked', 'answered'], true)))[0] ?? null;
}

// What an admin waits for, or null if nothing is open
function openRequest(array $steps): ?array
{
    $last = lastDetails($steps);
    return $last && $last['action'] === 'asked' ? $last : null;
}

// The photos that came with the form, checked
function sentDetailPhotos(): array
{
    $photos = sentPhotos(uploadLimitMB(DETAILS_MB), $problem, 'photos', DETAILS_PHOTOS);
    foreach ($photos as [$file]) {
        $problem ??= photoRejectionReason($file);
    }
    if ($problem !== null) {
        throw new Refusal($problem, 422, ['errors' => ['photos' => $problem]]);
    }
    return $photos;
}

// Saves what the expert answers to a request, all of it or nothing. The application is ready for a
// decision then, which still is up to an admin.
function sendDetails(mysqli $conn, int $expertId, int $requestId, string $text, array $photos): void
{
    $mistake = match (true) {
        $text === '' && !$photos           => 'Write an answer, or add a photo.',
        mb_strlen($text) > DETAILS_LENGTH  => 'Use ' . number_format(DETAILS_LENGTH) . ' characters at most.',
        default                            => '',
    };
    if ($mistake !== '') {
        throw new Refusal($mistake, 422, ['errors' => ['answer' => $mistake]]);
    }

    savingFiles($conn, function (array &$paths) use ($conn, $expertId, $requestId, $text, $photos): void {
        // An admin who decides at the same moment waits for this row, or this waits for them
        $status  = allRows($conn, 'SELECT approval_status FROM experts WHERE expert_id = ? FOR UPDATE', [$expertId])[0]['approval_status'] ?? '';
        $steps   = applicationSteps($conn, $expertId);
        $request = openRequest($steps);
        if ($status !== 'pending' || ($request['action_id'] ?? 0) !== $requestId) {
            // The answer to the first try can get lost. What it saved is there, and the second changes nothing.
            $last  = lastDetails($steps);
            $asked = array_search($requestId, array_column($steps, 'action_id'), true);
            if ($asked !== false && ($steps[$asked + 1] ?? null) === $last && ($last['note'] ?? '') === $text && count($last['photos']) === count($photos)) {
                return;
            }
            throw new Refusal(match ($status) {
                'pending' => $request ? 'We’ve asked for something else in the meantime. Please look at it first.' : 'We have your details already.',
                default   => 'Your application has been decided in the meantime.',
            }, 409, ['isLate' => true]);
        }

        runSql($conn, "INSERT INTO application_actions (expert_id, action, status_before, note) VALUES (?, 'answered', 'pending', ?)", [$expertId, $text]);
        $answer = (int) mysqli_insert_id($conn);
        foreach ($photos as $photo) {
            $path = $paths[] = keepFile("applications/expert_$expertId", $photo);
            runSql($conn, 'INSERT INTO application_photos (action_id, image_path) VALUES (?, ?)', [$answer, $path]);
        }
    });
}
