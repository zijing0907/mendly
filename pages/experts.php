<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
$pageTitle   = "Meet Our Experts";
$currentPage = 'experts';

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/browse.php';    // reviewCount()

// Category tab currently selected (?category=...), defaulting to 'all'
$selectedCategory = $_GET['category'] ?? 'all';

// The three groups shown on the home page; categories.category_group
// stores which group each repair category belongs to.
$categories = [
    'all'      => 'All',
    'textiles' => 'Textiles & Apparel',
    'toys'     => 'Toys & Memorabilia',
    'leather'  => 'Leather & Accessories'
];

if (!isset($categories[$selectedCategory])) {
    $selectedCategory = 'all';
}

// An expert's specialisation is whatever categories their active services
// are listed under, so it can never drift out of sync with what they offer.
$sql = "SELECT
            e.expert_id,
            e.full_name,
            e.business_name,
            e.experience,
            e.years_experience,
            e.completed_repairs,
            e.bio,
            e.description,
            e.photo_path,
            e.photo_path_mime,
            e.avatar,
            e.avatar_mime,
            e.verified,
            GROUP_CONCAT(DISTINCT c.category_name ORDER BY c.category_name SEPARATOR ', ') AS specialisation,
            GROUP_CONCAT(DISTINCT c.category_group) AS category_groups,
            MAX(rated.average_rating) AS average_rating,
            MAX(rated.total_reviews) AS total_reviews,
            -- A photo of their work, for experts without a profile photo:
            -- the cover image of their first active service
            (SELECT COALESCE(
                        (SELECT si.image_path FROM service_images si
                         WHERE si.service_id = s2.service_id ORDER BY si.display_order LIMIT 1),
                        c2.image_path)
             FROM services s2
             INNER JOIN categories c2 ON c2.category_id = s2.category_id
             WHERE s2.expert_id = e.expert_id AND s2.status = 'active'
             ORDER BY s2.service_id LIMIT 1) AS work_photo
        FROM experts e
        LEFT JOIN services s   ON s.expert_id = e.expert_id AND s.status = 'active'
        LEFT JOIN categories c ON c.category_id = s.category_id
        LEFT JOIN (
            SELECT theirs.expert_id, AVG(r.rating) AS average_rating, COUNT(*) AS total_reviews
            FROM reviews r
            INNER JOIN repair_requests rq ON rq.request_id = r.request_id
            INNER JOIN services theirs ON theirs.service_id = rq.service_id
            WHERE r.hidden_at IS NULL
            GROUP BY theirs.expert_id
        ) rated ON rated.expert_id = e.expert_id
        WHERE e.approval_status = 'approved'   -- new experts appear once an admin approves them
        GROUP BY e.expert_id
        ORDER BY e.expert_id DESC";

$result  = mysqli_query($conn, $sql);
$experts = [];

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $groups = $row['category_groups'] ? explode(',', $row['category_groups']) : [];

        if ($selectedCategory === 'all' || in_array($selectedCategory, $groups, true)) {
            $experts[] = $row;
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
    <title><?php echo $pageTitle; ?> | Mendly</title>
    <meta name="description" content="Connect with master craftspeople dedicated to restoring your cherished possessions.">
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/experts.css'); ?>">
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <main>

        <!-- Page title, with the category tabs along the bottom of the band -->
        <div class="page-head page-head-ink page-head-split experts-head">
            <div class="wrap">
                <h1>Meet Our Experts</h1>
                <p class="page-lead">Connect with master craftspeople dedicated to restoring your cherished possessions.</p>

                <nav class="tabs tabs-light" aria-label="Expert categories">
                    <?php foreach ($categories as $key => $label): ?>
                        <a
                            href="pages/experts.php?category=<?php echo $key; ?>"
                            <?php echo ($selectedCategory === $key) ? 'class="active" aria-current="page"' : ''; ?>>
                            <?php echo htmlspecialchars($label); ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </div>
        </div>

        <!-- One expert to a row: a photo of the work, and who does it -->
        <div class="wrap experts-list">
            <?php foreach ($experts as $number => $expert):
                // Business photo, then personal photo, then a photo of their
                // work; experts with none of those get their initials
                $photo = imageDataUri($expert['photo_path'], $expert['photo_path_mime'])
                    ?? imageDataUri($expert['avatar'], $expert['avatar_mime'])
                    ?? $expert['work_photo'];
                $years = (int) ($expert['years_experience'] ?? 0);
            ?>
                <article class="expert-card">
                    <div class="expert-photo">
                        <?php if ($photo): ?>
                            <img
                                src="<?php echo e($photo); ?>"
                                alt="<?php echo e($expert['business_name']); ?>"
                                width="1600" height="893"
                                <?php echo $number > 1 ? 'loading="lazy"' : ''; ?>>
                        <?php else: ?>
                            <span aria-hidden="true"><?php echo e(nameInitials($expert['full_name'])); ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="expert-label sewn">
                        <div class="expert-who">
                            <h2><?php echo htmlspecialchars($expert['business_name'] ?: $expert['full_name']); ?></h2>
                            <div class="expert-by">
                                <p>By <?php echo htmlspecialchars($expert['full_name']); ?></p>
                                <?php if (!empty($expert['verified'])): ?>
                                    <p class="with-icon verified"><?php echo icon('check-circle'); ?> Verified</p>
                                <?php endif; ?>
                                <?php if ($expert['total_reviews']): ?>
                                    <p class="with-icon"><?php echo icon('star', 'icon-fill'); ?> <span><strong><?php echo number_format((float) $expert['average_rating'], 1); ?></strong><span class="visually-hidden"> out of 5</span> (<?php echo reviewCount((int) $expert['total_reviews']); ?>)</span></p>
                                <?php else: ?>
                                    <p>No reviews yet</p>
                                <?php endif; ?>
                            </div>
                            <p class="expert-bio">
                                <?php
                                $bioText = $expert['bio'] ?: ($expert['description'] ?: 'No bio provided yet.');
                                // Trim long bios to 120 characters
                                echo htmlspecialchars(mb_strimwidth($bioText, 0, 120, '...'));
                                ?>
                            </p>
                            <?php if (!empty($expert['specialisation'])): ?>
                                <p class="specialisation"><?php echo e($expert['specialisation']); ?></p>
                            <?php endif; ?>
                        </div>

                        <dl class="expert-figures">
                            <div>
                                <dt>Years Experience</dt>
                                <dd class="figure"><?php echo $years > 0 ? $years : e($expert['experience']); ?></dd>
                            </div>
                            <div>
                                <dt>Repairs Completed</dt>
                                <dd class="figure"><?php echo (int)($expert['completed_repairs'] ?? 0); ?></dd>
                            </div>
                        </dl>

                        <div class="expert-links">
                            <a href="pages/browse-services.php?expert=<?php echo $expert['expert_id']; ?>" class="btn btn-quiet">
                                View Expert’s Services<span class="visually-hidden">: <?php echo e($expert['business_name'] ?: $expert['full_name']); ?></span>
                            </a>
                            <?php if ($expert['total_reviews']): ?>
                                <a href="pages/expert-review.php?expert_id=<?php echo $expert['expert_id']; ?>" class="text-link">
                                    Read reviews<span class="visually-hidden"> of <?php echo e($expert['business_name'] ?: $expert['full_name']); ?></span>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>

            <?php if (!$experts): ?>
                <div class="empty-note">
                    <h2>No experts found in this category.</h2>
                    <p>Try switching to another category to view our artisans.</p>
                </div>
            <?php endif; ?>
        </div>

    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

</body>

</html>
