<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
// Handles the Activate / Deactivate / Delete buttons on pages/my-services.php, and the one
// that pauses all new requests. The Dashboard has that one too: its script gets JSON and
// stays there.
// Every query is scoped to the logged-in expert, so one expert can never
// change another expert's listing by editing the posted service_id.
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/uploads.php';

$action = $_POST['action'] ?? '';

// Taking a break, or going on. This is about the expert, not about one service.
$isBreak   = $action === 'pause' || $action === 'resume';
$saveBreak = fn(int $expertId) => runSql($conn, 'UPDATE experts SET accepting_requests = ? WHERE expert_id = ?', [$action === 'resume' ? 1 : 0, $expertId]);

if (wantsJson()) {
    answerJson(function () use ($isBreak, $saveBreak, $action): array {
        $expertId = sentBy('expert');
        if (!$isBreak) {
            throw new Refusal('Unknown action', 400);
        }
        $saveBreak($expertId);
        return ['success' => true, 'accepting' => $action === 'resume'];
    });
}

$expertId = requireRole('expert');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url('pages/my-services.php'));
    exit;
}

$serviceId = (int) ($_POST['service_id'] ?? 0);

if ($isBreak) {
    try {
        $saveBreak($expertId);
        redirect("pages/my-services.php?msg={$action}d");
    } catch (RuntimeException $problem) {
        error_log('Mendly: ' . $problem->getMessage());
        redirect('pages/my-services.php?msg=not_saved');
    }
}

$ownerStmt = mysqli_prepare($conn, "SELECT service_id FROM services WHERE service_id = ? AND expert_id = ?");
mysqli_stmt_bind_param($ownerStmt, 'ii', $serviceId, $expertId);
mysqli_stmt_execute($ownerStmt);
$owned = mysqli_fetch_assoc(mysqli_stmt_get_result($ownerStmt));
mysqli_stmt_close($ownerStmt);

if (!$owned) {
    header('Location: ' . url('pages/my-services.php?msg=not_found'));
    exit;
}

if ($action === 'activate' || $action === 'deactivate') {
    $newStatus = $action === 'activate' ? 'active' : 'inactive';

    $stmt = mysqli_prepare($conn, "UPDATE services SET status = ? WHERE service_id = ? AND expert_id = ?");
    mysqli_stmt_bind_param($stmt, 'sii', $newStatus, $serviceId, $expertId);
    mysqli_stmt_execute($stmt);

    header('Location: ' . url('pages/my-services.php?msg=' . ($action === 'activate' ? 'activated' : 'deactivated')));
    exit;
}

if ($action === 'delete') {
    // repair_requests keeps a foreign key to services (customers need their
    // history), so a service that has ever been requested can only be
    // deactivated, not deleted.
    $countStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM repair_requests WHERE service_id = ?");
    mysqli_stmt_bind_param($countStmt, 'i', $serviceId);
    mysqli_stmt_execute($countStmt);
    $requestCount = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt))['total'];

    if ($requestCount > 0) {
        header('Location: ' . url('pages/my-services.php?msg=has_requests'));
        exit;
    }

    // The service_images and favorites rows cascade via their foreign keys, the
    // photo files don't
    $files = serviceUploads($conn, $expertId, $serviceId);

    $stmt = mysqli_prepare($conn, "DELETE FROM services WHERE service_id = ? AND expert_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $serviceId, $expertId);

    // A request that came in since the count keeps the service, and its photos
    if (!mysqli_stmt_execute($stmt)) {
        header('Location: ' . url('pages/my-services.php?msg=has_requests'));
        exit;
    }

    deleteUploads($conn, $files);

    header('Location: ' . url('pages/my-services.php?msg=deleted'));
    exit;
}

header('Location: ' . url('pages/my-services.php'));
exit;
