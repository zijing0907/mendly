<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/availability.php';   // the application, and how it stands
/** @var mysqli $conn */

// Where an expert answers what an admin asks before approving them (includes/own-application.php).
// It adds to the application that is there, and the admin decides. Later the page shows what was
// asked and sent. actions/send-details.php saves it.
$expertId    = requireRole('expert');
$currentPage = 'dashboard';

try {
    $account = accountState($conn, $expertId);
    $steps   = $account['steps'];
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    $steps = null;
}
$request = $steps ? openRequest($steps) : null;
$talk    = array_filter($steps ?? [], fn(array $step): bool => in_array($step['action'], ['asked', 'answered'], true) && $step !== $request);
if ($steps !== null && !$request && !$talk) {
    redirect('pages/dashboard.php');   // nobody has asked, or it is decided
}

// Without scripts, a form with a mistake comes back like this
$unsaved = $_SESSION['unsaved_details'] ?? null;
unset($_SESSION['unsaved_details']);
$isBack   = $unsaved && $request && $unsaved['request'] === $request['action_id'];
$mistakes = $isBack ? $unsaved['mistakes'] : [];
$photoMB  = uploadLimitMB(DETAILS_MB);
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
    <title>Your application | Mendly</title>
    <meta name="description" content="What we need before we can approve your expert profile.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'forms', 'home-shared', 'details-shared', 'request-fields', 'photo-picker', 'request-dialogs', 'expert-shared', 'add-service', 'application'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details expert-page application-page">
    <h1 tabindex="-1">Your application</h1>

    <?php if ($steps === null): ?>
        <div class="work-note">
            <h2>Your application didn’t load</h2>
            <p>Nothing is lost. Check your connection, then try again.</p>
            <div class="note-buttons">
                <a class="btn btn-main" href="pages/application.php">Try again</a>
            </div>
        </div>
    <?php elseif ($request): ?>
        <!-- When nothing could be saved. What was written is still there. -->
        <div class="save-problem" id="saveProblem" role="alert" tabindex="-1"<?php echo isset($mistakes['form']) ? '' : ' hidden'; ?>>
            <?php echo icon('alert-circle'); ?>
            <p><strong>Your details weren’t sent</strong> <span id="problemText"><?php echo e($mistakes['form'] ?? ''); ?></span></p>
        </div>

        <form class="soft-fields service-form" id="detailsForm" action="actions/send-details.php" method="POST" enctype="multipart/form-data" autocomplete="off">
            <?php echo csrfField(); ?>
            <input type="hidden" name="request" value="<?php echo $request['action_id']; ?>">
            <div>
                <h2>What we need</h2>
                <p class="asked-for"><?php echo e($request['note']); ?></p>
                <p class="photo-hint">Is it about your profile or a service? Change <a href="pages/profile.php" target="_blank">your profile</a> or <a href="pages/my-services.php" target="_blank">your services</a> first, and tell us here.</p>
            </div>

            <div class="form-field">
                <label class="field-label" for="answer">Your answer</label>
                <textarea class="field" data-counted id="answer" name="answer" rows="4" maxlength="<?php echo DETAILS_LENGTH; ?>" aria-describedby="answer_error answerLeft"><?php echo e($isBack ? $unsaved['answer'] : ''); ?></textarea>
                <p class="field-error" id="answer_error" aria-live="polite"><?php echo e($mistakes['answer'] ?? ''); ?></p>
                <p class="field-note" id="answerLeft" hidden></p>
            </div>

            <!-- The real file field covers "Add photo" (assets/js/photo-picker.js) -->
            <div class="form-field photo-picker work-photos">
                <label class="field-label" for="detailPhotos">Photos <span class="field-optional">(if they help)</span></label>
                <p class="photo-hint" id="photosHint">Only you and our team see them.</p>
                <p class="photo-count" hidden><span class="visually-hidden">Photos added: </span><span data-chosen>0</span> of <?php echo DETAILS_PHOTOS; ?></p>
                <ul class="photo-tiles" role="list">
                    <li class="photo-add">
                        <input type="file" id="detailPhotos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" data-max-photos="<?php echo DETAILS_PHOTOS; ?>" data-max-mb="<?php echo $photoMB; ?>" data-max-total="<?php echo iniBytes(ini_get('post_max_size')); ?>" aria-describedby="photosHint photoTypes photos_error">
                        <?php echo icon('image-plus'); ?>
                        <strong>Add photo</strong>
                    </li>
                </ul>
                <p class="photo-types" id="photoTypes">JPG, PNG or WebP, up to <?php echo $photoMB; ?> MB each</p>
                <p class="field-error" id="photos_error" aria-live="polite"><?php echo e($mistakes['photos'] ?? ''); ?></p>
            </div>

            <div class="service-actions">
                <a class="details-link" id="cancel" href="pages/dashboard.php"><span>Not now</span></a>
                <button type="submit" class="btn btn-main">Submit details</button>
            </div>
        </form>
    <?php else: ?>
        <?php echo accountNotice($account, false); ?>
    <?php endif; ?>

    <?php if ($talk): ?>
        <section class="application-talk" aria-labelledby="talkTitle">
            <h2 id="talkTitle"><?php echo $request ? 'Before that' : 'What you sent'; ?></h2>
            <ol role="list">
                <?php foreach ($talk as $step): ?>
                    <li>
                        <h3><?php echo $step['action'] === 'asked' ? 'We asked' : 'You answered'; ?>, <?php echo shortDay($step['time']); ?></h3>
                        <?php if ((string) $step['note'] !== ''): ?>
                            <p><?php echo e($step['note']); ?></p>
                        <?php endif; ?>
                        <?php if ($step['photos']): ?>
                            <ul role="list">
                                <?php foreach ($step['photos'] as $at => $photo): ?>
                                    <li><a href="api/application-photo.php?id=<?php echo $photo; ?>" target="_blank"><img src="api/application-photo.php?id=<?php echo $photo; ?>" alt="Open photo <?php echo $at + 1; ?>" loading="lazy"></a></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>
    <?php endif; ?>

    <?php if ($request): ?>
        <!-- Before something that was written gets lost -->
        <?php
        $leaveWords = 'Your answer hasn’t been sent.';
        include __DIR__ . '/../includes/leave-sheet.php';
        ?>
    <?php endif; ?>
</main>

<?php echo iconTemplate(['close']); ?>

<div class="toasts"><div role="status"></div></div>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<?php foreach ($request ? ['forms', 'tools', 'sheet', 'leave-guard', 'photo-picker', 'application'] : [] as $script): ?>
    <script src="<?php echo asset("assets/js/$script.js"); ?>"></script>
<?php endforeach; ?>

</body>

</html>
