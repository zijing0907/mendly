<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), csrfToken()
require_once __DIR__ . '/../includes/db.php';
/** @var mysqli $conn */
$currentPage = 'about';

// What customers can find now, as on Find experts and Browse Services: approved experts with a
// service, and the active services of approved experts
$countStmt = prepareOrFail(
    $conn,
    "SELECT (SELECT COUNT(*)
             FROM experts e
             WHERE e.approval_status = 'approved'
               AND EXISTS (SELECT 1 FROM services s WHERE s.expert_id = e.expert_id AND s.status = 'active')) AS experts,
            (SELECT COUNT(*)
             FROM services s
             INNER JOIN experts e ON s.expert_id = e.expert_id
             WHERE s.status = 'active' AND e.approval_status = 'approved') AS services"
);
mysqli_stmt_execute($countStmt);
$counts = mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt));
mysqli_stmt_close($countStmt);

// How many, where the link leads, and what they are called: one, several, none
$figures = [
    [(int) $counts['experts'], 'pages/experts.php', 'Repair expert', 'Repair experts', 'No repair experts yet'],
    [(int) $counts['services'], 'pages/browse-services.php', 'Service', 'Services', 'No services yet'],
];

// The album, the first one on top: the file, its size, what it shows, and the words below it
$prints = [
    ['book-spine', 940, 568, 'Gloved hands sewing the worn spine of an old leather book', 'A new spine for an old book'],
    ['kebaya', 940, 568, 'Embroidered blouses on a rail, mended with patches and small stitches', 'A family kebaya for Raya'],
    ['leather-bag', 849, 513, 'Two hands sewing the edge of a brown leather bag', 'A favourite bag, restitched'],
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
    <title>About Us | Mendly</title>
    <meta name="description" content="Mendly helps you find local repair experts in Malaysia for the things you’d rather keep.">
    <!-- Fetch the fonts early so the headline doesn't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'home-shared', 'about'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="about">

    <section class="about-row about-hero">
        <div class="about-intro">
            <h1>
                Some things are<br>
                worth <span class="mended">mending.<svg viewBox="0 0 300 20" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M1 17C60 5 110 4 150 7s90 9 149 1"/></svg></span>
            </h1>
            <p>Mendly helps you find local repair experts in Malaysia for the things you’d rather keep.</p>
            <div class="about-actions">
                <a href="pages/experts.php" class="btn btn-main">Find experts</a>
                <a href="pages/about.php#our-story" class="about-link">Our story</a>
            </div>
        </div>

        <div class="about-photo">
            <!-- The stitches show on the right and below -->
            <svg aria-hidden="true" focusable="false"><rect width="100%" height="100%" rx="21"/></svg>
            <img
                src="assets/images/about/teddy-repair.webp"
                srcset="assets/images/about/teddy-repair-720.webp 720w, assets/images/about/teddy-repair.webp 1320w"
                sizes="(max-width: 700px) calc(100vw - 48px), (max-width: 1440px) 46vw, 660px"
                alt="A woman with glasses sewing the ear of a teddy bear back on, at a table beside a window"
                width="1320"
                height="949"
                fetchpriority="high"
            >
        </div>
    </section>

    <section class="about-row about-story" id="our-story" tabindex="-1" aria-labelledby="storyTitle">
        <div class="story-words">
            <h2 id="storyTitle">Our story</h2>
            <p>It’s easy to buy a new teddy bear. But who can sew the ear back on the one you’ve had since you were five?</p>
            <p>We built Mendly to help you find that person. You can see how a tailor mends a family kebaya or ask a bookbinder to save the handwritten notes in a favourite cookbook.</p>

            <ul class="story-figures" role="list">
                <?php foreach ($figures as [$number, $link, $one, $several, $none]): ?>
                    <li>
                        <a href="<?php echo $link; ?>"><?php if ($number): ?><strong><?php echo $number; ?></strong> <?php endif; ?><span><?php echo $number === 0 ? $none : ($number === 1 ? $one : $several); ?></span></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <!-- Three prints on one pile. The arrows, the arrow keys and a swipe go on (assets/js/about.js). -->
        <div class="album" id="album" role="group" aria-roledescription="carousel" aria-label="Repairs in photos">
            <div class="album-prints">
                <?php foreach ($prints as $number => [$file, $width, $height, $shows, $caption]): ?>
                    <figure class="print" data-place="<?php echo $number + 1; ?>"<?php echo $number ? ' aria-hidden="true"' : ''; ?>>
                        <img src="assets/images/about/<?php echo $file; ?>.webp" alt="<?php echo $shows; ?>" width="<?php echo $width; ?>" height="<?php echo $height; ?>" loading="lazy" draggable="false">
                        <figcaption><?php echo $caption; ?></figcaption>
                    </figure>
                <?php endforeach; ?>
                <span class="tape" aria-hidden="true"></span>
            </div>
            <div class="album-buttons" hidden>
                <button type="button" aria-label="Previous photo"><?php echo icon('arrow-left'); ?></button>
                <p role="status"><span>1 of <?php echo count($prints); ?></span><span class="visually-hidden"></span></p>
                <button type="button" aria-label="Next photo"><?php echo icon('arrow-right'); ?></button>
            </div>
        </div>
    </section>

    <section class="about-promises">
        <div class="about-row">
            <h2>What you <span>can count on</span></h2>
            <ul role="list">
                <li>
                    <h3>Expert approval</h3>
                    <p>We review every application before an expert can list their services.</p>
                </li>
                <li>
                    <h3>Upfront quotes</h3>
                    <p>You and your expert agree on the price before the repair begins.</p>
                </li>
                <li>
                    <h3>Customer reviews</h3>
                    <p>Only customers with a completed repair can leave a review.</p>
                </li>
            </ul>
        </div>
    </section>

    <?php if (!isset($_SESSION['user_id'])): ?>
        <section class="about-row repairer">
            <svg viewBox="0 0 92 78" aria-hidden="true" focusable="false">
                <path d="M21 8l1.4 5.6M10 15.6l6 4.4M6.4 27h8.2"/>
                <g transform="rotate(16 37.3 37.3)">
                    <path class="spool-core" d="M22.3 16h30v43h-30z"/>
                    <rect class="spool-wool" x="20.6" y="20.5" width="33.4" height="33.6" rx="3"/>
                    <path d="M20.6 28.5l33.4-6M20.6 33.5l33.4-6M20.6 38.5l33.4-6M20.6 43.5l33.4-6M20.6 48.5l33.4-6M22 53.3l32-5.8"/>
                    <rect class="spool-end" x="16.8" y="10.2" width="41" height="6.8" rx="3.4"/>
                    <rect class="spool-end" x="16.8" y="57.6" width="41" height="6.8" rx="3.4"/>
                </g>
                <path d="M78 20.5c-1.5-3.8-7.5-3.6-8.2.3-.6 3.6 4.2 5.6 6.7 2.6"/>
                <path class="needle" d="M60 53L76.8 15.3a3.9 3.9 0 0 1 7.2 3.1zM79 20.3l2.5-5.3"/>
                <path d="M46.5 51c5.5 1 9.5 5 10.5 10s5 7 9.5 6.5c5.5-1 6-10.5 12.5-11 5 0 8 4.5 6.5 8.5-2 5.5-11.5 7.8-18.5 7.3s-10-4.3-9.5-10.3c.5-4.5 1.5-6.5 2.5-9"/>
            </svg>
            <h2>Are you a repairer?</h2>
            <p>Show your work to people who need your skills.</p>
            <a href="pages/register-expert.php" class="btn btn-main">Become an expert</a>
        </section>
    <?php endif; ?>
</main>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<script src="<?php echo asset('assets/js/about.js'); ?>"></script>
</body>

</html>
