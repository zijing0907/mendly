<?php
require_once __DIR__ . '/../includes/helpers.php';    // starts the session, answerJson(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/services.php';   // what the form may say, and how it is saved
/** @var mysqli $conn */

// Adds a service of an expert (serviceId 0), or saves the changes of one. assets/js/add-service.js
// gets JSON and stays on the form if something is wrong. Without scripts the form comes back with
// what was typed.
$words     = $mistakes = [];
$serviceId = (int) ($_POST['serviceId'] ?? 0);

$work = function () use ($conn, $serviceId, &$words, &$mistakes): array {
    $expertId = sentBy('expert');
    $isNew    = $serviceId === 0;
    $list     = fn(string $field): array => array_values(array_filter((array) ($_POST[$field] ?? []), 'is_string'));

    // A new one that comes again has been saved already, and only its answer got lost. Then this
    // form changes that one, so it is never there twice.
    $key       = sentKey($_POST['send_key'] ?? null);
    $serviceId = $isNew && $key ? (int) ($_SESSION['added_services'][$key] ?? 0) : $serviceId;
    $now       = $serviceId ? ownService($conn, $expertId, $serviceId) : null;

    [$words, $mistakes] = sentService($conn, $now);
    if ($mistakes) {
        throw new Refusal('Please check what is marked in red.', 422, ['errors' => $mistakes]);
    }
    $photos    = [...$list('photos'), ...keepDrafts($expertId, 'servicePhotos', SERVICE_PHOTOS)];   // the last ones come without scripts
    $serviceId = saveService($conn, $expertId, $serviceId, $words, $photos, $list('known'));
    if ($isNew && $key) {
        $_SESSION['added_services'] = array_slice([$key => $serviceId] + ($_SESSION['added_services'] ?? []), 0, 20, true);
    }
    return ['success' => true, 'next' => 'pages/my-services.php?msg=' . ($isNew ? 'added' : 'updated') . "&service=$serviceId"];
};

if (wantsJson()) {
    answerJson($work);
}

requireRole('expert');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/add-service.php');
}
try {
    redirect($work()['next']);
} catch (Refusal $refusal) {
    if ($refusal->getCode() === 404) {
        redirect('pages/my-services.php?msg=not_found');
    }
    $mistakes = $refusal->more['errors'];
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    $mistakes = ['form' => 'They’re still here. Please save again in a moment.'];
}
$_SESSION['unsaved_service'] = ['service_id' => $serviceId, 'words' => $words, 'mistakes' => $mistakes];
redirect('pages/add-service.php' . ($serviceId ? "?id=$serviceId" : ''));
