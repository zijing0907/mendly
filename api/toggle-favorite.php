<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, checks the CSRF token
require_once __DIR__ . '/../includes/favorites.php';
/** @var mysqli $conn */

// The heart of a service, on every page that has one. save=1 saves it, and save=0 takes it out
// again. With undo=1 it comes back in its old place on Saved. Without "save" it changes to the
// other, as it always did.
answerJson(function () use ($conn): array {
    if (currentRole() !== 'customer') {
        throw new Refusal('not_logged_in', 401);
    }
    $customerId = (int) $_SESSION['user_id'];
    $serviceId  = (int) filter_var($_POST['service_id'] ?? 0, FILTER_VALIDATE_INT);
    if ($serviceId <= 0) {
        throw new Refusal('invalid_service', 400);
    }

    $isWanted = isset($_POST['save']) ? $_POST['save'] === '1' : !isSaved($conn, $customerId, 'service', $serviceId);
    if ($isWanted) {
        keepService($conn, $customerId, $serviceId, isset($_POST['undo']));
    } else {
        unsave($conn, $customerId, 'service', $serviceId);
    }
    return ['favorited' => $isWanted];
});
