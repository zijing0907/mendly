<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

require_once __DIR__ . '/../includes/db.php';

// Must be logged in as an expert - customers don't have services to list.
$expertId    = requireRole('expert');
$currentPage = 'my_services';

$welcome = isset($_GET['welcome']);
$added   = isset($_GET['added']);

// ?id=N switches this page into edit mode for one of the expert's own
// services; the same form and actions/save-service.php handle both cases.
$editId  = (int) ($_GET['id'] ?? 0);
$service = [
    'service_id'         => 0,
    'category_id'        => 0,
    'title'              => '',
    'description'        => '',
    'starting_price'     => '',
    'estimated_duration' => '',
];

if ($editId > 0) {
    $editStmt = mysqli_prepare(
        $conn,
        "SELECT service_id, category_id, title, description, starting_price, estimated_duration
         FROM services WHERE service_id = ? AND expert_id = ?"
    );
    mysqli_stmt_bind_param($editStmt, 'ii', $editId, $expertId);
    mysqli_stmt_execute($editStmt);
    $found = mysqli_fetch_assoc(mysqli_stmt_get_result($editStmt));
    mysqli_stmt_close($editStmt);

    if (!$found) {
        header('Location: ' . url('pages/my-services.php?msg=not_found'));
        exit;
    }
    $service = $found;
}

$isEdit = $service['service_id'] > 0;

// Photos already attached to this service (edit mode only)
$photos = [];
if ($isEdit) {
    $photoStmt = mysqli_prepare($conn, "SELECT image_id, image_path FROM service_images WHERE service_id = ? ORDER BY display_order");
    mysqli_stmt_bind_param($photoStmt, 'i', $service['service_id']);
    mysqli_stmt_execute($photoStmt);
    $photos = mysqli_fetch_all(mysqli_stmt_get_result($photoStmt), MYSQLI_ASSOC);
}

$errorMessages = [
    'missing_fields'  => 'Please fill in all required fields.',
    'invalid_category' => 'Please choose a valid category.',
    'invalid_price'   => 'Please enter a valid starting price.',
    'invalid_photo'   => 'Photos must be JPG, PNG or WEBP images under 5MB each.',
    'too_many_photos' => 'A service can have up to 6 photos. Remove some or upload fewer.',
    'photo_rejected'  => 'One of the photos didn’t pass our safety check (no blood, violence, nudity or other disturbing content). Please choose different photos.',
    'server_error'    => 'Something went wrong saving your service. Please try again.',
];

$formError = isset($_GET['error'])
    ? ($errorMessages[$_GET['error']] ?? 'Something went wrong. Please try again.')
    : null;

// What the expert reads after adding a service, by approval status
$addedNotes = [
    'approved' => 'Your service is now live and customers can find it on Browse Services.',
    'pending'  => 'Your service is saved. Customers will see it once the Mendly team approves your account, usually within 1-2 working days.',
    'rejected' => 'Your service is saved, but it stays hidden from customers because your expert application wasn’t approved.',
];
$addedNote = $added ? $addedNotes[expertApproval($conn, $expertId)['approval_status']] : '';

// Categories for the dropdown - same query used on Browse Services
$categoryResult = mysqli_query($conn, 'SELECT category_id, category_name FROM categories ORDER BY category_name');

mysqli_close($conn);

// What the page is called in the tab, the breadcrumb and the heading
$pageName = $isEdit ? 'Edit Service' : 'Add a Service';
$intro    = $isEdit
    ? 'Update the details customers see on this listing.'
    : 'Tell customers what repair service you offer. You can add more services later from My Services.';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageName; ?> | Mendly</title>
    <meta name="description" content="<?php echo $intro; ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/add-service.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<main>

    <div class="page-head page-head-app">
        <div class="wrap">
            <nav class="breadcrumb" aria-label="Breadcrumb">
                <ol>
                    <li><a href="index.php">Home</a></li>
                    <li><a href="pages/my-services.php">My Services</a></li>
                    <li aria-current="page"><?php echo $pageName; ?></li>
                </ol>
            </nav>

            <?php if ($added): ?>
                <h1>Service Added</h1>
                <p class="page-lead"><?php echo $addedNote; ?></p>
            <?php else: ?>
                <h1><?php echo $pageName; ?></h1>
                <p class="page-lead"><?php echo $intro; ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="wrap add-service">

        <?php if ($welcome): ?>
            <div class="message">
                <?php echo icon('leaf'); ?>
                <p><strong>Welcome to Mendly!</strong> Add your first service listing so customers can find you.</p>
            </div>
        <?php endif; ?>

        <?php if ($added): ?>

            <div class="form-actions">
                <a href="pages/add-service.php" class="btn btn-main">Add Another Service</a>
                <a href="pages/my-services.php" class="btn btn-quiet">Go to My Services</a>
            </div>

        <?php else: ?>

            <?php if ($formError): ?>
                <div class="message message-error" role="alert">
                    <?php echo icon('alert-circle'); ?>
                    <p><?php echo htmlspecialchars($formError); ?></p>
                </div>
            <?php endif; ?>

            <form action="actions/save-service.php" method="post" enctype="multipart/form-data" class="service-form" novalidate>
                <?php echo csrfField(); ?>
                <input type="hidden" name="serviceId" value="<?php echo (int) $service['service_id']; ?>">

                <div class="form-fields service-words">
                    <div class="form-row">
                        <div class="form-field">
                            <label class="field-label" for="categoryId">Category</label>
                            <span class="select-wrap">
                                <select class="field" id="categoryId" name="categoryId" aria-describedby="categoryIdError">
                                    <option value="">Select a category</option>
                                    <?php while ($category = mysqli_fetch_assoc($categoryResult)): ?>
                                        <option value="<?php echo (int) $category['category_id']; ?>" <?php echo (int) $category['category_id'] === (int) $service['category_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($category['category_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </span>
                            <span class="field-error" id="categoryIdError"></span>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="title">Service Title</label>
                            <input class="field" type="text" id="title" name="title" placeholder="e.g. Luxury Bag Repair" value="<?php echo e($service['title']); ?>" aria-describedby="titleError">
                            <span class="field-error" id="titleError"></span>
                        </div>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="description">Description</label>
                        <textarea class="field" id="description" name="description" rows="6" aria-describedby="descriptionNote descriptionError"><?php echo e($service['description']); ?></textarea>
                        <span class="field-note" id="descriptionNote">Describe what this service covers</span>
                        <span class="field-error" id="descriptionError"></span>
                    </div>

                    <div class="form-row">
                        <div class="form-field">
                            <label class="field-label" for="startingPrice">Starting Price (RM)</label>
                            <input class="field" type="text" inputmode="decimal" id="startingPrice" name="startingPrice" placeholder="e.g. 80" value="<?php echo e($service['starting_price']); ?>" aria-describedby="startingPriceError">
                            <span class="field-error" id="startingPriceError"></span>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="estimatedDuration">Estimated Duration</label>
                            <input class="field" type="text" id="estimatedDuration" name="estimatedDuration" placeholder="e.g. 3-5 Days" value="<?php echo e($service['estimated_duration']); ?>" aria-describedby="estimatedDurationError">
                            <span class="field-error" id="estimatedDurationError"></span>
                        </div>
                    </div>
                </div>

                <fieldset class="service-photos">
                    <legend class="form-legend">Photos of your work <span class="field-optional">(optional, up to 6)</span></legend>

                    <?php if ($photos): ?>
                        <div class="photo-tiles cover-first">
                            <?php foreach ($photos as $photo): ?>
                                <label class="photo-tile">
                                    <img src="<?php echo e($photo['image_path']); ?>" alt="Current service photo">
                                    <span class="photo-remove">
                                        <input type="checkbox" name="removePhotos[]" value="<?php echo (int) $photo['image_id']; ?>"> Remove
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="form-field">
                        <label class="file-drop" for="servicePhotos">
                            <input type="file" id="servicePhotos" name="servicePhotos[]" accept="image/jpeg,image/png,image/webp" multiple
                                data-existing="<?php echo count($photos); ?>" aria-describedby="servicePhotosNote servicePhotosError">
                            <?php echo icon('image'); ?>
                            <strong>Click to upload images</strong>
                            <span>JPG, PNG or WEBP, up to 5MB each</span>
                        </label>
                        <span class="field-note" id="servicePhotosNote">The first photo is the cover customers see.</span>
                        <span class="field-error" id="servicePhotosError"></span>
                    </div>

                    <div class="photo-tiles <?php echo $photos ? '' : 'cover-first'; ?>" id="photoPreview"></div>
                </fieldset>

                <div class="form-actions">
                    <button type="submit" class="btn btn-main" <?php echo $isEdit ? '' : 'aria-disabled="true"'; ?>><?php echo $isEdit ? 'Save Changes' : 'Add Service'; ?></button>
                    <a href="<?php echo $isEdit ? 'pages/my-services.php' : 'index.php'; ?>" class="text-link"><?php echo $isEdit ? 'Cancel' : 'Skip for now'; ?></a>
                </div>
            </form>

        <?php endif; ?>

    </div>

</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/add-service.js'); ?>"></script>

</body>
</html>
