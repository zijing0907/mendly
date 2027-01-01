<?php
require_once __DIR__ . '/../includes/helpers.php';    // starts the session, answerJson(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/services.php';   // hiding, showing and deleting a service
/** @var mysqli $conn */

// What an expert does with a service on My services: hide it, show it again, or delete it. And
// whether they take new requests, which the Dashboard has too. The scripts of both pages get
// JSON and stay there. Every rule is checked here again, whatever the page has shown.
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

$work = function () use ($conn, $action): array {
    $expertId  = sentBy('expert');
    $serviceId = (int) ($_POST['service_id'] ?? 0);
    switch ($action) {
        case 'pause':    // this is about the expert: a hidden service stays hidden when they go on
        case 'resume':
            runSql($conn, 'UPDATE experts SET accepting_requests = ? WHERE expert_id = ?', [$action === 'resume' ? 1 : 0, $expertId]);
            return ['success' => true, 'accepting' => $action === 'resume'];
        case 'activate':
        case 'deactivate':
            setHidden($conn, $expertId, $serviceId, $action === 'deactivate');
            return ['success' => true];
        case 'delete':
            deleteService($conn, $expertId, $serviceId);
            return ['success' => true];
        default:
            throw new Refusal('Unknown action', 400);
    }
};

if (wantsJson()) {
    answerJson($work);
}

// Without scripts the page comes back, and says what has happened
requireRole('expert');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/my-services.php');
}
try {
    $work();
    $news = ['pause' => 'paused', 'resume' => 'resumed', 'activate' => 'activated', 'deactivate' => 'deactivated', 'delete' => 'deleted'][$action];
} catch (Refusal $refusal) {
    $news = [404 => 'not_found', 409 => 'has_requests'][$refusal->getCode()] ?? 'not_saved';
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    $news = 'not_saved';
}
redirect("pages/my-services.php?msg=$news");
