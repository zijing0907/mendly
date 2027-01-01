<?php
// The services of an expert, from their own side: for My services (pages/my-services.php) and for
// the form that adds or changes one (pages/add-service.php). Requests, quotes and reviews keep
// what was agreed, so nothing here touches them.
require_once __DIR__ . '/messages.php';   // requests, prices in words, and how files are kept
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/ai.php';

const SERVICE_PHOTOS  = 6;
const SERVICE_MB      = 5;   // for one photo
const SERVICE_LENGTHS = ['title' => 150, 'description' => 2000];

// How long a repair can take. A service from before this list keeps its own words.
const SERVICE_TIMES = ['1 day', '1–2 days', '2–3 days', '3–5 days', '5–7 days', '1–2 weeks', '2–3 weeks', '3–4 weeks', '1–2 months'];

// ---------------------------------------------------------------------
// What is there
// ---------------------------------------------------------------------
// All of them, the newest first. A hidden one keeps its place. Each has the "photo" and the
// "terms" that customers see, and how many requests it has: those that are "open" right now, and
// "all" that there ever were.
function myServices(mysqli $conn, int $expertId): array
{
    $services = allRows($conn, "SELECT s.service_id, s.title, s.starting_price, s.estimated_duration, s.status = 'inactive' AS is_hidden,
            c.category_name, c.image_path AS category_photo,
            (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order, image_id LIMIT 1) AS photo,
            (SELECT COUNT(*) FROM repair_requests WHERE service_id = s.service_id) AS all_requests,
            (SELECT COUNT(*) FROM repair_requests WHERE service_id = s.service_id
                AND COALESCE(status, '') NOT IN ('Completed', 'Cancelled')) AS open_requests
        FROM services s INNER JOIN categories c ON c.category_id = s.category_id
        WHERE s.expert_id = ? ORDER BY s.created_at DESC, s.service_id DESC", [$expertId]);
    return array_map(fn(array $service): array => [
        ...$service,
        'photo' => servicePhoto($service['photo'], $service['category_photo'], $service['title']),
        'terms' => serviceTerms((float) $service['starting_price'], (string) $service['estimated_duration']),
    ], $services);
}

// "From RM 120, 5–7 days"
function serviceTerms(float $price, string $duration): string
{
    return implode(', ', array_filter([$price > 0 ? 'From ' . ringgit($price) : 'Price on request', durationText($duration)]));
}

// One of this expert's own services. In a transaction nobody else changes it until the end, and
// a request that is being saved for it right now comes first.
function ownService(mysqli $conn, int $expertId, int $serviceId, bool $isToChange = false): array
{
    return allRows($conn, 'SELECT service_id, category_id, title, description, starting_price, estimated_duration, status
        FROM services WHERE service_id = ? AND expert_id = ?' . ($isToChange ? ' FOR UPDATE' : ''), [$serviceId, $expertId])[0]
        ?? throw new Refusal('This service isn’t there any more.', 404);
}

// Its photos in the expert's order, the cover first: number => file
function photosOf(mysqli $conn, int $serviceId): array
{
    return array_column(allRows($conn, 'SELECT image_id, image_path FROM service_images WHERE service_id = ?
        ORDER BY display_order, image_id', [$serviceId]), 'image_path', 'image_id');
}

// ---------------------------------------------------------------------
// Hiding and deleting
// ---------------------------------------------------------------------
// Customers don't find a hidden service, and can't request it (whyNoRequest() in requests.php).
// The requests it has carry on.
function setHidden(mysqli $conn, int $expertId, int $serviceId, bool $isHidden): void
{
    ownService($conn, $expertId, $serviceId);
    runSql($conn, 'UPDATE services SET status = ? WHERE service_id = ?', [$isHidden ? 'inactive' : 'active', $serviceId]);
}

// Gone for good, with its photos. But not once it has had a request: the customer and the expert
// need it for their history. Nobody can send one in the same moment (see ownService).
function deleteService(mysqli $conn, int $expertId, int $serviceId): void
{
    $files = inTransaction($conn, function () use ($conn, $expertId, $serviceId): array {
        ownService($conn, $expertId, $serviceId, true);
        if (allRows($conn, 'SELECT 1 FROM repair_requests WHERE service_id = ? LIMIT 1', [$serviceId])) {
            throw new Refusal('This service has had a request, so it can’t be deleted. You can hide it instead.', 409);
        }
        $files = serviceUploads($conn, $expertId, $serviceId);
        runSql($conn, 'DELETE FROM services WHERE service_id = ?', [$serviceId]);   // its photos and hearts go along
        return $files;
    });
    deleteUploads($conn, $files);
}

// ---------------------------------------------------------------------
// Photos that wait for their service
// ---------------------------------------------------------------------
// A photo is uploaded as soon as somebody chooses it, and waits as a draft until the form is
// saved: uploads/services/draft_2_0123456789abcdef.jpg is one of expert 2. The end of its name
// stays the same (service_7_0123456789abcdef.jpg), so nothing is there twice when the same form
// comes again.
const DRAFT_PHOTO = '/^draft_(\d+)_([0-9a-f]{16}\.(?:jpg|png|webp))$/D';
const DRAFTS_KEPT = 30;   // of one expert

// The photos that came with a form, looked at and kept. Returns their names.
function keepDrafts(int $expertId, string $field, int $most): array
{
    $photos = sentPhotos(uploadLimitMB(SERVICE_MB), $problem, $field, $most);
    foreach ($photos as [$file]) {
        $problem ??= photoRejectionReason($file);
    }
    if ($problem !== null) {
        throw new Refusal($problem, 422, ['errors' => ['photos' => $problem]]);
    }
    clearDrafts($expertId);
    return array_map(fn(array $file): string => basename(keepFile("services/draft_$expertId", $file)), array_values($photos));
}

// Most drafts go when their form is saved. The others go a day later, and nobody has more than a few.
function clearDrafts(int $expertId): void
{
    $files = fn(string $whose): array => glob(dirname(__DIR__) . "/uploads/services/draft_$whose*") ?: [];
    $own   = $files("{$expertId}_");
    usort($own, fn(string $a, string $b): int => (int) @filemtime($b) <=> (int) @filemtime($a));
    $old   = array_filter($files(''), fn(string $file): bool => @filemtime($file) < time() - 86400);
    foreach ([...$old, ...array_slice($own, DRAFTS_KEPT)] as $file) {
        @unlink($file);
    }
}

// ---------------------------------------------------------------------
// Adding and changing
// ---------------------------------------------------------------------
// What the form says, ready to be saved, and what is wrong with it (field => message). The page
// has the same rules (assets/js/add-service.js). $now is the service as it is, if there is one.
function sentService(mysqli $conn, ?array $now): array
{
    $typed = sentText('startingPrice');
    $sen   = amountInSen($typed);
    $words = [
        'title'              => trimmed(preg_replace('/\s+/u', ' ', sentText('title'))),
        'category_id'        => (int) sentText('categoryId'),
        'description'        => sentText('description'),
        'starting_price'     => $sen === null ? $typed : senInRinggit($sen),
        'estimated_duration' => durationText(sentText('estimatedDuration')),
    ];
    $times   = [...SERVICE_TIMES, durationText($now['estimated_duration'] ?? '')];
    $tooLong = fn(string $field): string => mb_strlen($words[$field]) > SERVICE_LENGTHS[$field]
        ? 'Use up to ' . number_format(SERVICE_LENGTHS[$field]) . ' characters.' : '';
    return [$words, array_filter([
        'title'             => preg_match('/\p{L}/u', $words['title']) ? $tooLong('title') : 'Add a name, like Jeans hemming.',
        'categoryId'        => allRows($conn, 'SELECT 1 FROM categories WHERE category_id = ?', [$words['category_id']]) ? '' : 'Choose a category.',
        'description'       => $words['description'] !== '' ? $tooLong('description') : 'Say what’s included.',
        'startingPrice'     => match (true) {
            $typed === ''         => 'Add a price.',
            $sen === null         => 'Use numbers, like 25 or 25.50.',
            $sen === 0            => 'Use more than RM 0.',
            $sen > QUOTATION_SEN  => 'Use up to ' . plainRinggit(QUOTATION_SEN / 100) . '.',
            default               => '',
        },
        'estimatedDuration' => $words['estimated_duration'] !== '' && in_array($words['estimated_duration'], $times, true) ? '' : 'Choose a time.',
    ])];
}

// Saves the form, all of it or nothing, and returns the number of the service (0 for a new one).
// $photos are the photos in the expert's order, the cover first: numbers of those that are saved
// already, and names of drafts. $known are the saved ones that the form came with. Only what was
// taken out of them goes, never a photo from another tab. Whether customers see the service, and
// what was agreed in a quote, stays as it is.
function saveService(mysqli $conn, int $expertId, int $serviceId, array $words, array $photos, array $known): int
{
    $gone   = [];
    $folder = dirname(__DIR__) . '/uploads/services/';
    $number = savingFiles($conn, function (array &$paths) use ($conn, $expertId, $serviceId, $words, $photos, $known, $folder, &$gone): int {
        if ($serviceId) {
            $now = ownService($conn, $expertId, $serviceId, true);
            runSql($conn, 'UPDATE services SET title = ?, category_id = ?, description = ?, starting_price = ?, estimated_duration = ? WHERE service_id = ?',
                [...array_values($words), $serviceId]);
            // A photo whose words were only the name of the service gets the new one
            runSql($conn, 'UPDATE service_images SET caption = NULL WHERE service_id = ? AND caption = ?', [$serviceId, $now['title']]);
        } else {
            runSql($conn, 'INSERT INTO services (title, category_id, description, starting_price, estimated_duration, expert_id) VALUES (?, ?, ?, ?, ?, ?)',
                [...array_values($words), $expertId]);
            $serviceId = (int) mysqli_insert_id($conn);
        }

        $saved = photosOf($conn, $serviceId);
        $isOld = !$saved && isset($now);   // an older service can be without any photo
        $order = [];
        foreach ($photos as $photo) {
            if (preg_match(DRAFT_PHOTO, $photo, $part) && (int) $part[1] === $expertId) {
                $path   = "uploads/services/service_{$serviceId}_$part[2]";
                $number = array_search($path, $saved, true);   // from a try whose answer got lost
                if ($number === false) {
                    $paths[] = $path;
                    if (!@copy($folder . $photo, $folder . basename($path))) {
                        $problem = 'One of your photos isn’t there any more. Please add it again.';
                        throw new Refusal($problem, 422, ['errors' => ['photos' => $problem], 'gone' => $photo]);
                    }
                    runSql($conn, 'INSERT INTO service_images (service_id, image_path) VALUES (?, ?)', [$serviceId, $path]);
                    $number = mysqli_insert_id($conn);
                    $saved[$number] = $path;
                }
                $order[] = (int) $number;
            } elseif (isset($saved[$photo])) {
                $order[] = (int) $photo;
            }
        }
        $order = array_values(array_unique($order));
        $gone  = array_diff_key(array_intersect_key($saved, array_flip($known)), array_flip($order));
        $order = [...$order, ...array_diff(array_keys($saved), $order, array_keys($gone))];

        $problem = match (true) {
            count($order) > SERVICE_PHOTOS => 'A service can have up to ' . SERVICE_PHOTOS . ' photos.',
            !$order && !$isOld             => 'Add at least one photo.',
            default                        => '',
        };
        if ($problem !== '') {
            throw new Refusal($problem, 422, ['errors' => ['photos' => $problem]]);
        }
        foreach ($order as $place => $number) {
            runSql($conn, 'UPDATE service_images SET display_order = ? WHERE image_id = ?', [$place + 1, $number]);
        }
        if ($gone) {
            runSql($conn, 'DELETE FROM service_images WHERE image_id IN (' . marksFor($gone) . ')', array_keys($gone));
        }
        return $serviceId;
    });

    // Now that it is saved, the files that nobody needs can go
    deleteUploads($conn, array_fill_keys($gone, "services/service_$number"));
    foreach ($photos as $photo) {
        if (preg_match(DRAFT_PHOTO, $photo, $part) && (int) $part[1] === $expertId) {
            @unlink($folder . $photo);
        }
    }
    return $number;
}
