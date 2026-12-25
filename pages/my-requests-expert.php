<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
// Expert-side view of every repair request tied to their services, with a
// status control per request. Mirrors pages/my-requests.php's read-only customer
// view, but adds the ability to advance status (which fires the automated
// chat message via api/update-request-status.php).


require_once __DIR__ . '/../includes/db.php';

$expertId    = requireRole('expert');
$currentPage = 'expert_requests';

$sql = "SELECT rq.request_id, rq.item_name, rq.brand, rq.repair_description,
               rq.additional_notes, rq.status, rq.request_date,
               c.full_name AS customer_name, s.title AS service_title,
               rq.quoted_price,
               -- The customer's own photo of the item if they uploaded one,
               -- otherwise the service / category photo
               COALESCE(
                 (SELECT image_path FROM request_images WHERE request_id = rq.request_id ORDER BY display_order LIMIT 1),
                 (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order LIMIT 1),
                 cat.image_path
               ) AS thumbnail
        FROM repair_requests rq
        INNER JOIN services s ON rq.service_id = s.service_id
        INNER JOIN categories cat ON s.category_id = cat.category_id
        INNER JOIN customers c ON rq.customer_id = c.customer_id
        WHERE s.expert_id = ?
        ORDER BY (rq.status IN ('Completed', 'Cancelled')) ASC, rq.request_date DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $expertId);
mysqli_stmt_execute($stmt);
$requests = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
mysqli_stmt_close($stmt);
mysqli_close($conn);

// The way of a repair, in order. An open request shows how far it is.
$steps = ['Pending', 'Accepted', 'In Progress', 'Ready for Collection', 'Completed'];

// What an expert is allowed to move a request to, from its current status.
$nextSteps = [
  'Pending'              => ['Accepted', 'Cancelled'],
  'Accepted'             => ['In Progress', 'Cancelled'],
  'In Progress'          => ['Ready for Collection', 'Cancelled'],
  'Ready for Collection' => ['Completed'],
  'Completed'            => [],
  'Cancelled'            => [],
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <!-- All relative links on this page resolve from the project root -->
  <base href="<?php echo e(url()); ?>">
  <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Requests | Mendly</title>
  <meta name="description" content="Review incoming requests and update their status as you work on them.">
  <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/my-requests-expert.css'); ?>">
</head>

<body>

  <?php include __DIR__ . '/../includes/header.php'; ?>

  <main>

    <div class="page-head page-head-app">
      <div class="wrap">
        <nav class="breadcrumb" aria-label="Breadcrumb">
          <ol>
            <li><a href="index.php">Home</a></li>
            <li aria-current="page">Manage Requests</li>
          </ol>
        </nav>
        <h1>Repair Requests</h1>
        <p class="page-lead">Review incoming requests and update their status as you work on them.</p>
      </div>
    </div>

    <div class="wrap requests">

      <?php if (!$requests): ?>
        <div class="empty-note">
          <h2>No repair requests yet.</h2>
        </div>
      <?php endif; ?>

      <?php foreach ($requests as $req): ?>
        <?php
        $id      = (int) $req['request_id'];
        $status  = $req['status'];
        $options = $nextSteps[$status] ?? [];
        $step    = array_search($status, $steps, true);
        ?>
        <article class="request-card <?php echo $options ? 'is-open' : ''; ?>" data-request-id="<?php echo $id; ?>">

          <img
            class="request-photo"
            src="<?php echo htmlspecialchars($req['thumbnail'] ?: 'assets/images/logo.png'); ?>"
            alt="<?php echo htmlspecialchars($req['item_name']); ?>"
            loading="lazy">

          <div class="request-label <?php echo $options ? 'sewn' : ''; ?>">
            <div class="request-words">
              <h2>
                <?php echo htmlspecialchars($req['item_name']); ?>
                <?php if ($req['brand']): ?>
                  <span>(<?php echo htmlspecialchars($req['brand']); ?>)</span>
                <?php endif; ?>
              </h2>
              <p class="request-meta">
                For <strong><?php echo htmlspecialchars($req['service_title']); ?></strong>
                by <strong><?php echo htmlspecialchars($req['customer_name']); ?></strong><br>
                <?php echo date('d M Y', strtotime($req['request_date'])); ?>
              </p>

              <p class="request-desc"><?php echo nl2br(htmlspecialchars($req['repair_description'])); ?></p>

              <?php if ($req['additional_notes']): ?>
                <p class="request-notes">Notes: <?php echo nl2br(htmlspecialchars($req['additional_notes'])); ?></p>
              <?php endif; ?>
            </div>

            <p class="request-status">
              <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $status)); ?>"><?php echo htmlspecialchars($status); ?></span>
            </p>

            <?php if ($options): ?>
              <div class="form-field request-update choice-row">
                <label class="field-label" for="status-<?php echo $id; ?>">Update status<span class="visually-hidden">&nbsp;of <?php echo htmlspecialchars($req['item_name']); ?></span></label>
                <span class="select-wrap">
                  <select class="field status-select" id="status-<?php echo $id; ?>" aria-describedby="status-error-<?php echo $id; ?>">
                    <option value="">Choose a status</option>
                    <?php foreach ($options as $opt): ?>
                      <option value="<?php echo htmlspecialchars($opt); ?>"><?php echo htmlspecialchars($opt); ?></option>
                    <?php endforeach; ?>
                  </select>
                </span>
                <button type="button" class="btn btn-quiet confirm-status-btn" disabled>Update</button>
                <span class="field-error" id="status-error-<?php echo $id; ?>" role="alert"></span>
              </div>

              <ol class="progress" aria-label="Progress of this repair">
                <?php foreach ($steps as $i => $name): ?>
                  <li <?php echo $i < $step ? 'class="done"' : ($i === $step ? 'aria-current="step"' : ''); ?>><span><?php echo $name; ?></span></li>
                <?php endforeach; ?>
              </ol>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>

    </div>

  </main>

  <?php include __DIR__ . '/../includes/footer.php'; ?>

  <script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
  <script src="<?php echo asset('assets/js/my-requests-expert.js'); ?>"></script>

</body>

</html>
