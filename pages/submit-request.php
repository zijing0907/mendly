<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/ai.php';

// Only signed-in customers can submit requests. Guests are sent to log in and
// come back here, experts back to the service page (they can't hire other experts).
if (!isset($_SESSION['user_id'])) {
  header('Location: ' . url("pages/login.php?service=" . (int) ($_GET['service'] ?? 0) . "&then=request"));
  exit();
}

if (currentRole() !== 'customer') {
  header('Location: ' . url("pages/service-details.php?id=" . (int) ($_GET['service'] ?? 0)));
  exit();
}

$customerID = (int) $_SESSION['user_id'];

/*
|--------------------------------------------------------------------------
| Validate Service
|--------------------------------------------------------------------------
*/
if (! isset($_GET['service']) || ! is_numeric($_GET['service'])) {
  header('Location: ' . url("pages/browse-services.php"));
  exit();
}

$serviceID = (int) $_GET['service'];

/*
|--------------------------------------------------------------------------
| Load Service
|--------------------------------------------------------------------------
*/
$sql = "
    SELECT
        s.service_id,
        s.title,
        s.description,
        s.starting_price,
        s.estimated_duration,
        e.expert_id,
        e.full_name,
        e.state,
        e.city,
        c.category_name,
        COALESCE(
            (
                SELECT image_path
                FROM service_images
                WHERE service_id = s.service_id
                ORDER BY display_order
                LIMIT 1
            ),
            c.image_path
        ) AS thumbnail,
        review_summary.average_rating,
        COALESCE(review_summary.total_reviews, 0) AS total_reviews
    FROM services s
    INNER JOIN experts e ON s.expert_id = e.expert_id
    INNER JOIN categories c ON s.category_id = c.category_id
    LEFT JOIN (
        SELECT
            rq.service_id,
            ROUND(AVG(r.rating), 1) AS average_rating,
            COUNT(r.review_id) AS total_reviews
        FROM repair_requests rq
        INNER JOIN reviews r ON rq.request_id = r.request_id
        GROUP BY rq.service_id
    ) review_summary ON review_summary.service_id = s.service_id
    WHERE s.service_id = ? AND s.status = 'active' AND e.approval_status = 'approved'
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $serviceID);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if (mysqli_num_rows($result) === 0) {
  header('Location: ' . url("pages/browse-services.php"));
  exit();
}

$service = mysqli_fetch_assoc($result);

/*
|--------------------------------------------------------------------------
| Default Form Values
|--------------------------------------------------------------------------
*/
$itemName          = "";
$brand             = "";
$repairDescription = "";
$additionalNotes   = "";

$errors = [];

// Validated uploads waiting to be moved into place: [tmp path, safe extension]
$pendingImages = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

  $itemName          = trim($_POST['item_name'] ?? '');
  $brand             = trim($_POST['brand'] ?? '');
  $repairDescription = trim($_POST['repair_description'] ?? '');
  $additionalNotes   = trim($_POST['additional_notes'] ?? '');

  if ($itemName === '') {
    $errors[] = "Item name is required.";
  }

  if ($repairDescription === '') {
    $errors[] = "Repair description is required.";
  }

  if (isset($_FILES['reference_images']) && is_array($_FILES['reference_images']['name'])) {

    $totalFiles = count(array_filter($_FILES['reference_images']['name']));

    if ($totalFiles > 5) {
      $errors[] = "You can upload a maximum of 5 images.";
    }

    foreach ($_FILES['reference_images']['tmp_name'] as $index => $tmpName) {

      if ($_FILES['reference_images']['error'][$index] === UPLOAD_ERR_NO_FILE) {
        continue;
      }

      if ($_FILES['reference_images']['error'][$index] !== UPLOAD_ERR_OK) {
        $errors[] = "Failed to upload one of the images.";
        continue;
      }

      if ($_FILES['reference_images']['size'][$index] > 5 * 1024 * 1024) {
        $errors[] = "Each image must not exceed 5MB.";
        continue;
      }

      // Read the real image type from the file's bytes and pick the
      // extension ourselves. The original filename is never trusted:
      // keeping it would let someone upload "photo.php" and run it.
      $extension = safeImageExtension($tmpName);

      if ($extension === null) {
        $errors[] = "Only JPG, PNG and WEBP images are allowed.";
        continue;
      }

      // AI safety check (no gore/violence or sexual content); skipped if AI is off
      $rejection = photoRejectionReason($tmpName);
      if ($rejection !== null) {
        $errors[] = $rejection;
        continue;
      }

      $pendingImages[] = [$tmpName, $extension];
    }
  }

  if (empty($errors)) {
    $sql = "
        INSERT INTO repair_requests
            (customer_id, service_id, item_name, brand, repair_description, additional_notes)
        VALUES (?, ?, ?, ?, ?, ?)
        ";

    $stmt = mysqli_prepare($conn, $sql);

    mysqli_stmt_bind_param(
      $stmt,
      "iissss",
      $customerID,
      $serviceID,
      $itemName,
      $brand,
      $repairDescription,
      $additionalNotes
    );

    if (! mysqli_stmt_execute($stmt)) {
      $errors[] = "Unable to submit repair request. Please try again.";
    } else {
      $requestID = mysqli_insert_id($conn);

      if ($pendingImages) {
        $uploadDir = dirname(__DIR__) . "/uploads/request-images/";

        if (! is_dir($uploadDir)) {
          mkdir($uploadDir, 0755, true);
        }

        $imageStmt = mysqli_prepare(
          $conn,
          "INSERT INTO request_images (request_id, image_path, display_order) VALUES (?, ?, ?)"
        );

        $order = 1;
        foreach ($pendingImages as [$tmpName, $extension]) {
          $fileName = 'request_' . $requestID . '_' . bin2hex(random_bytes(8)) . '.' . $extension;

          if (move_uploaded_file($tmpName, $uploadDir . $fileName)) {
            $webPath = 'uploads/request-images/' . $fileName;
            mysqli_stmt_bind_param($imageStmt, "isi", $requestID, $webPath, $order);
            mysqli_stmt_execute($imageStmt);
            $order++;
          }
        }
      }

      // Let the customer know the request landed, in their chat thread
      // with this expert (same flow api/update-request-status.php continues).
      $label = $itemName . ($brand !== '' ? " ({$brand})" : '');
      sendAutoMessage(
        $conn,
        $customerID,
        (int) $service['expert_id'],
        "🔔 New repair request received: {$label}.\nStatus: Pending — we'll review your item and get back to you shortly."
      );

      header('Location: ' . url("pages/my-requests.php?success=1"));
      exit();
    }
  }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <!-- All relative links on this page resolve from the project root -->
  <base href="<?php echo e(url()); ?>">
  <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Submit Repair Request | Mendly</title>
  <meta name="description" content="Tell us about your item and the repair issue. The repair expert will review your request before providing a quotation.">
  <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/submit-request.css'); ?>">
</head>

<body>

  <?php include __DIR__ . '/../includes/header.php'; ?>

  <main>

    <div class="page-head page-head-app">
      <div class="wrap">
        <h1>Submit Repair Request</h1>

        <p class="page-lead">
          Tell us about your item and the repair issue. The repair expert will review
          your request before providing a quotation.
        </p>
      </div>
    </div>

    <div class="wrap request-layout">

      <!-- The service this request is for -->
      <section class="job">
        <img class="job-photo" src="<?php echo htmlspecialchars($service['thumbnail']); ?>" alt="">

        <div class="job-label sewn">
          <h2><?php echo htmlspecialchars($service['title']); ?></h2>
          <p class="job-category"><?php echo htmlspecialchars($service['category_name']); ?></p>

          <p class="job-expert">by <strong><?php echo htmlspecialchars($service['full_name']); ?></strong></p>

          <?php if ((int) $service['total_reviews'] === 0): ?>
            <p class="with-icon"><?php echo icon('star'); ?> New: no reviews yet</p>
          <?php else: ?>
            <p class="with-icon"><?php echo icon('star', 'icon-fill'); ?>
              <?php echo number_format($service['average_rating'], 1); ?>
              (<?php echo (int) $service['total_reviews']; ?> <?php echo (int) $service['total_reviews'] === 1 ? 'Review' : 'Reviews'; ?>)
            </p>
          <?php endif; ?>
        </div>

        <div class="job-summary">
          <h3>Service Summary</h3>

          <dl>
            <div>
              <dt>Starting Price</dt>
              <dd>RM <?php echo number_format($service['starting_price'], 2); ?></dd>
            </div>
            <div>
              <dt>Estimated Duration</dt>
              <dd><?php echo htmlspecialchars($service['estimated_duration']); ?></dd>
            </div>
            <div>
              <dt>Location</dt>
              <dd><?php echo htmlspecialchars(placeName($service)); ?></dd>
            </div>
          </dl>
        </div>
      </section>

      <form action="" method="POST" enctype="multipart/form-data" class="request-form">
        <?php echo csrfField(); ?>

        <?php if (! empty($errors)) { ?>
          <div class="message message-error" role="alert">
            <?php echo icon('alert-circle'); ?>
            <ul>
              <?php foreach ($errors as $error) { ?>
                <li><?php echo htmlspecialchars($error); ?></li>
              <?php } ?>
            </ul>
          </div>
        <?php } ?>

        <!-- Item Information -->
        <section>
          <h2>Item Information</h2>

          <div class="form-row">
            <div class="form-field">
              <label class="field-label" for="item_name">Item Name <span class="field-required">*</span></label>
              <input
                type="text"
                id="item_name"
                name="item_name"
                class="field"
                maxlength="150"
                required
                value="<?php echo htmlspecialchars($itemName); ?>"
                placeholder="e.g. Louis Vuitton Neverfull MM"
                aria-describedby="item-error">
              <span class="field-error" id="item-error"></span>
            </div>

            <div class="form-field">
              <label class="field-label" for="brand">Brand <span class="field-optional">(Optional)</span></label>
              <input
                type="text"
                id="brand"
                name="brand"
                class="field"
                maxlength="100"
                value="<?php echo htmlspecialchars($brand); ?>"
                placeholder="e.g. Louis Vuitton">
            </div>
          </div>
        </section>

        <!-- Repair Description -->
        <section>
          <h2>Problem Description</h2>

          <div class="form-field">
            <label class="field-label" for="repair_description">Describe the issue <span class="field-required">*</span></label>
            <textarea
              id="repair_description"
              name="repair_description"
              class="field"
              rows="7"
              maxlength="1000"
              required
              aria-describedby="description-note description-error"><?php echo htmlspecialchars($repairDescription); ?></textarea>
            <span class="field-note" id="description-note">
              Describe the damage, missing parts, stains, scratches, or anything else that will
              help the repair expert understand the problem. Please provide as much detail as possible.
            </span>
            <span class="field-error" id="description-error"></span>
          </div>
        </section>

        <!-- Upload -->
        <section>
          <h2>Reference Images</h2>
          <p>Upload clear photos to help the repair expert assess the item.</p>

          <div class="form-field">
            <label class="file-drop" id="upload-box" for="reference_images">
              <input
                type="file"
                id="reference_images"
                name="reference_images[]"
                multiple
                accept=".jpg,.jpeg,.png,.webp"
                aria-describedby="image-count image-error">
              <?php echo icon('image'); ?>
              <strong>Click to upload images</strong>
              <span>Maximum 5 images (JPG, PNG, WEBP)</span>
            </label>

            <span class="field-note" id="image-count" role="status">0 / 5 images selected</span>
            <span class="field-error" id="image-error"></span>
          </div>

          <div class="photo-row" id="image-preview"></div>
        </section>

        <!-- Notes -->
        <section>
          <h2><label for="additional_notes">Additional Notes</label></h2>

          <div class="form-field">
            <textarea
              id="additional_notes"
              name="additional_notes"
              class="field"
              rows="4"
              maxlength="500"
              aria-describedby="notes-note"><?php echo htmlspecialchars($additionalNotes); ?></textarea>
            <span class="field-note" id="notes-note">
              Pickup preference, urgency, preferred contact method, or any additional information.
            </span>
          </div>
        </section>

        <div class="form-actions">
          <button type="submit" class="btn btn-main" <?php echo $itemName === '' || $repairDescription === '' ? 'aria-disabled="true"' : ''; ?>>Submit Repair Request</button>
        </div>

      </form>

      <aside class="request-help">
        <section>
          <h2>How It Works</h2>

          <ol class="steps">
            <li>Submit your repair request</li>
            <li>Expert reviews your item</li>
            <li>Receive a quotation</li>
            <li>Repair begins after approval</li>
          </ol>
        </section>

        <section>
          <h2>Tips</h2>

          <ul class="tips">
            <li>Upload clear photos from different angles.</li>
            <li>Describe the damage in as much detail as possible.</li>
            <li>The final quotation will be confirmed after inspection.</li>
          </ul>
        </section>
      </aside>

    </div>

  </main>

  <?php include __DIR__ . '/../includes/footer.php'; ?>

  <script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
  <script src="<?php echo asset('assets/js/submit-request.js'); ?>"></script>

</body>

</html>
