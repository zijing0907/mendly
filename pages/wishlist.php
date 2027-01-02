<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/saved.php';     // the two lists
/** @var mysqli $conn */

// Saved: the services that a customer has saved, and with ?tab=experts the experts. The heart takes
// one out again without loading the page, and "Undo" puts it back (assets/js/wishlist.js, which also
// takes #saved from this page again when something has changed elsewhere).
$customerId  = requireRole('customer');
$currentPage = 'saved';
$tab         = ($_GET['tab'] ?? '') === 'experts' ? 'experts' : 'services';
$isExperts   = $tab === 'experts';

try {
    $counts = savedCounts($conn, $customerId);
    $rows   = $isExperts ? expertsSavedBy($conn, $customerId) : servicesSavedBy($conn, $customerId);
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    $rows = null;   // never an empty list, because that would say that nothing is saved
}

$isEmpty = $rows === [];
$more    = $isExperts ? ['Find experts', 'pages/experts.php'] : ['Browse services', 'pages/browse-services.php'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <!-- cover: a message at the bottom of a phone keeps clear of its home line -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Saved <?php echo $tab; ?> | Mendly</title>
    <meta name="description" content="The services and experts you’ve saved on Mendly.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'home-shared', 'details-shared', 'request-dialogs', 'expert-shared', 'my-account', 'wishlist'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details expert-page">
    <?php if ($rows === null): ?>
        <h1>Saved</h1>
        <div class="work-note">
            <h2>Your saved list didn’t load</h2>
            <p>Nothing is lost. Check your connection, then try again.</p>
            <div class="note-buttons">
                <a class="btn btn-main" href="<?php echo savedUrl($tab); ?>">Try again</a>
            </div>
        </div>
    <?php else: ?>
        <div class="saved" id="saved" data-what="<?php echo $isExperts ? 'expert' : 'service'; ?>">
            <h1 tabindex="-1">Saved</h1>
            <a class="details-link saved-more" href="<?php echo $more[1]; ?>"<?php echo $isEmpty ? ' hidden' : ''; ?>><span><?php echo $more[0]; ?></span></a>

            <nav class="tabs account-tabs" aria-label="What you’ve saved">
                <?php foreach (['services' => 'Services', 'experts' => 'Experts'] as $name => $label): ?>
                    <a href="<?php echo savedUrl($name); ?>"<?php echo $name === $tab ? ' aria-current="page"' : ''; ?>><?php echo $label; ?> <span data-count="<?php echo $name; ?>"><?php echo $name === $tab ? count($rows) : $counts[$name]; ?></span></a>
                <?php endforeach; ?>
            </nav>

            <ul class="saved-list<?php echo $isExperts ? ' saved-experts' : ''; ?>" role="list"<?php echo $isEmpty ? ' hidden' : ''; ?>>
                <?php foreach ($rows as $number => $row): ?>
                    <?php [$top, $below] = $row['terms'] + ['', '']; ?>
                    <li class="saved-item<?php echo $row['isDimmed'] ? ' is-gone' : ''; ?>" data-id="<?php echo $row['id']; ?>" data-saved="<?php echo $row['saved']; ?>" data-name="<?php echo e($row['name']); ?>">
                        <?php
                        $photo = $row['photo'] === null
                            ? '<span class="saved-none">' . ($row['link'] === '' ? icon('user') : e(nameInitials($row['name']))) . '</span>'
                            : '<img src="' . e($row['photo']) . '" alt="" width="464" height="322"' . ($number < 3 ? '' : ' loading="lazy"') . '>';
                        ?>
                        <?php if ($row['link'] === ''): ?>
                            <div class="saved-photo"><?php echo $photo; ?></div>
                            <h2><?php echo e($row['title']); ?></h2>
                        <?php else: // the link of the title says where both lead ?>
                            <a class="saved-photo" href="<?php echo e($row['link']); ?>" tabindex="-1" aria-hidden="true"><?php echo $photo; ?></a>
                            <h2><a href="<?php echo e($row['link']); ?>"><?php echo e($row['title']); ?></a></h2>
                        <?php endif; ?>
                        <?php if ($row['line'] !== ''): ?>
                            <p class="saved-line"><?php echo e($row['line']); ?></p>
                        <?php endif; ?>
                        <?php if ($row['notice'] !== ''): ?>
                            <p class="saved-terms saved-notice"><?php echo e($row['notice']); ?></p>
                        <?php elseif ($top !== '' || $below !== ''): ?>
                            <p class="saved-terms"><?php if ($top !== ''): ?><b><?php echo e($top); ?></b><?php endif; ?><?php if ($top !== '' && $below !== ''): ?><i>, </i><?php endif; ?><?php if ($below !== ''): ?><span><?php echo e($below); ?></span><?php endif; ?></p>
                        <?php endif; ?>
                        <?php if ($row['reviews']): ?>
                            <p class="saved-rating"><?php echo icon('star', 'icon-fill'); ?> <span class="visually-hidden">Rated </span><b><?php echo number_format((float) $row['stars'], 1); ?></b><span class="visually-hidden"> out of 5</span> (<?php echo number_format($row['reviews']); ?><span class="visually-hidden"><?php echo $row['reviews'] === 1 ? ' review' : ' reviews'; ?></span>)</p>
                        <?php elseif ($row['reviews'] === 0): ?>
                            <p class="saved-rating">No reviews yet</p>
                        <?php endif; ?>
                        <a class="btn btn-quiet" href="<?php echo e($row['button'][1]); ?>"><span><?php echo e($row['button'][0]); ?><span class="visually-hidden">: <?php echo e($row['title']); ?></span></span></a>
                        <button type="button" class="saved-heart" aria-label="Remove <?php echo e($row['title']); ?> from Saved"><?php echo icon('heart', 'icon-fill'); ?></button>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="work-note"<?php echo $isEmpty ? '' : ' hidden'; ?>>
                <h2 tabindex="-1"><?php echo $isExperts ? 'No saved experts yet' : 'Nothing saved yet'; ?></h2>
                <p><?php echo $isExperts ? 'Tap the heart on an expert to find them here again.' : 'Tap the heart on a service and it’ll be here when you need it.'; ?></p>
                <div class="note-buttons">
                    <a class="btn btn-main" href="<?php echo $more[1]; ?>"><?php echo $more[0]; ?></a>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<div class="toasts"><div role="status"></div></div>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<script src="<?php echo asset('assets/js/tools.js'); ?>"></script>
<script src="<?php echo asset('assets/js/wishlist.js'); ?>"></script>

</body>

</html>
