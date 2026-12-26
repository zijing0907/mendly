<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session
require_once __DIR__ . '/../includes/db.php';

// Admins only. This page lists every contact-form message with the
// sender's name and email, so it must never be reachable anonymously.
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$allowedStatuses = ['Pending', 'In Progress', 'Resolved'];

// Status update from the per-row form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $inquiryId = (int) ($_POST['inquiry_id'] ?? 0);
    $newStatus = $_POST['status'] ?? '';

    if (!in_array($newStatus, $allowedStatuses, true)) {
        header("Location: inquiries.php");
        exit;
    }

    $updateStmt = mysqli_prepare($conn, "UPDATE inquiries SET status = ? WHERE inquiry_id = ?");
    mysqli_stmt_bind_param($updateStmt, "si", $newStatus, $inquiryId);
    mysqli_stmt_execute($updateStmt);
    mysqli_stmt_close($updateStmt);

    header("Location: inquiries.php?updated=1");
    exit;
}

// Optional filter by subject (Suggestion / Complaint / Question)
$filterType = $_GET['type'] ?? 'All';
if ($filterType !== 'All' && in_array($filterType, ['Suggestion', 'Complaint', 'Question'])) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM inquiries WHERE subject_type = ? ORDER BY created_at DESC");
    mysqli_stmt_bind_param($stmt, "s", $filterType);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
} else {
    $result = mysqli_query($conn, "SELECT * FROM inquiries ORDER BY created_at DESC");
}

$subjects = ['All' => 'All', 'Suggestion' => 'Suggestions', 'Complaint' => 'Complaints', 'Question' => 'Questions'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inquiry Management | Mendly Admin</title>
    <link rel="stylesheet" href="../<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="../<?php echo asset('assets/css/admin.css'); ?>">
</head>

<body>

    <?php $adminPage = 'inquiries'; include __DIR__ . '/../includes/admin-nav.php'; ?>

    <main>
        <div class="page-head page-head-app admin-head has-tabs">
            <div class="wrap">
                <h1>Customer &amp; Expert Inquiries</h1>

                <nav class="tabs" aria-labelledby="filterLabel">
                    <span id="filterLabel">Filter Subject:</span>
                    <?php foreach ($subjects as $type => $label): ?>
                        <a href="inquiries.php?type=<?= $type ?>" <?= $filterType === $type ? 'class="active" aria-current="page"' : '' ?>><?= $label ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>
        </div>

        <div class="wrap admin-body">
            <?php if (isset($_GET['updated'])): ?>
                <div class="message" role="status">
                    <?php echo icon('check-circle'); ?>
                    <p>Status updated.</p>
                </div>
            <?php endif; ?>

            <?php if (mysqli_num_rows($result) > 0): ?>
                <table class="table inquiry-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>User Details</th>
                            <th>User Identity</th>
                            <th>Subject</th>
                            <th>Message</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = mysqli_fetch_assoc($result)): ?>
                            <tr>
                                <td class="inquiry-id">#<?= $row['inquiry_id'] ?></td>
                                <td class="inquiry-user">
                                    <strong><?= htmlspecialchars($row['full_name']) ?></strong>
                                    <span><?= htmlspecialchars($row['email']) ?></span>
                                </td>
                                <td class="inquiry-identity" data-label="User Identity"><?= htmlspecialchars($row['user_type']) ?></td>
                                <td class="inquiry-subject" data-label="Subject"><?= htmlspecialchars($row['subject_type']) ?></td>
                                <td class="inquiry-message"><?= nl2br(htmlspecialchars($row['message'])) ?></td>
                                <td class="inquiry-status">
                                    <span class="status-badge status-<?= strtolower(str_replace(' ', '-', $row['status'])) ?>"><?= htmlspecialchars($row['status']) ?></span>
                                </td>
                                <td class="inquiry-action">
                                    <form method="POST" action="inquiries.php" class="choice-row">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="inquiry_id" value="<?= $row['inquiry_id'] ?>">
                                        <span class="select-wrap">
                                            <select class="field" name="status" aria-label="Status of inquiry #<?= $row['inquiry_id'] ?>">
                                                <?php foreach ($allowedStatuses as $status): ?>
                                                    <option value="<?= $status ?>" <?= $row['status'] === $status ? 'selected' : '' ?>><?= $status ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </span>
                                        <button type="submit" name="update_status" class="btn btn-quiet">Save</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="empty-note">No inquiries found.</p>
            <?php endif; ?>
        </div>
    </main>

</body>

</html>
