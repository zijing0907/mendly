<?php
// Repair requests: what their form offers and how one is saved (pages/submit-request.php),
// and what the customer and the expert see of it (pages/my-requests.php and
// pages/my-requests-expert.php).
require_once __DIR__ . '/search.php';   // fittingPhoto()
require_once __DIR__ . '/chat.php';     // a request starts its conversation
require_once __DIR__ . '/photos.php';   // where its photos are

// What fits into the fields of the form (and into the database)
const REQUEST_LENGTHS    = ['item_name' => 150, 'brand' => 100, 'repair_description' => 1000];
const MAX_REQUEST_PHOTOS = 5;

// The ways to hand the item over: what is in the database => its name, its icon, and the
// last line of "What happens next?". That line only says what is still to be arranged,
// because the expert hasn't agreed to anything yet.
const HANDOVER_METHODS = [
    'chat'     => ['Arrange in chat', 'message', 'You arrange the handover with %s.'],
    'drop_off' => ['Drop off', 'package', 'You arrange the drop-off with %s.'],
    'courier'  => ['Courier', 'truck', 'You arrange the courier with %s.'],
];

// ---------------------------------------------------------------------
// The item
// ---------------------------------------------------------------------
// What people bring, one of each. Names of two words come before their last word alone.
const ITEMS = [
    'baju kurung', 'baju melayu', 'sofa cover', 'cushion cover', 'teddy bear', 'soft toy',
    'album', 'backpack', 'bag', 'bedsheet', 'belt', 'blanket', 'blazer', 'blouse', 'boot', 'book', 'briefcase',
    'carpet', 'certificate', 'cheongsam', 'coat', 'curtain', 'cushion', 'diary', 'doll', 'dress', 'gown', 'handbag',
    'jacket', 'jean', 'kebaya', 'lehenga', 'loafer', 'painting', 'pant', 'photo', 'photograph', 'pillow', 'plushie',
    'poster', 'purse', 'quilt', 'rug', 'samfu', 'sandal', 'saree', 'shirt', 'shoe', 'skirt', 'slipper', 'sneaker',
    'sofa', 'suit', 'suitcase', 'sweater', 'tablecloth', 'trouser', 'uniform', 'wallet',
];

// Nobody has only one of these repaired
const PAIRS = ['boot', 'jean', 'loafer', 'pant', 'sandal', 'shoe', 'slipper', 'sneaker', 'trouser'];

// Words in front of an item that belong to its name. "Luxury" or "vintage" is how the
// expert describes their work, and may not be true of the customer's item.
const KINDS = ['bridal', 'canvas', 'denim', 'evening', 'leather', 'linen', 'school', 'silk', 'suede', 'wedding', 'wool'];

// What a service is most likely about, to start with in the form: "Wedding Dress
// Alteration" is about a wedding dress. If its title names several items ("Curtain &
// Cushion Repair") or none, the customer has to say it.
function itemFromTitle(string $title): string
{
    $pattern = '/\b((?:(?:' . implode('|', KINDS) . ') )*)(' . implode('|', ITEMS) . ')(?:e?s)?\b/i';
    preg_match_all($pattern, $title, $found);

    $items = array_unique(array_map('strtolower', $found[2]));
    if (count($items) !== 1) {
        return '';
    }
    return ucfirst(strtolower($found[1][0]) . $items[0] . (in_array($items[0], PAIRS, true) ? 's' : ''));
}

// Examples for the empty fields, by category_id: an item, a brand, and what is wrong
const REQUEST_EXAMPLES = [
    1 => ['Linen trousers', 'Uniqlo', 'They are about 3 cm too long, and the zip sticks.'],
    2 => ['Baju kurung', 'Jakel', 'The lining is torn at the left sleeve, and a few beads are missing.'],
    3 => ['Curtain', 'IKEA', 'The hem has come undone, and there is a small tear near the top.'],
    4 => ['Teddy bear', 'Steiff', 'One arm is loose, and the left eye is missing.'],
    5 => ['Hardcover novel', 'Penguin Books', 'The spine is cracked, and about ten pages are loose.'],
    6 => ['Family photo', 'Kodak', 'There is a crease across the middle, and one corner is torn.'],
    7 => ['Handbag', 'Coach', 'The strap has come off on one side, and the corners are scuffed.'],
    8 => ['Leather boots', 'Clarks', 'The soles are worn through, and the left heel is loose.'],
];
const WEDDING_EXAMPLE = ['Wedding dress', 'Pronovias', 'The hem is about 5 cm too long. I’d also like the waist taken in slightly.'];

function requestExamples(int $categoryId, string $title): array
{
    return isAboutWedding($categoryId, $title) ? WEDDING_EXAMPLE : REQUEST_EXAMPLES[$categoryId] ?? REQUEST_EXAMPLES[1];
}

// What customers often want to know before they send a request, by category_id. The chat of a
// service offers them as a start, and nobody has to send them as they are.
const COMMON_QUESTIONS = [
    1 => ['Can you fix a broken zip?', 'Can you take in the waist?'],
    2 => ['Can you repair loose embroidery?', 'Can you replace a torn lining?'],
    3 => ['Can you mend a small tear?', 'Can you collect bulky items?'],
    4 => ['Can you replace a missing eye?', 'Can you restitch a loose arm?'],
    5 => ['Can you fix a cracked spine?', 'Can you reattach loose pages?'],
    6 => ['Can you flatten a deep crease?', 'Can you repair a torn corner?'],
    7 => ['Can you reattach a broken strap?', 'Can you restore scuffed leather?'],
    8 => ['Can you replace worn soles?', 'Can you fix a loose heel?'],
];
const WEDDING_QUESTIONS = ['Can you shorten a lace hem?', 'When can I come for a fitting?'];

function commonQuestions(int $categoryId, string $title): array
{
    return isAboutWedding($categoryId, $title) ? WEDDING_QUESTIONS : COMMON_QUESTIONS[$categoryId] ?? COMMON_QUESTIONS[1];
}

function isAboutWedding(int $categoryId, string $title): bool
{
    return $categoryId === 1 && preg_match('/\b(wedding|bridal)\b/i', $title) === 1;
}

// ---------------------------------------------------------------------
// What was sent
// ---------------------------------------------------------------------
// The fields of the form as they were sent, without space around the words. Whatever isn't
// there is empty; without a choice, the handover is arranged in the chat.
function sentRequest(): array
{
    return [
        'item_name'          => sentText('item_name'),
        'brand'              => sentText('brand'),
        'repair_description' => sentText('repair_description'),
        'preferred_date'     => sentText('preferred_date'),
        'handover_method'    => sentText('handover_method') ?: 'chat',
    ];
}

// What is wrong with them: field => message. The page says the same about the two fields
// that are needed (assets/js/submit-request.js).
function requestMistakes(array $values): array
{
    $mistakes = [];
    foreach (REQUEST_LENGTHS as $field => $length) {
        if (mb_strlen($values[$field]) > $length) {
            $mistakes[$field] = 'Please use up to ' . number_format($length) . ' characters.';
        }
    }
    if ($values['item_name'] === '') {
        $mistakes['item_name'] = 'Please name the item.';
    }
    if ($values['repair_description'] === '') {
        $mistakes['repair_description'] = 'Please describe what needs fixing.';
    }
    if ($values['preferred_date'] !== '' && !isComingDate($values['preferred_date'])) {
        $mistakes['preferred_date'] = 'Please choose today or a later date.';
    }
    if (!isset(HANDOVER_METHODS[$values['handover_method']])) {
        $mistakes['handover_method'] = 'Please choose one of these.';
    }
    return $mistakes;
}

// ---------------------------------------------------------------------
// Dates
// ---------------------------------------------------------------------
// Mendly is in Malaysia, wherever its server and its visitors are
function malaysianTime(string $when = 'now'): DateTimeImmutable
{
    return (new DateTimeImmutable($when, new DateTimeZone('Asia/Kuala_Lumpur')))->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));
}

// Is "2027-02-20" a day in the calendar, and not in the past? Such dates can be compared
// like words.
function isComingDate(string $date): bool
{
    return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $date, $part) === 1
        && checkdate((int) $part[2], (int) $part[3], (int) $part[1])
        && $date >= malaysianTime()->format('Y-m-d');
}

// "2027-02-20" as people write it: 20 February 2027
function dateInWords(string $date): string
{
    return malaysianTime($date)->format('j F Y');
}

// The day that something happened, short: 27 Dec 2026. It takes a UNIX time (UNIX_TIMESTAMP
// in the query), because the database may keep another time than PHP.
function shortDay(int $time): string
{
    return malaysianTime("@$time")->format('j M Y');
}

// "20 Jan", or "20 Jan 2028" in another year
function dayInShort(DateTimeImmutable $day): string
{
    return $day->format($day->format('Y') === malaysianTime()->format('Y') ? 'j M' : 'j M Y');
}

// ---------------------------------------------------------------------
// Photos
// ---------------------------------------------------------------------
// The picture of a service: its first photo, or that of its category if there is none or
// if the file is gone
function servicePhoto(?string $photo, ?string $categoryPhoto, string $title): string
{
    foreach ([$photo, $categoryPhoto] as $file) {
        $file = (string) fittingPhoto($file, $title);
        if ($file !== '' && is_file(__DIR__ . '/../' . $file)) {
            return $file;
        }
    }
    return 'assets/images/logo.png';
}

// The customer's own photos of a request, as far as they are still there: the address of each
// (includes/photos.php) => its file. $files came with it (image_id => path in request_images).
// $older is the one of an earlier request (reference_image): that may also lead to a photo of
// the service, which isn't the customer's, or to a file that is no photo.
function customerPhotos(int $requestId, array $files, ?string $older): array
{
    $photos = [];
    foreach ($files as $imageId => $file) {
        $photos[photoAddress("request-$imageId")] = $file;
    }
    $root = __DIR__ . '/../';
    if ($older !== null && preg_match('~^uploads/(?!services/)[^?#%\\\\]+$~D', $older) && !str_contains($older, '..')
        && is_file($root . $older) && safeImageExtension($root . $older) !== null) {
        $photos[photoAddress("older-$requestId")] = $older;
    }
    return array_filter(array_unique($photos), fn(string $file): bool => is_file($root . $file));
}

// The project has pictures of a few things that people bring: words in the name of an item =>
// what shows it. A picture that isn't there (yet) is left out.
const ITEM_PICTURES = [
    'teddy'          => 'assets/images/home/plushies-dolls.webp',
    'porcelain doll' => 'assets/images/items/porcelain-doll.webp',
    'flap bag'       => 'assets/images/home/bags-leather.webp',
    'tote bag'       => 'assets/images/items/tote-bag.webp',
];

// The picture of a request: the customer's own first photo, or else that of the service. If
// this one belongs to the project, a picture of the item itself takes its place; a photo that
// an expert has uploaded always stays. $request has its item_name, and the title,
// service_photo and category_photo of the service.
function itemPhoto(?string $ownPhoto, array $request): string
{
    $photo = $ownPhoto ?? servicePhoto($request['service_photo'], $request['category_photo'], $request['title']);
    if ($ownPhoto === null && str_starts_with($photo, 'assets/')) {
        foreach (ITEM_PICTURES as $words => $better) {
            if (stripos((string) $request['item_name'], $words) !== false && is_file(__DIR__ . '/../' . $better)) {
                return $better;
            }
        }
    }
    return $photo;
}

// The types that a photo can have: how its name ends => what people call it
const PHOTO_TYPES = ['jpg' => 'JPG', 'png' => 'PNG', 'webp' => 'WebP'];

// The photos that came with the form, checked, in the customer's order: a print of what is
// in the file => [temporary file, extension]. The same photo twice counts once. The type
// comes from the file itself, never from its name: keeping that would let somebody upload
// "photo.php" and run it. $problem says what is wrong with one of them. Without anything
// else it is about a request; a review has another $field, fewer photos and fewer $types.
function sentPhotos(int $maxMegabytes, ?string &$problem, string $field = 'reference_images', int $most = MAX_REQUEST_PHOTOS, array $types = PHOTO_TYPES): array
{
    $files  = $_FILES[$field] ?? null;
    $photos = [];
    foreach (is_array($files['name'] ?? null) ? $files['name'] : [] as $i => $name) {
        ['error' => [$i => $error], 'size' => [$i => $size], 'tmp_name' => [$i => $file]] = $files;
        if ($error === UPLOAD_ERR_NO_FILE || !is_string($name)) {
            continue;
        }

        $name      = mb_strimwidth(mb_scrub($name), 0, 40, '…');
        $extension = $error === UPLOAD_ERR_OK ? safeImageExtension($file) : null;
        $problem   = match (true) {
            $error === UPLOAD_ERR_INI_SIZE || $size > $maxMegabytes * 1024 * 1024 => "$name is larger than $maxMegabytes MB.",
            $error !== UPLOAD_ERR_OK => "$name couldn’t be uploaded. Please try again.",
            !isset($types[(string) $extension]) => "$name isn’t a " . preg_replace('/, (\w+)$/', ' or $1', implode(', ', $types)) . ' photo.',
            default                  => null,
        };
        if ($problem !== null) {
            return [];
        }
        $photos[hash_file('sha256', $file)] ??= [$file, $extension];
    }
    if (count($photos) > $most) {
        $problem = "You can add up to $most photos.";
        return [];
    }
    return $photos;
}

// ---------------------------------------------------------------------
// Saving
// ---------------------------------------------------------------------
// Why nobody can request this service right now, in words, or '' if they can. $service has its
// status, and the full_name, approval_status and accepting_requests of its expert.
function whyNoRequest(?array $service): string
{
    return match (true) {
        !$service || $service['status'] !== 'active' || $service['approval_status'] !== 'approved'
            => 'This service isn’t available any more.',
        !$service['accepting_requests']
            => firstName($service['full_name']) . ' isn’t taking new requests right now.',
        default => '',
    };
}

// The request together with its photos, and the conversation that starts with it, or nothing
// at all. $values are the fields of the form, $photos come from sentPhotos(). Returns its
// number, or null if it couldn't be saved. A Refusal says that the service can't be requested
// any more.
function saveRequest(mysqli $conn, int $customerId, int $expertId, int $serviceId, array $values, array $photos): ?int
{
    $root   = dirname(__DIR__) . '/';
    $paths  = [];
    $forget = function () use (&$paths, $root): void {
        foreach ($paths as $path) {
            @unlink($root . $path);
        }
        $paths = [];
    };
    if ($photos && !is_dir($root . 'uploads/request-images')) {
        mkdir($root . 'uploads/request-images', 0755, true);
    }
    $values = array_map(fn(string $value): ?string => $value === '' ? null : $value, $values);

    try {
        return inTransaction($conn, function () use ($conn, $customerId, $expertId, $serviceId, $values, $photos, $root, $forget, &$paths): int {
            $forget();   // the photos of a try that the database has stopped

            // The customer can have deleted the account in another tab, and can't until this is saved
            if (!allRows($conn, 'SELECT 1 FROM customers WHERE customer_id = ? AND deleted_at IS NULL LOCK IN SHARE MODE', [$customerId])) {
                throw new Refusal('Please log in first.', 401);
            }
            // The same goes for an expert who has stopped since the form was opened
            $why = whyNoRequest(allRows($conn, 'SELECT s.status, u.full_name, u.approval_status, u.accepting_requests
                FROM services s INNER JOIN experts u ON u.expert_id = s.expert_id
                WHERE s.service_id = ? AND s.expert_id = ? LOCK IN SHARE MODE', [$serviceId, $expertId])[0] ?? null);
            if ($why !== '') {
                throw new Refusal($why, 409);
            }

            runSql($conn, 'INSERT INTO repair_requests
                    (customer_id, service_id, item_name, brand, repair_description, preferred_date, handover_method)
                VALUES (?, ?, ?, ?, ?, ?, ?)', [
                $customerId, $serviceId, $values['item_name'], $values['brand'],
                $values['repair_description'], $values['preferred_date'], $values['handover_method'],
            ]);
            $requestId = (int) mysqli_insert_id($conn);

            foreach (array_values($photos) as $i => [$file, $extension]) {
                $path = $paths[] = "uploads/request-images/request_{$requestId}_" . bin2hex(random_bytes(8)) . ".$extension";
                if (!copy($file, $root . $path)) {
                    throw new RuntimeException("can't save $path");
                }
                runSql($conn, 'INSERT INTO request_images (request_id, image_path, display_order) VALUES (?, ?, ?)', [$requestId, $path, $i + 1]);
            }
            saveEvent($conn, ['request_id' => $requestId, 'customer_id' => $customerId, 'expert_id' => $expertId], 'request', 'customer');
            return $requestId;
        });
    } catch (Refusal $refusal) {
        throw $refusal;   // nothing is saved yet, also no photo
    } catch (RuntimeException $problem) {
        error_log('Mendly: ' . $problem->getMessage());
        $forget();
        return null;
    }
}
