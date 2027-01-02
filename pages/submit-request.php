<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), redirect()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/ai.php';               // photoRejectionReason()
require_once __DIR__ . '/../includes/requests.php';         // what the form offers, checking and saving it
require_once __DIR__ . '/../includes/expert-profile.php';   // the other services of the expert
/** @var mysqli $conn */
$currentPage = 'services';

// from=expert: somebody comes from the profile of the expert, and the way back leads there
$serviceId    = is_numeric($_GET['service'] ?? null) ? (int) $_GET['service'] : 0;
$isFromExpert = ($_GET['from'] ?? '') === 'expert';

// Only customers can send a request. Visitors log in first and come back here, experts go
// to the service (they can't hire other experts).
if (!isset($_SESSION['user_id'])) {
    redirect("pages/login.php?service=$serviceId&then=" . ($isFromExpert ? 'book' : 'request'));
}
if (currentRole() !== 'customer') {
    redirect("pages/service-details.php?id=$serviceId");
}
$customerId = (int) $_SESSION['user_id'];

$service = searchRows($conn, "SELECT s.expert_id, s.category_id, s.title, s.starting_price, s.estimated_duration, s.status,
        u.full_name, u.city, u.state, u.verified, u.approval_status, u.accepting_requests, c.image_path AS category_photo,
        LENGTH(u.avatar) > 0 AND u.avatar_mime IN ('image/jpeg', 'image/png', 'image/webp') AS has_portrait,
        (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order, image_id LIMIT 1) AS photo "
    . BROWSE_FROM . "
    WHERE s.service_id = ? AND u.approval_status = 'approved'", [$serviceId])[0] ?? null;

if (!$service) {
    redirect('pages/browse-services.php');
}

// Nobody can request it right now. The profile of the expert has a notice if they take no
// requests at all, and otherwise shows the services that are left. Whoever has the form open
// already hears it when they send it.
$why = whyNoRequest($service);
if ($why !== '' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($service['accepting_requests']) {
        $_SESSION['profile_notice'] = $why;
    }
    redirect(profileUrl((int) $service['expert_id']));
}

$name      = $service['full_name'];
$firstName = strtok($name, ' ') ?: $name;
$maxMB     = uploadLimitMB(5);

// What is in the form at the start, and what is wrong with it: field => message.
// "form" is for everything that isn't about one field.
$errors = [];
$values = [
    'item_name'          => itemFromTitle($service['title']),
    'brand'              => '',
    'repair_description' => '',
    'preferred_date'     => '',
    'handover_method'    => 'chat',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $values = sentRequest();
    $errors = requestMistakes($values);
    $photos = sentPhotos($maxMB, $problem);
    if ($problem !== null) {
        $errors['reference_images'] = $problem;
    }

    // The same words and photos once more are the same request, until the expert answers it:
    // a second click, a reload, or another try after the connection broke
    $print     = hash('sha256', serialize([$customerId, $serviceId, $values, array_keys($photos)]));
    $requestId = $_SESSION['sent_requests'][$print] ?? null;
    if ($requestId !== null && !searchRows($conn, "SELECT 1 FROM repair_requests WHERE request_id = ? AND status = 'Pending'", [$requestId])) {
        $requestId = null;
    }
    if ($why !== '' && $requestId === null) {
        $errors['form'] = $why;
    }

    if (!$errors && $requestId === null) {
        // AI safety check (no gore, violence or sexual content); skipped if AI is off
        foreach (array_values($photos) as $number => [$file]) {
            $rejection = photoRejectionReason($file);
            if ($rejection !== null) {
                $errors['reference_images'] = (count($photos) > 1 ? 'Photo ' . ($number + 1) . ': ' : '') . $rejection;
                break;
            }
        }
        if (!$errors) {
            try {
                $requestId = saveRequest($conn, $customerId, (int) $service['expert_id'], $serviceId, $values, $photos);
                if ($requestId === null) {
                    $errors['form'] = 'We couldn’t save your request. Please try again.';
                } else {
                    $_SESSION['sent_requests'][$print] = $requestId;
                }
            } catch (Refusal $refusal) {
                $errors['form'] = $refusal->getMessage();
            }
        }
    }

    $next = 'pages/my-requests.php';
    if (!$errors) {
        $_SESSION['request_sent'] = $requestId;   // it says so once
    }
    if (wantsJson()) {
        http_response_code($errors ? 422 : 200);
        header('Content-Type: application/json');
        echo json_encode($errors ? ['errors' => $errors] : ['next' => url($next)]);
        exit;
    }
    if (!$errors) {
        redirect($next);
    }

    // A browser can't put photos into the form again
    if ($photos) {
        $errors['reference_images'] ??= 'Please add your photos again.';
    }
}

[$item, $brand, $problemInWords] = requestExamples((int) $service['category_id'], $service['title']);
$place         = placeName($service);
$duration      = durationText($service['estimated_duration']);
$price         = $service['starting_price'] > 0 ? ringgit((float) $service['starting_price']) : null;
$photoOfExpert = $service['has_portrait'] ? "api/expert-photo.php?id={$service['expert_id']}&of=portrait" : null;
$address       = "pages/submit-request.php?service=$serviceId" . ($isFromExpert ? '&from=expert' : '');
[$backTo, $back] = $isFromExpert
    ? [profileUrl((int) $service['expert_id']), "Back to $firstName"]
    : ["pages/service-details.php?id=$serviceId", 'Back to service'];

// The services of the expert, if there is another one to choose instead
try {
    $services = servicesOf($conn, (int) $service['expert_id']);
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    $services = [];
}
$canChange = count($services) > 1;

// The line under a field: empty, or what is wrong with it (assets/js/forms.js marks the field)
$error = fn(string $field): string => '<p class="field-error" id="' . $field . '_error" aria-live="polite">' . e($errors[$field] ?? '') . '</p>';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <!-- cover: the calendar reaches around the home line of a phone -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Request a repair | Mendly</title>
    <meta name="description" content="Tell a repair expert what you’d like changed or repaired. No payment needed now.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/home-shared.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/details-shared.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/request-fields.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/photo-picker.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/request-dialogs.css'); ?>">
    <?php if ($canChange): ?>
        <link rel="stylesheet" href="<?php echo asset('assets/css/choose-service.css'); ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?php echo asset('assets/css/submit-request.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<!-- On wide screens the form is on the left, and the service and what happens next are on
     the right. On small ones everything is one column: the service comes before the fields,
     and what happens next between the photos and the button. -->
<main id="main-content" class="details request">

    <div class="request-head">
        <a href="<?php echo e($backTo); ?>" class="details-link"><?php echo icon('arrow-left'); ?> <span><?php echo e($back); ?></span></a>
        <h1>Request a repair</h1>
        <p class="request-lead">Tell <?php echo e($firstName); ?> what you’d like changed or repaired.</p>
        <p class="request-required"><span class="field-required">*</span> Required</p>
    </div>

    <aside class="request-side">
        <section class="service-card" aria-label="The service">
            <img src="<?php echo e(servicePhoto($service['photo'], $service['category_photo'], $service['title'])); ?>" alt="" class="card-photo" width="924" height="414" fetchpriority="high">
            <h2><?php echo e($service['title']); ?></h2>

            <div class="card-expert">
                <?php if ($photoOfExpert): ?>
                    <img src="<?php echo e($photoOfExpert); ?>" alt="" class="avatar" width="54" height="54">
                <?php else: ?>
                    <span class="avatar initials-avatar" aria-hidden="true"><?php echo e(nameInitials($name)); ?></span>
                <?php endif; ?>
                <b><?php echo e($name); ?></b>
                <?php if ($service['verified']): ?>
                    <span class="verified"><?php echo icon('verified'); ?> Verified expert</span>
                <?php endif; ?>
            </div>

            <?php if ($place !== '' || $duration !== ''): ?>
                <ul class="card-facts" role="list">
                    <?php if ($place !== ''): ?>
                        <li><?php echo icon('map-pin'); ?> <span><?php echo e($place); ?></span></li>
                    <?php endif; ?>
                    <?php if ($duration !== ''): ?>
                        <li><?php echo icon('clock'); ?> <span><span class="visually-hidden">Takes about </span><?php echo e($duration); ?></span></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>

            <div class="card-line">
                <p class="card-price">
                    <?php if ($price !== null): ?>
                        From <strong><?php echo $price; ?></strong>
                    <?php else: ?>
                        <strong class="no-price">Price on request</strong>
                    <?php endif; ?>
                </p>
                <?php if ($canChange): // what is in the form stays (assets/js/submit-request.js) ?>
                    <a class="card-change" id="changeService" href="<?php echo e(profileUrl((int) $service['expert_id'])); ?>#services" aria-haspopup="dialog">Change<span class="visually-hidden"> the service</span></a>
                <?php endif; ?>
            </div>
            <p class="card-note">Final price may vary after inspection.</p>

            <!-- On small screens the place, the duration and the note are folded away -->
            <button type="button" class="card-more" id="showService" aria-expanded="false" aria-label="More about this service"><?php echo icon('chevron-down'); ?></button>
        </section>

        <section class="next-steps">
            <?php echo heartThread(); ?>
            <h2>What happens next?</h2>
            <ol>
                <li><?php echo e($firstName); ?> reviews your request and discusses a quote with you.</li>
                <li>You agree on the price before any work starts.</li>
                <li id="handoverStep"><?php echo e(sprintf(HANDOVER_METHODS[$values['handover_method']][2] ?? HANDOVER_METHODS['chat'][2], $firstName)); ?></li>
            </ol>
            <img src="assets/images/browse/teddy-help.webp" alt="" width="360" height="230">
        </section>
    </aside>

    <form class="request-form soft-fields" id="requestForm" method="post" action="<?php echo e($address); ?>" enctype="multipart/form-data">
        <div class="request-fields">
            <?php echo csrfField(); ?>

            <div class="field-pair">
                <div class="form-field">
                    <label for="item_name" class="field-label">Item name <span class="field-required" aria-hidden="true">*</span></label>
                    <input type="text" class="field" id="item_name" name="item_name" value="<?php echo e($values['item_name']); ?>" placeholder="e.g. <?php echo e($item); ?>" maxlength="<?php echo REQUEST_LENGTHS['item_name']; ?>" required autocomplete="off" aria-describedby="item_name_error">
                    <?php echo $error('item_name'); ?>
                </div>

                <div class="form-field">
                    <label for="brand" class="field-label">Brand <span class="field-optional">(optional)</span></label>
                    <input type="text" class="field" id="brand" name="brand" value="<?php echo e($values['brand']); ?>" placeholder="e.g. <?php echo e($brand); ?>" maxlength="<?php echo REQUEST_LENGTHS['brand']; ?>" autocomplete="off" aria-describedby="brand_error">
                    <?php echo $error('brand'); ?>
                </div>
            </div>

            <div class="form-field">
                <label for="repair_description" class="field-label">What needs fixing? <span class="field-required" aria-hidden="true">*</span></label>
                <textarea class="field" data-counted id="repair_description" name="repair_description" rows="2" placeholder="e.g. <?php echo e($problemInWords); ?>" maxlength="<?php echo REQUEST_LENGTHS['repair_description']; ?>" required aria-describedby="description_left repair_description_error"><?php echo e($values['repair_description']); ?></textarea>
                <p class="field-note" id="description_left" hidden></p>
                <?php echo $error('repair_description'); ?>
            </div>

            <!-- The browser's own date field keeps the date. With scripts, a button in its place
                 shows it in words and opens the calendar (assets/js/date-picker.js). -->
            <div class="form-field">
                <label for="preferred_date" class="field-label" id="dateLabel">When do you need it by? <span class="field-optional">(optional)</span></label>
                <div class="date-field">
                    <input type="date" class="field" id="preferred_date" name="preferred_date" value="<?php echo e($values['preferred_date']); ?>" min="<?php echo malaysianTime()->format('Y-m-d'); ?>" max="9999-12-31" aria-describedby="dateNote preferred_date_error">
                    <button type="button" class="field" id="openCalendar" aria-haspopup="dialog" aria-expanded="false" aria-labelledby="dateLabel dateInWords" aria-describedby="dateNote preferred_date_error" hidden><span id="dateInWords">Select a date</span> <?php echo icon('calendar'); ?></button>
                </div>
                <p class="field-note" id="dateNote">Your expert will confirm availability.</p>
                <?php echo $error('preferred_date'); ?>
            </div>

            <fieldset class="form-field handover">
                <legend class="field-label">Preferred handover method</legend>
                <div class="choice-cards">
                    <?php foreach (HANDOVER_METHODS as $method => [$words, $picture, $step]): ?>
                        <label>
                            <?php echo icon($picture); ?>
                            <span><?php echo $words; ?></span>
                            <input type="radio" name="handover_method" value="<?php echo $method; ?>" data-step="<?php echo e(sprintf($step, $firstName)); ?>"<?php echo $values['handover_method'] === $method ? ' checked' : ''; ?>>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?php echo $error('handover_method'); ?>
            </fieldset>

            <!-- The real file field covers "Add photos", so choosing, dropping files on it and
                 the keyboard work without a script. The chosen photos come before it
                 (assets/js/photo-picker.js). -->
            <div class="form-field photo-picker request-photos">
                <label for="reference_images" class="field-label">Photos <span class="field-optional">(recommended)</span></label>
                <p class="field-note" id="photoNote">A full view and a close-up help <?php echo e($firstName); ?> give a more accurate quote.</p>
                <p class="photo-count" hidden><span class="visually-hidden">Photos added: </span><span data-chosen>0</span> / <?php echo MAX_REQUEST_PHOTOS; ?></p>
                <ul class="photo-tiles" role="list">
                    <li class="photo-add">
                        <input type="file" id="reference_images" name="reference_images[]" multiple accept="image/jpeg,image/png,image/webp" data-max-photos="<?php echo MAX_REQUEST_PHOTOS; ?>" data-max-mb="<?php echo $maxMB; ?>" data-max-total="<?php echo iniBytes(ini_get('post_max_size')); ?>" aria-describedby="photoNote photoTypes reference_images_error">
                        <?php echo icon('image-plus'); ?>
                        <strong>Add photos</strong>
                        <span>or drop files here</span>
                    </li>
                </ul>
                <p class="photo-types" id="photoTypes">JPG, PNG or WebP · <?php echo $maxMB; ?> MB each</p>
                <?php echo $error('reference_images'); ?>
            </div>
        </div>

        <div class="request-send">
            <p class="message message-error" id="form_error" role="alert"><?php echo e($errors['form'] ?? ''); ?></p>
            <button type="submit" class="btn btn-main" data-ready data-busy="Sending your request…">Send request <?php echo icon('arrow-right'); ?></button>
            <p>No payment needed now.</p>
        </div>
    </form>
</main>

<?php include __DIR__ . '/../includes/calendar.php'; ?>

<?php
if ($canChange) {
    $expert = $service;
    $chosen = $serviceId;
    include __DIR__ . '/../includes/choose-service.php';
}
?>

<?php
$leaveWords = 'Your request won’t be sent.';
include __DIR__ . '/../includes/leave-sheet.php';
?>

<div class="toasts"><div role="status"></div></div>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<script src="<?php echo asset('assets/js/tools.js'); ?>"></script>
<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/sheet.js'); ?>"></script>
<script src="<?php echo asset('assets/js/leave-guard.js'); ?>"></script>
<script src="<?php echo asset('assets/js/date-picker.js'); ?>"></script>
<script src="<?php echo asset('assets/js/photo-picker.js'); ?>"></script>
<script src="<?php echo asset('assets/js/submit-request.js'); ?>"></script>

</body>
</html>
