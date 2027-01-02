<?php
// Reviews: what a customer says about a finished repair. Every rating on the site is worked
// out from them each time, so a new, changed or deleted review counts everywhere at once.
//
// A request has one review at most. Only its customer writes it, changes it and deletes it
// (api/submit-review.php and api/delete-review.php), and only its expert replies to it
// (api/reply-review.php and api/delete-reply.php). An admin can hide it from everybody else
// (includes/moderation.php).
require_once __DIR__ . '/lifecycle.php';   // lockRequest(), saveEvent(), the photos of a request
require_once __DIR__ . '/uploads.php';     // deleteUploads()
require_once __DIR__ . '/photos.php';      // which photos an admin has hidden, and where the others are

// The number of stars, in a word
const RATING_WORDS = [1 => 'Poor', 'Fair', 'Average', 'Good', 'Excellent'];

// What can be picked out besides the words. Earlier reviews can have others.
const REVIEW_TAGS = ['Craftsmanship', 'Communication', 'Value'];

const REVIEW_LENGTH      = 2000;
const MAX_REVIEW_PHOTOS  = 3;
const REVIEW_PHOTO_MB    = 15;
const REVIEW_PHOTO_TYPES = ['jpg' => 'JPG', 'png' => 'PNG'];
const REPLY_LENGTH       = 1000;

// Reviews "r", each with its request, its service, and the two it is between
const REVIEWS_FROM = 'FROM reviews r
    INNER JOIN repair_requests rq ON rq.request_id = r.request_id
    INNER JOIN services s ON s.service_id = rq.service_id
    INNER JOIN customers cu ON cu.customer_id = rq.customer_id
    INNER JOIN experts u ON u.expert_id = s.expert_id';

// Those that everybody may see and that count in a rating. A hidden one is still its
// customer's, so My requests has it.
const PUBLIC_REVIEWS = 'r.hidden_at IS NULL';

// A step "m" of an admin (review_moderation) that still counts, and the same if it was about the
// whole review: hiding it, or showing it again
const IS_STANDING     = "m.action <> 'undone' AND NOT EXISTS (SELECT 1 FROM review_moderation u WHERE u.undoes = m.action_id)";
const ON_WHOLE_REVIEW = "m.action IN ('hidden', 'restored') AND " . IS_STANDING;

// ---------------------------------------------------------------------
// Reading
// ---------------------------------------------------------------------
// The reviews that $where finds, the latest first. Each has the numbers and names of its
// customer, expert and service, what the item was called, the times it was written and
// changed, whether an admin has hidden it, and
//   tags     what was picked out: ["Craftsmanship", ...]
//   media    its own photos, and videos from before: [["id", "file", "video"], ...]
//   before   the photo of the request that the customer agreed to show with them, or null.
//            Each "file" is an address (includes/photos.php).
//   stamp    a print of all this. A page sends it back, so an older one can't undo a change.
//   hidden   the addresses of those that an admin has hidden. Only its customer and admins may
//            see them, so for everybody else there is withoutHidden().
//   reply    what the expert answered, with a print of its own: ["text", "time", "edited",
//            "stamp"], or null
function reviewsWith(mysqli $conn, string $where, array $values): array
{
    // The photo of the request has to be one of that request (BEFORE_PHOTO)
    $reviews = allRows($conn, "SELECT r.review_id, r.request_id, r.rating, r.comment, r.hidden_at IS NOT NULL AS is_hidden,
            UNIX_TIMESTAMP(r.review_date) AS reviewed_time, UNIX_TIMESTAMP(r.updated_at) AS edited_time,
            cu.customer_id, cu.full_name AS customer_name, u.expert_id, u.full_name AS expert_name, s.service_id, s.title,
            COALESCE(NULLIF(TRIM(rq.item_name), ''), s.title) AS item,
            r.before_photo, " . BEFORE_PHOTO . " AS before_name,
            a.reply_text, UNIX_TIMESTAMP(a.created_at) AS reply_time, a.updated_at IS NOT NULL AS reply_edited
        " . REVIEWS_FROM . "
        LEFT JOIN review_replies a ON a.review_id = r.review_id
        WHERE $where ORDER BY r.review_date DESC, r.review_id DESC", $values);

    $tags = $media = [];
    foreach ($reviews ? allRows($conn, 'SELECT t.review_id, t.tag_name ' . REVIEWS_FROM . "
        INNER JOIN review_tags t ON t.review_id = r.review_id WHERE $where ORDER BY t.review_tag_id", $values) : [] as $tag) {
        $tags[$tag['review_id']][] = $tag['tag_name'];
    }
    foreach ($reviews ? allRows($conn, 'SELECT m.review_id, m.media_id, m.media_path, m.media_type ' . REVIEWS_FROM . "
        INNER JOIN review_media m ON m.review_id = r.review_id WHERE $where ORDER BY m.display_order, m.media_id", $values) : [] as $one) {
        if (isReviewFile($one['media_path'])) {
            $media[$one['review_id']][] = ['id' => (int) $one['media_id'], 'file' => photoAddress("review-{$one['media_id']}"), 'video' => $one['media_type'] === 'video'];
        }
    }
    $hidden = [];
    foreach ($reviews ? allRows($conn, 'SELECT r.review_id, h.photo ' . REVIEWS_FROM . "
        INNER JOIN hidden_photos h ON h.request_id = r.request_id WHERE $where", $values) : [] as $one) {
        $hidden[$one['review_id']][] = photoAddress($one['photo']);
    }

    return array_map(function (array $row) use ($tags, $media, $hidden): array {
        $own    = $media[$row['review_id']] ?? [];
        $review = [
            'rating'  => (int) $row['rating'],
            'comment' => trimmed(str_replace("\r\n", "\n", (string) $row['comment'])),
            'tags'    => array_values(array_unique($tags[$row['review_id']] ?? [])),
            'media'   => $own,
            'before'  => $own && $row['before_name'] !== null && isReviewFile($row['before_photo']) ? photoAddress($row['before_name']) : null,
        ];
        unset($row['before_photo'], $row['before_name']);   // no page needs to know where a file is
        return $review + $row + [
            'hidden' => array_values(array_intersect([$review['before'], ...array_column($own, 'file')], $hidden[$row['review_id']] ?? [])),
            'stamp' => md5((string) json_encode($review, JSON_INVALID_UTF8_SUBSTITUTE)),
            'reply' => $row['reply_text'] === null ? null
                : ['text' => $row['reply_text'], 'time' => (int) $row['reply_time'], 'edited' => (bool) $row['reply_edited'], 'stamp' => md5($row['reply_text'])],
        ];
    }, $reviews);
}

// A review as everybody sees it: without the photos that an admin has hidden
function withoutHidden(array $review): array
{
    $isShown = fn(?string $file): bool => !in_array($file, $review['hidden'], true);
    return array_merge($review, [
        'media'  => array_values(array_filter($review['media'], fn(array $one): bool => $isShown($one['file']))),
        'before' => $isShown($review['before']) ? $review['before'] : null,
        'hidden' => [],
    ]);
}

function reviewOf(mysqli $conn, int $requestId): ?array
{
    return reviewsWith($conn, 'r.request_id = ?', [$requestId])[0] ?? null;
}

// The request that a review belongs to, 0 if there is none. This is for before a transaction: the
// first look inside one decides how new everything is that comes after it, so that has to be the
// one that waits for the lock.
function requestOfReview(mysqli $conn, int $reviewId): int
{
    return allRows($conn, 'SELECT request_id FROM reviews WHERE review_id = ?', [$reviewId])[0]['request_id'] ?? 0;
}

// What everybody sees of a customer is "Emily T." for Emily Tan. Names like Nurul Aisyah binti
// Rahman have a word in between that is no name: Nurul Aisyah R.
function publicName(string $name): string
{
    $given = givenName($name);
    $words = preg_split('/\s+/u', trim($name));
    return $name !== FORMER_CUSTOMER && count($words) > 1 && preg_match('/\p{L}/u', end($words), $letter) ? $given . ' ' . mb_strtoupper($letter[0]) . '.' : $given;
}

// The same without the last letter: "Hui Min" for Hui Min Chong
function givenName(string $name): string
{
    if ($name === FORMER_CUSTOMER) {
        return $name;
    }
    $words = preg_split('/\s+/u', trim($name));
    if (count($words) > 1) {
        array_pop($words);
    }
    while (count($words) > 1 && preg_match('#^(bin|binti|bte?\.?|b\.|a/[lp]|[sd]/o|anak)$#iu', end($words))) {
        array_pop($words);
    }
    return implode(' ', array_slice($words, 0, 2));
}

// How many reviews there are, their average, and how many of them have 5, 4, 3, 2 and 1 stars
function ratingSummary(array $reviews): array
{
    $ratings = array_column($reviews, 'rating');
    return [
        'count'   => count($ratings),
        'average' => $ratings ? array_sum($ratings) / count($ratings) : null,
        'stars'   => array_replace(array_fill_keys(range(5, 1), 0), array_count_values($ratings)),
    ];
}

// ---------------------------------------------------------------------
// What was sent
// ---------------------------------------------------------------------
// The form as it was sent. "keep" are the numbers of the photos that stay, when a review is
// changed, and "before" is the photo of the request that may be shown, if the customer agreed.
function sentReview(): array
{
    $list = fn(string $field): array => array_values(array_unique(array_filter((array) ($_POST[$field] ?? []), 'is_string')));
    return [
        'rating'  => (int) filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]),
        'comment' => sentText('comment'),
        'tags'    => $list('tags'),
        'keep'    => array_map('intval', $list('keep')),
        'before'  => sentText('before'),
    ];
}

// What is wrong with it: field => message. The page says the same (assets/js/review-dialogs.js).
// $old is the review that it changes. One from before there was a limit can stay as long as it is.
function reviewMistakes(array $sent, ?array $old): array
{
    $most = max(REVIEW_LENGTH, mb_strlen($old['comment'] ?? ''));
    return array_filter([
        'rating'  => $sent['rating'] === 0 ? 'Choose a rating' : null,
        'comment' => match (true) {
            $sent['comment'] === ''             => 'Write a short review',
            mb_strlen($sent['comment']) > $most => 'Please use up to ' . number_format($most) . ' characters.',
            default                             => null,
        },
    ]);
}

// ---------------------------------------------------------------------
// Saving and deleting
// ---------------------------------------------------------------------
// The request that a review is about: finished, and one of this customer. In a transaction it
// stays locked until the end, so two clicks or two windows can't both write to it.
function requestToReview(mysqli $conn, int $customerId, int $requestId): array
{
    $request = lockRequest($conn, $requestId, 'customer', $customerId);
    if ($request['status'] !== 'Completed') {
        throw new Refusal('You can review this repair once it’s completed.', 409);
    }
    return $request;
}

// The customer's own photos of a request: address => path. One of them can be the "Before" of a
// review.
function photosOfRequest(mysqli $conn, int $requestId): array
{
    $files = allRows($conn, 'SELECT image_id, image_path FROM request_images WHERE request_id = ? ORDER BY display_order, image_id', [$requestId]);
    $older = allRows($conn, 'SELECT reference_image FROM repair_requests WHERE request_id = ?', [$requestId])[0]['reference_image'] ?? null;
    return customerPhotos($requestId, array_column($files, 'image_path', 'image_id'), $older);
}

// The files of the photos and videos of a review: media_id => path
function filesOfReview(mysqli $conn, int $reviewId): array
{
    return array_column(allRows($conn, 'SELECT media_id, media_path FROM review_media WHERE review_id = ? ORDER BY display_order, media_id', [$reviewId]), 'media_path', 'media_id');
}

// Is all of this there already? Then it has arrived before, and only the answer got lost.
// $photos are the new ones, with the print of each as its key, and $files those of the review.
function isSavedReview(array $review, array $files, array $sent, array $photos): bool
{
    $kept  = array_filter($review['media'], fn(array $one): bool => in_array($one['id'], $sent['keep'], true));
    $added = array_diff_key($review['media'], $kept);
    sort($review['tags']);
    sort($sent['tags']);
    return $review['rating'] === $sent['rating']
        && $review['comment'] === $sent['comment']
        && $review['tags'] === $sent['tags']
        && (string) $review['before'] === $sent['before']
        && count($kept) === count($sent['keep'])
        && array_map(fn(array $one): string => photoPrint($files[$one['id']]), array_values($added)) === array_keys($photos);
}

// Saves the review of a request, or changes the one it has. $basedOn is the stamp of the one
// that the page knows, '' for none. $sent comes from sentReview(), without mistakes, and the
// new $photos from sentPhotos(). Returns the number of the review.
function saveReview(mysqli $conn, int $customerId, int $requestId, string $basedOn, array $sent, array $photos): int
{
    // Without a photo of the repair there is nothing to put a "Before" next to
    if (!$photos && !$sent['keep']) {
        $sent['before'] = '';
    }

    $unused   = [];
    $reviewId = savingFiles($conn, function (array &$paths) use ($conn, $customerId, $requestId, $basedOn, $sent, $photos, &$unused): int {
        $unused  = [];
        $request = requestToReview($conn, $customerId, $requestId);
        $old     = reviewOf($conn, $requestId);
        $files   = $old ? filesOfReview($conn, $old['review_id']) : [];
        if ($old && isSavedReview($old, $files, $sent, $photos)) {
            return $old['review_id'];
        }
        if (($old['stamp'] ?? '') !== $basedOn) {
            throw new Refusal(match (true) {
                $old === null    => 'This review has been deleted in the meantime. Submit it again to post it.',
                $basedOn === ''  => 'You’ve already reviewed this repair. Save your changes to replace that review.',
                default          => 'This review was changed in the meantime. Save again to replace it with this version.',
            }, 409);
        }

        // Its photos: those that stay, then the new ones
        $had  = $old['media'] ?? [];
        $gone = array_filter($had, fn(array $one): bool => !in_array($one['id'], $sent['keep'], true));
        if (count($had) - count($gone) + count($photos) > MAX_REVIEW_PHOTOS) {
            $problem = 'You can add up to ' . MAX_REVIEW_PHOTOS . ' photos.';
            throw new Refusal($problem, 422, ['errors' => ['media' => $problem]]);
        }
        $before = $sent['before'] === '' ? null : photosOfRequest($conn, $requestId)[$sent['before']] ?? null;
        if ($before === null && $sent['before'] !== '') {
            throw new Refusal('Please choose one of the photos of this request.', 422);
        }
        if (array_diff($sent['tags'], REVIEW_TAGS, $old['tags'] ?? [])) {
            throw new Refusal('Please choose from the tags on this page.', 422);
        }

        $values = [$sent['rating'], $sent['comment'], $before];
        if ($old) {
            $reviewId = $old['review_id'];
            runSql($conn, 'UPDATE reviews SET rating = ?, comment = ?, before_photo = ?, updated_at = CURRENT_TIMESTAMP WHERE review_id = ?', [...$values, $reviewId]);
            runSql($conn, 'DELETE FROM review_tags WHERE review_id = ?', [$reviewId]);
            foreach ($gone as $one) {
                runSql($conn, 'DELETE FROM review_media WHERE media_id = ?', [$one['id']]);
                $unused[$files[$one['id']]] = "reviews/review_$reviewId";
            }
        } else {
            // If an admin has hidden the one before it, this one waits for an admin too. So
            // nobody gets around that by deleting a review and writing it again.
            $last = allRows($conn, 'SELECT m.action FROM review_moderation m WHERE m.request_id = ? AND ' . ON_WHOLE_REVIEW . ' ORDER BY m.action_id DESC LIMIT 1', [$requestId])[0]['action'] ?? '';
            runSql($conn, 'INSERT INTO reviews (request_id, rating, comment, before_photo, hidden_at)
                VALUES (?, ?, ?, ?, ' . ($last === 'hidden' ? 'CURRENT_TIMESTAMP' : 'NULL') . ')', [$requestId, ...$values]);
            $reviewId = (int) mysqli_insert_id($conn);
            saveEvent($conn, $request, 'reviewed', 'customer');
        }

        foreach ($sent['tags'] as $tag) {
            runSql($conn, 'INSERT INTO review_tags (review_id, tag_name) VALUES (?, ?)', [$reviewId, $tag]);
        }
        $last = (int) allRows($conn, 'SELECT MAX(display_order) AS last FROM review_media WHERE review_id = ?', [$reviewId])[0]['last'];
        foreach ($photos as $print => $photo) {
            $path = $paths[] = keepFile("reviews/review_$reviewId", $photo);
            runSql($conn, "INSERT INTO review_media (review_id, media_path, media_type, display_order) VALUES (?, ?, 'image', ?)", [$reviewId, $path, ++$last]);
            keepHidden($conn, $requestId, 'review-' . mysqli_insert_id($conn), $print);
        }
        return $reviewId;
    });
    deleteUploads($conn, $unused);
    return $reviewId;
}

// Deletes a review with its tags, photos and reply, and the messages that told of them. The
// photos of the request stay. Another review can be written then.
function deleteReview(mysqli $conn, int $customerId, int $requestId, int $reviewId): void
{
    $files = inTransaction($conn, function () use ($conn, $customerId, $requestId, $reviewId): array {
        requestToReview($conn, $customerId, $requestId);
        $files = allRows($conn, 'SELECT m.media_path FROM review_media m INNER JOIN reviews r ON r.review_id = m.review_id
            WHERE r.review_id = ? AND r.request_id = ?', [$reviewId, $requestId]);
        $stmt  = runSql($conn, 'DELETE FROM reviews WHERE review_id = ? AND request_id = ?', [$reviewId, $requestId]);
        if (mysqli_stmt_affected_rows($stmt) === 1) {
            forgetEvents($conn, $requestId, ['reviewed', 'replied']);
        }
        return array_column($files, 'media_path');
    });
    deleteUploads($conn, array_fill_keys($files, "reviews/review_$reviewId"));
}

// Takes what told of something that is gone out of the conversation about a request
function forgetEvents(mysqli $conn, int $requestId, array $types): void
{
    runSql($conn, 'DELETE FROM messages WHERE request_id = ? AND message_type IN (' . marksFor($types) . ')', [$requestId, ...$types]);
    runSql($conn, 'UPDATE conversations c
        SET c.last_message_at = COALESCE((SELECT MAX(m.sent_at) FROM messages m WHERE m.conversation_id = c.conversation_id), c.last_message_at)
        WHERE c.request_id = ?', [$requestId]);
}

// ---------------------------------------------------------------------
// The reply
// ---------------------------------------------------------------------
// What is wrong with a reply, or null. The page says the same (assets/js/my-reviews.js).
function replyMistake(string $text): ?string
{
    return match (true) {
        $text === ''                     => 'Write a reply',
        mb_strlen($text) > REPLY_LENGTH  => 'Please use up to ' . number_format(REPLY_LENGTH) . ' characters.',
        default                          => null,
    };
}

// The expert of a repair replies to its review, or changes that reply. $basedOn is the stamp of
// the reply that the page knows, '' for none, so an older page can't write over a newer one by
// accident. The customer hears of it once, in the conversation about the repair.
function saveReply(mysqli $conn, int $expertId, int $reviewId, string $text, string $basedOn): void
{
    $requestId = requestOfReview($conn, $reviewId);
    inTransaction($conn, function () use ($conn, $expertId, $requestId, $reviewId, $text, $basedOn): void {
        // As it is once nobody else can change it any more
        $request = $requestId ? lockRequest($conn, $requestId, 'expert', $expertId) : null;
        $review  = allRows($conn, 'SELECT r.hidden_at, a.reply_text FROM reviews r
            LEFT JOIN review_replies a ON a.review_id = r.review_id WHERE r.review_id = ?', [$reviewId])[0] ?? null;
        if (!$review || $review['hidden_at'] !== null) {
            throw new Refusal('This review isn’t there any more, so it can’t have a reply.', 409);
        }

        if ($review['reply_text'] === null) {
            runSql($conn, 'INSERT INTO review_replies (review_id, expert_id, reply_text) VALUES (?, ?, ?)', [$reviewId, $expertId, $text]);
            saveEvent($conn, $request, 'replied', 'expert');
        } elseif ($review['reply_text'] !== $text) {   // the same sent twice is one reply
            $stamp = md5($review['reply_text']);
            if ($stamp !== $basedOn) {
                throw new Refusal($basedOn === '' ? 'You’ve already replied to this review. Try again to replace that reply.'
                    : 'Your reply was changed in the meantime. Try again to replace it with this one.', 409, ['stamp' => $stamp]);
            }
            runSql($conn, 'UPDATE review_replies SET reply_text = ?, updated_at = CURRENT_TIMESTAMP WHERE review_id = ?', [$text, $reviewId]);
        }
    });
}

// The expert takes their reply back, and what told the customer of it goes too. The review
// stays, and there can be another reply. One that is gone already is fine.
function deleteReply(mysqli $conn, int $expertId, int $reviewId): void
{
    inTransaction($conn, function () use ($conn, $expertId, $reviewId): void {
        $requestId = allRows($conn, 'SELECT request_id FROM reviews WHERE review_id = ?', [$reviewId])[0]['request_id'] ?? 0;
        lockRequest($conn, $requestId, 'expert', $expertId);
        $stmt = runSql($conn, 'DELETE FROM review_replies WHERE review_id = ?', [$reviewId]);
        if (mysqli_stmt_affected_rows($stmt) === 1) {
            forgetEvents($conn, $requestId, ['replied']);
        }
    });
}
