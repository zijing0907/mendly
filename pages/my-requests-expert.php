<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
// Expert-side view of every repair request tied to their services. For a new
// request the expert writes a quote beside the conversation with the customer
// (pages/messages.php). Once the customer has accepted it, a status control
// moves the repair on (api/update-request-status.php), which the customer
// reads in that conversation too.


require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/lifecycle.php';   // quotations, and what an expert may do next

$expertId    = requireRole('expert');
$currentPage = 'expert_requests';

$sql = "SELECT rq.*, UNIX_TIMESTAMP(rq.accepted_at) AS accepted_time, c.full_name AS customer_name,
               s.title AS service_title, s.estimated_duration,
               -- Shown when the customer sent no photos of the item: the
               -- service photo, or else the category photo
               COALESCE(
                 (SELECT image_path FROM service_images WHERE service_id = s.service_id ORDER BY display_order LIMIT 1),
                 cat.image_path
               ) AS fallback_photo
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

// The customers' own photos, for every request on the page in one query. It
// checks the owner of the service again, so an expert only gets the photos
// that were sent to them.
$photoStmt = mysqli_prepare(
  $conn,
  "SELECT ri.request_id, ri.image_path
   FROM request_images ri
   INNER JOIN repair_requests rq ON ri.request_id = rq.request_id
   INNER JOIN services s ON rq.service_id = s.service_id
   WHERE s.expert_id = ?
   ORDER BY ri.display_order, ri.image_id"
);
mysqli_stmt_bind_param($photoStmt, 'i', $expertId);
mysqli_stmt_execute($photoStmt);

$photosByRequest = [];
foreach (mysqli_fetch_all(mysqli_stmt_get_result($photoStmt), MYSQLI_ASSOC) as $row) {
  $photosByRequest[$row['request_id']][] = $row['image_path'];
}
mysqli_stmt_close($photoStmt);

$requestIds = array_column($requests, 'request_id');
$quotations = quotationsOf($conn, $requestIds);
$wishes     = collectionWishes($conn, $requestIds);

// The way of a repair, in order. An open request shows how far it is.
$steps = ['Pending', 'Quoted', 'Accepted', 'In Progress', 'Ready for Collection', 'Completed'];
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
        $id        = (int) $req['request_id'];
        $status    = $req['status'] ?: 'Pending';
        $options   = EXPERT_STEPS[$status] ?? [];
        $quotation = $quotations[$id][0] ?? null;   // the last one
        $state     = requestState($status, $quotation['status'] ?? null);
        $step      = REQUEST_STATES[$state]['stage'];
        $photos    = $photosByRequest[$id] ?? [];
        $total     = count($photos);
        $customer  = firstName($req['customer_name']);
        $answer    = $quotation['status'] ?? null;
        $wish      = $status === 'Ready for Collection' ? $wishes[$id] ?? null : null;
        // What the two agreed on, and what the customer would like. Older
        // requests don't have all of it.
        $facts = array_filter([
          'Preferred date'       => isset($req['preferred_date']) ? dateInWords($req['preferred_date']) : null,
          'Handover'             => HANDOVER_METHODS[$req['handover_method'] ?? ''][0] ?? null,
          'Agreed price'         => $status !== 'Pending' && $status !== 'Cancelled' && $req['quoted_price'] !== null ? ringgit((float) $req['quoted_price']) : null,
          'Collection'           => $wish ? collectionInWords($wish) : null,
          'Arrangement'          => $wish ? arrangementState($wish, 'expert', ['customer' => $customer]) : null,
        ]);
        // Where there is room, two photos share one row. With more, the first
        // has a row of its own and the others share the one below it.
        $columns = $total > 2 ? $total - 1 : $total;
        ?>
        <article class="request-card <?php echo $options ? 'is-open' : ''; ?>" id="request-<?php echo $id; ?>" data-request-id="<?php echo $id; ?>">

          <?php if ($photos): ?>
            <ul class="request-photos" style="--columns: <?php echo $columns; ?>">
              <?php foreach ($photos as $i => $path): ?>
                <li>
                  <button type="button" class="photo-button" aria-haspopup="dialog">
                    <img
                      src="<?php echo e($path); ?>"
                      alt="<?php echo e($req['item_name']); ?>, photo <?php echo $i + 1; ?> of <?php echo $total; ?>"
                      loading="lazy">
                  </button>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <img
              class="request-photo"
              src="<?php echo e($req['fallback_photo'] ?: 'assets/images/logo.png'); ?>"
              alt="Service photo: <?php echo e($req['service_title']); ?>"
              loading="lazy">
          <?php endif; ?>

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

              <?php if ($facts): ?>
                <p class="request-meta request-notes">
                  <?php foreach ($facts as $name => $fact): ?>
                    <?php echo $name; ?>: <strong><?php echo e($fact); ?></strong><br>
                  <?php endforeach; ?>
                </p>
              <?php endif; ?>
            </div>

            <p class="request-status">
              <span class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $status)); ?>"><?php echo htmlspecialchars($state === 'quoted' ? 'Quotation sent' : $status); ?></span>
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

            <?php endif; ?>

            <!-- What became of the last quote, and the way to the conversation, where the next one is written -->
            <div class="request-talk">
              <?php if ($status === 'Pending' && $answer === 'sent'): ?>
                <p>
                  You sent a quote<?php echo $quotation['sent_at'] ? ' on ' . shortDay((int) $quotation['sent_at']) : ''; ?>:
                  <strong><?php echo ringgit((float) $quotation['total']); ?></strong><?php echo durationText($quotation['estimated_duration']) !== '' ? ', ' . e(durationText($quotation['estimated_duration'])) : ''; ?>.
                  <?php echo e($customer); ?> hasn’t answered yet.
                </p>
              <?php elseif ($status === 'Pending' && $answer === 'declined'): ?>
                <p>
                  <?php echo e($customer); ?> declined your quote of <strong><?php echo ringgit((float) $quotation['total']); ?></strong><?php echo $quotation['declined_at'] ? ' on ' . shortDay((int) $quotation['declined_at']) : ''; ?>.
                </p>
                <?php if ($quotation['decline_reason'] !== null): ?>
                  <p>“<?php echo nl2br(e($quotation['decline_reason'])); ?>”</p>
                <?php endif; ?>
              <?php endif; ?>

              <div class="talk-links">
                <?php if ($status === 'Pending'): ?>
                  <a class="btn <?php echo $answer === 'sent' ? 'btn-quiet' : 'btn-main'; ?>" href="pages/messages.php?request=<?php echo $id; ?>&amp;quote=1"><?php echo $answer === null ? 'Create quote' : ($answer === 'sent' ? 'Revise quote' : 'Create new quote'); ?><span class="visually-hidden"> for <?php echo e($req['item_name']); ?></span></a>
                <?php endif; ?>
                <a class="btn btn-quiet" href="pages/messages.php?request=<?php echo $id; ?>">Message <?php echo e($customer); ?><span class="visually-hidden"> about <?php echo e($req['item_name']); ?></span></a>
              </div>
            </div>

            <?php if ($options): ?>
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

    <?php if ($photosByRequest): ?>
      <!-- One photo, large. my-requests-expert.js fills it in and opens it. -->
      <dialog class="photo-viewer" aria-labelledby="viewer-title">
        <div class="viewer-photo"></div>

        <div class="viewer-label sewn">
          <div class="viewer-words">
            <h2 id="viewer-title"></h2>
            <p class="viewer-count" role="status"></p>
          </div>

          <button type="button" class="viewer-button viewer-previous" aria-label="Previous photo"><?php echo icon('chevron-left'); ?></button>
          <button type="button" class="viewer-button viewer-next" aria-label="Next photo"><?php echo icon('chevron-right'); ?></button>
          <button type="button" class="viewer-button viewer-close" aria-label="Close photo"><?php echo icon('close'); ?></button>
        </div>
      </dialog>
    <?php endif; ?>

  </main>

  <?php include __DIR__ . '/../includes/footer.php'; ?>

  <script src="<?php echo asset('assets/js/tools.js'); ?>"></script>
  <script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
  <script src="<?php echo asset('assets/js/my-requests-expert.js'); ?>"></script>

</body>

</html>
