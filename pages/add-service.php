<?php
require_once __DIR__ . '/../includes/helpers.php';    // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/services.php';   // what an expert offers, and what the form takes
/** @var mysqli $conn */

// One form for a new service and for changing one (?id=). Beside it, or in a sheet on a phone, is
// what customers will see. actions/save-service.php saves it, and assets/js/add-service.js makes
// sure that nothing gets lost on the way.
$expertId    = requireRole('expert');
$currentPage = 'my_services';
$serviceId   = (int) ($_GET['id'] ?? 0);
$isNew       = $serviceId === 0;

try {
    $service = $isNew ? [] : ownService($conn, $expertId, $serviceId);
} catch (Refusal) {
    redirect('pages/my-services.php?msg=not_found');
}
$photos     = $isNew ? [] : photosOf($conn, $serviceId);
$categories = allRows($conn, 'SELECT category_id, category_name, image_path FROM categories ORDER BY category_name');
$expert     = allRows($conn, 'SELECT full_name, city, state, approval_status FROM experts WHERE expert_id = ?', [$expertId])[0];
$isShown    = !$isNew && $service['status'] === 'active' && $expert['approval_status'] === 'approved';

// Without scripts, a form with a mistake comes back like this
$unsaved = $_SESSION['unsaved_service'] ?? null;
unset($_SESSION['unsaved_service']);
$isBack   = $unsaved && $unsaved['service_id'] === $serviceId;
$mistakes = $isBack ? $unsaved['mistakes'] : [];
$values   = array_map('strval', ($isBack ? $unsaved['words'] : []) + $service)
    + array_fill_keys(['title', 'category_id', 'description', 'starting_price', 'estimated_duration'], '');
$price    = preg_replace('/\.00$/', '', $values['starting_price']);
$price    = $price === '0' ? '' : $price;
$duration = durationText($values['estimated_duration']);
$times    = in_array($duration, ['', ...SERVICE_TIMES], true) ? SERVICE_TIMES : [$duration, ...SERVICE_TIMES];

$mistake = fn(string $field): string => '<p class="field-error" id="' . $field . '_error">' . e($mistakes[$field] ?? '') . '</p>';

// How customers see it, which the script keeps up to date. An older service without a photo of its
// own has the one of its category.
$cover   = $isNew ? '' : servicePhoto(reset($photos) ?: null, array_column($categories, 'image_path', 'category_id')[$service['category_id']] ?? null, $service['title']);
$preview = '<div class="preview" data-preview' . ($photos ? '' : ' data-photo="' . e($cover) . '"') . '>
    <div class="preview-photo">' . icon('image') . ($cover !== '' ? '<img src="' . e($cover) . '" alt="">' : '') . '</div>
    <h3' . ($values['title'] === '' ? ' class="is-empty">Service name' : '>' . e($values['title'])) . '</h3>
    <p>' . e(implode(', ', array_filter([$expert['full_name'], $expert['city'] ?: $expert['state']]))) . '</p>
    <p class="preview-terms' . ($price === '' ? ' is-empty">Price and time' : '">' . e(serviceTerms((float) $values['starting_price'], $duration))) . '</p>
</div>';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <!-- cover: a sheet at the bottom of a phone reaches around its home line -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?php echo $isNew ? 'Add a service' : 'Edit service'; ?> | Mendly</title>
    <meta name="description" content="A repair you offer on Mendly.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'forms', 'home-shared', 'details-shared', 'request-fields', 'photo-picker', 'request-dialogs', 'expert-shared', 'add-service'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details expert-page">
    <h1><?php echo $isNew ? 'Add a service' : 'Edit service'; ?></h1>

    <!-- When nothing could be saved. What was typed is still there. -->
    <div class="save-problem" id="saveProblem" role="alert" tabindex="-1"<?php echo isset($mistakes['form']) ? '' : ' hidden'; ?>>
        <?php echo icon('alert-circle'); ?>
        <p><strong><?php echo $isNew ? 'Your service wasn’t added' : 'Your changes weren’t saved'; ?></strong> <span id="problemText"><?php echo e($mistakes['form'] ?? ''); ?></span></p>
    </div>

    <div class="service-columns">
        <form class="soft-fields service-form" id="serviceForm" action="actions/save-service.php" method="POST" enctype="multipart/form-data" autocomplete="off">
            <?php echo csrfField(); ?>
            <input type="hidden" name="serviceId" value="<?php echo $serviceId; ?>">
            <!-- The same form twice is one service, never two -->
            <input type="hidden" name="send_key" value="<?php echo bin2hex(random_bytes(16)); ?>">
            <?php foreach (array_keys($photos) as $number): // only what is taken out of these will go ?>
                <input type="hidden" name="known[]" value="<?php echo $number; ?>">
            <?php endforeach; ?>

            <div class="form-field">
                <label class="field-label" for="title">Service name</label>
                <input type="text" class="field" id="title" name="title" value="<?php echo e($values['title']); ?>" maxlength="<?php echo SERVICE_LENGTHS['title']; ?>" aria-describedby="title_error" required>
                <?php echo $mistake('title'); ?>
            </div>

            <div class="form-field">
                <label class="field-label" for="categoryId">Category</label>
                <span class="select-wrap">
                    <select class="field" id="categoryId" name="categoryId" aria-describedby="categoryId_error" required>
                        <option value="">Choose a category</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?php echo $category['category_id']; ?>"<?php echo (string) $category['category_id'] === $values['category_id'] ? ' selected' : ''; ?>><?php echo e($category['category_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </span>
                <?php echo $mistake('categoryId'); ?>
            </div>

            <div class="form-field">
                <label class="field-label" for="description">What’s included</label>
                <textarea class="field" id="description" name="description" rows="2" maxlength="<?php echo SERVICE_LENGTHS['description']; ?>" aria-describedby="description_error descriptionLeft" required><?php echo e($values['description']); ?></textarea>
                <?php echo $mistake('description'); ?>
                <p class="field-note" id="descriptionLeft" hidden></p>
            </div>

            <div class="price-and-time">
                <div class="form-field">
                    <label class="field-label" for="startingPrice">Price from</label>
                    <label class="field amount-field"><span>RM</span> <input type="text" id="startingPrice" name="startingPrice" value="<?php echo e($price); ?>" inputmode="decimal" maxlength="12" aria-describedby="startingPrice_error<?php echo $isNew ? '' : ' priceNote'; ?>" required></label>
                    <?php echo $mistake('startingPrice'); ?>
                </div>
                <div class="form-field">
                    <label class="field-label" for="estimatedDuration">Time needed</label>
                    <span class="select-wrap">
                        <select class="field" id="estimatedDuration" name="estimatedDuration" aria-describedby="estimatedDuration_error" required>
                            <option value="">Choose a time</option>
                            <?php foreach ($times as $time): ?>
                                <option<?php echo $time === $duration ? ' selected' : ''; ?>><?php echo e($time); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </span>
                    <?php echo $mistake('estimatedDuration'); ?>
                </div>
                <?php if (!$isNew): ?>
                    <p class="price-note" id="priceNote">Quotes you’ve sent keep their old price.</p>
                <?php endif; ?>
            </div>

            <!-- Each photo is uploaded as soon as it is chosen (assets/js/service-photos.js).
                 Without scripts they come with the form. -->
            <div class="form-field work-photos">
                <label class="field-label" id="photosLabel" for="servicePhotos">Photos of your work</label>
                <p class="photo-hint" id="photosHint">Add 1 to <?php echo SERVICE_PHOTOS; ?>. Customers see the cover first.</p>
                <ul class="photo-tiles" role="list">
                    <?php foreach ($photos as $number => $file): ?>
                        <li data-photo="<?php echo $number; ?>">
                            <img src="<?php echo e((string) fittingPhoto($file, $service['title'])); ?>" alt="">
                            <noscript><label class="photo-keep"><input type="checkbox" name="photos[]" value="<?php echo $number; ?>" checked> Keep</label></noscript>
                        </li>
                    <?php endforeach; ?>
                    <li class="photo-add">
                        <?php echo icon('image-plus'); ?>
                        <strong id="addPhoto">Add photo</strong>
                        <input type="file" id="servicePhotos" name="servicePhotos[]" accept="image/jpeg,image/png,image/webp" multiple data-most="<?php echo SERVICE_PHOTOS; ?>" data-max="<?php echo SERVICE_MB; ?>" data-takes="<?php echo uploadLimitMB(SERVICE_MB); ?>" aria-labelledby="addPhoto photosLabel" aria-describedby="photosHint photos_error"<?php echo $isNew ? ' required' : ''; ?>>
                    </li>
                </ul>
                <p class="photo-news" id="photoNews" role="status"></p>
                <?php echo $mistake('photos'); ?>
            </div>

            <div class="service-actions">
                <button type="button" class="details-link" id="checkLooks" aria-haspopup="dialog"><span>Check how it looks</span></button>
                <a class="details-link" id="cancel" href="pages/my-services.php"><span>Cancel</span></a>
                <button type="submit" class="btn btn-main" data-busy="<?php echo $isNew ? 'Adding…' : 'Saving…'; ?>"><?php echo $isNew ? 'Add service' : 'Save changes'; ?></button>
            </div>
        </form>

        <aside class="preview-side" aria-labelledby="previewTitle">
            <h2 id="previewTitle">What customers see</h2>
            <?php echo $preview; ?>
            <p>You set the final price in your quote.</p>
        </aside>
    </div>

    <!-- 1. The same on a smaller screen -->
    <dialog class="sheet work-sheet" id="previewSheet" aria-labelledby="previewSheetTitle">
        <div class="sheet-head">
            <h2 id="previewSheetTitle">What customers see</h2>
            <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
        </div>
        <div class="sheet-body">
            <?php echo $preview; ?>
            <div class="sheet-actions">
                <button type="button" class="btn btn-quiet" data-close>Back to editing</button>
            </div>
        </div>
    </dialog>

    <!-- 2. Before something that was typed gets lost -->
    <dialog class="sheet work-sheet" id="leaveSheet" aria-labelledby="leaveTitle" aria-describedby="leaveText">
        <div class="sheet-head">
            <h2 id="leaveTitle">Leave without saving?</h2>
            <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
        </div>
        <div class="sheet-body">
            <p id="leaveText"><?php echo $isNew ? 'This service won’t be added.' : ($isShown ? 'Customers will still see the old version.' : 'Your changes will be lost.'); ?></p>
            <div class="sheet-actions">
                <button type="button" class="btn btn-main" data-close>Keep editing</button>
                <button type="button" class="btn btn-quiet" id="leaveNow">Leave without saving</button>
            </div>
        </div>
    </dialog>
</main>

<?php echo iconTemplate(['close', 'image-off']); ?>

<div class="toasts"><div role="status"></div></div>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/tools.js'); ?>"></script>
<script src="<?php echo asset('assets/js/sheet.js'); ?>"></script>
<script src="<?php echo asset('assets/js/service-photos.js'); ?>"></script>
<script src="<?php echo asset('assets/js/add-service.js'); ?>"></script>

</body>

</html>
