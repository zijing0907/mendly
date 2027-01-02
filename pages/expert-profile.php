<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), currentRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/expert-profile.php';
/** @var mysqli $conn */

// The public profile of an expert, ?id=4: who they are, what they repair and for how much, what
// they have repaired, and what customers say. from=7 is for somebody who comes from that
// service. Customers can save the expert, ask for a repair or write to them. Visitors log in
// first and then go on with it (includes/auth.php). The links also work without scripts.
$expertId = is_numeric($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
if ($expertId < 1) {
    redirect('pages/experts.php');
}
$currentPage = 'find-experts';
$role        = currentRole();
$failed      = false;

try {
    $profile = expertProfile($conn, $expertId);
    $isSaved = in_array($expertId, savedExperts($conn), true);
    $message = $profile && $role === 'customer' ? conversationWith($conn, (int) $_SESSION['user_id'], $profile) : null;
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    $profile = null;
    $failed  = true;
}

// What they wanted before the login: somebody is saved now, or a service has to be chosen. And
// why a request couldn't go on (pages/submit-request.php). Each of them once.
$justSaved = $_SESSION['saved_expert'] ?? null;
$asks      = ($_SESSION['ask_expert'] ?? 0) === $expertId;
$notice    = $_SESSION['profile_notice'] ?? '';
unset($_SESSION['saved_expert'], $_SESSION['ask_expert'], $_SESSION['profile_notice']);

if ($profile) {
    ['expert' => $expert, 'first' => $first, 'services' => $services, 'rating' => $rating, 'reviews' => $reviews, 'work' => $work, 'isOpen' => $isOpen] = $profile;
    $name   = $expert['full_name'];
    $place  = placeName($expert);
    $years  = yearsOfWork($expert);
    $isOwn  = $role === 'expert' && $expertId === $_SESSION['user_id'];
    $from   = is_numeric($_GET['from'] ?? null) && in_array((int) $_GET['from'], array_column($services, 'service_id'), true) ? (int) $_GET['from'] : 0;
    $here   = profileUrl($expertId, $from);
    $toAll  = "pages/expert-review.php?expert_id=$expertId";
    $number = reviewCount($rating['count']);
    $saved  = savedAt($_SERVER['HTTP_REFERER'] ?? '');
    $back   = match (true) {
        $from > 0     => ['Back to service', "pages/service-details.php?id=$from"],
        $isOwn        => ['Back to my services', 'pages/my-services.php'],
        $saved !== '' => ['Back to saved', $saved],
        default       => ['Back to experts', expertsUrl(choicesAt($_SERVER['HTTP_REFERER'] ?? ''))],
    };

    // Where "Request a repair" and "Message" lead, and the dialog that they open instead where
    // there are scripts: to choose a service, or to log in
    $chooses = fn(string $what): bool => count($services) > 1 && ($what === 'request' || $message === '');
    $leads   = function (string $what) use ($chooses, $role, $services, $expertId, $here, $message): string {
        $address = match (true) {
            $chooses($what)      => "$here#services",
            $role === 'guest'    => $what === 'request' ? "pages/login.php?service={$services[0]['service_id']}&then=book" : "pages/login.php?expert=$expertId&then=message",
            $what === 'request'  => "pages/submit-request.php?service={$services[0]['service_id']}&from=expert",
            default              => (string) $message,
        };
        $opens = $chooses($what) ? 'chooseSheet' : ($role === 'guest' ? ($what === 'request' ? 'loginRequest' : 'loginMessage') : '');
        return 'href="' . e($address) . '"' . ($opens === '' ? '' : " data-opens=\"$opens\" data-for=\"$what\" aria-haspopup=\"dialog\"");
    };
    $canRequest = $role !== 'expert' && $isOpen;
    $canMessage = $role === 'guest' ? (bool) $services : $message !== null;
    $photo      = $profile['photo'];
} else {
    http_response_code($failed ? 500 : 404);
}

// The star and the average, and how many reviews it comes from
$score = fn(string $class): string => '<a href="' . $toAll . '" class="' . $class . '">' . icon('star', 'icon-fill') . ' <span class="visually-hidden">Rated </span><b>'
    . number_format($rating['average'], 1) . '</b><span class="visually-hidden"> out of 5</span> <u>(' . $number . ')</u></a>';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <!-- cover: the bar at the bottom of a phone reaches around its home line -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?php echo $profile ? e(implode(', ', array_filter([$name, lcfirst($profile['craft'])]))) : 'Expert profile'; ?> | Mendly</title>
    <?php if ($profile): ?>
        <meta name="description" content="<?php echo e(mb_strimwidth(trim("$name on Mendly" . ($place !== '' ? " in $place" : '') . '. ' . $expert['description']), 0, 160, '…')); ?>">
    <?php endif; ?>
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'home-shared', 'details-shared', 'request-dialogs', 'lightbox', 'reviews', 'experts', 'choose-service', 'expert-profile'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<?php if (!$profile): ?>
    <main id="main-content" class="details profile">
        <a href="<?php echo e(expertsUrl(choicesAt($_SERVER['HTTP_REFERER'] ?? ''))); ?>" class="details-link" id="backToExperts"><?php echo icon('arrow-left'); ?> <span>Back to experts</span></a>
        <div class="experts-note profile-gone">
            <?php if ($failed): ?>
                <h1>We couldn’t load this profile</h1>
                <p>Check your connection, then try again.</p>
                <a class="btn btn-main" href="<?php echo e(profileUrl($expertId)); ?>">Try again</a>
            <?php else: ?>
                <h1>This profile isn’t available</h1>
                <p>The expert may not be on Mendly any more.</p>
                <a class="btn btn-main" href="pages/experts.php">Find experts</a>
            <?php endif; ?>
        </div>
    </main>
<?php else: ?>

<main id="main-content" class="details profile" data-expert="<?php echo $expertId; ?>" data-name="<?php echo e($name); ?>"<?php echo $role === 'guest' ? ' data-guest' : ''; ?><?php echo $asks && $message === '' ? ' data-asks' : ''; ?><?php echo ($justSaved['id'] ?? 0) === $expertId ? ' data-saved="' . e(json_encode($justSaved)) . '"' : ''; ?>>
    <a href="<?php echo e($back[1]); ?>" class="details-link"<?php echo $back[0] === 'Back to experts' ? ' id="backToExperts"' : ''; ?>><?php echo icon('arrow-left'); ?> <span><?php echo e($back[0]); ?></span></a>
    <?php if ($notice !== ''): ?>
        <p class="message message-error" role="status"><?php echo e($notice); ?></p>
    <?php endif; ?>

    <!-- The photo on the left, who it is on the right. On a phone one is below the other, and
         the buttons are a bar at the bottom of the window. -->
    <div class="profile-top">
        <div class="profile-photo<?php echo $photo ? '' : ' no-photo'; ?>">
            <?php if ($photo): ?>
                <img src="<?php echo e($photo); ?>" alt="<?php echo str_starts_with($photo, 'api/') ? e($name) : ''; ?>" fetchpriority="high">
            <?php else: ?>
                <span aria-hidden="true"><?php echo e(nameInitials($name)); ?></span>
            <?php endif; ?>
        </div>

        <div class="profile-info">
            <div class="profile-name">
                <div>
                    <h1><?php echo e($name); ?></h1>
                    <?php if ($expert['verified']): ?>
                        <button type="button" class="profile-verified" data-opens="verifiedSheet" aria-haspopup="dialog"><?php echo icon('badge-check'); ?> <span>Verified expert</span> <?php echo icon('info'); ?></button>
                    <?php endif; ?>
                </div>
                <?php if ($role !== 'expert'): // only customers can save somebody, and a visitor can log in ?>
                    <button type="submit" form="saveForm" name="<?php echo $isSaved ? 'unsave' : 'save'; ?>" value="<?php echo $expertId; ?>" class="profile-save" id="saveExpert" aria-pressed="<?php echo $isSaved ? 'true' : 'false'; ?>"><?php echo icon('heart'); ?> <span data-words><?php echo $isSaved ? 'Saved' : 'Save'; ?></span><span class="visually-hidden"> <?php echo e($name); ?></span></button>
                <?php endif; ?>
            </div>

            <?php if (!in_array($expert['business_name'], ['', $name], true)): ?>
                <p class="profile-business"><?php echo e($expert['business_name']); ?></p>
            <?php endif; ?>
            <?php if ($profile['craft'] !== ''): ?>
                <p class="profile-craft"><?php echo e($profile['craft']); ?></p>
            <?php endif; ?>
            <ul class="profile-facts" role="list">
                <?php if (!$rating['count']): ?>
                    <li class="is-new"><?php echo icon('star'); ?> <span>No reviews yet</span></li>
                <?php endif; ?>
                <?php if ($place !== ''): ?>
                    <li><?php echo icon('map-pin'); ?> <span><?php echo e($place); ?></span></li>
                <?php endif; ?>
                <?php if ($rating['count']): ?>
                    <li><?php echo $score('profile-score'); ?></li>
                <?php endif; ?>
            </ul>
            <?php if ($years || $expert['repairs']): ?>
                <p class="profile-figures"><?php echo implode(' <span aria-hidden="true">·</span> ', array_filter([
                    $years ? e("$years of experience") : '',
                    $expert['repairs'] ? number_format($expert['repairs']) . '<span class="visually-hidden"> completed</span>' . ($expert['repairs'] === 1 ? ' repair' : ' repairs') : '',
                ])); ?></p>
            <?php endif; ?>
            <?php if (trim((string) $expert['description']) !== ''): ?>
                <p class="profile-words"><?php echo nl2br(e(trim($expert['description']))); ?></p>
            <?php endif; ?>
            <?php if ($isOpen || $profile['replies'] !== ''): ?>
                <ul class="profile-facts profile-ways" role="list">
                    <?php if ($isOpen): // what the request form offers for every expert, besides the chat ?>
                        <li><?php echo icon('package'); ?> <span>Drop-off or courier</span></li>
                    <?php endif; ?>
                    <?php if ($profile['replies'] !== ''): ?>
                        <li><?php echo icon('message-clock'); ?> <span><?php echo $profile['replies']; ?></span></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>

            <?php if (!$isOpen): ?>
                <div class="profile-notice">
                    <?php echo icon('circle-pause'); ?>
                    <?php if ($services): ?>
                        <h2>Not taking new requests</h2>
                        <p><?php echo $isOwn ? 'Customers can still message you about an existing repair.' : 'You can still message ' . e($first) . ' about an existing repair.'; ?></p>
                    <?php else: ?>
                        <h2>No services right now</h2>
                        <p><?php echo $isOwn ? 'Customers can’t request a repair until you offer a service.' : e($first) . ' doesn’t offer any repairs at the moment.'; ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($role === 'expert'): ?>
                <p class="profile-signed-in"><?php echo match (true) {
                    !$isOwn                                 => 'You’re signed in as an expert. Log in with a customer account to request a repair.',
                    $expert['approval_status'] !== 'approved' => 'Only you can see this. Customers will see it once your account is approved.',
                    default                                 => 'This is how customers see your profile.',
                }; ?></p>
            <?php else: ?>
                <div class="profile-ask<?php echo $canRequest ? ' profile-bar' : ''; ?>">
                    <?php if ($canRequest): ?>
                        <a class="btn btn-main" <?php echo $leads('request'); ?>>Request a repair <?php echo icon('arrow-right'); ?></a>
                    <?php else: ?>
                        <a class="btn btn-main" href="<?php echo e($profile['similar']); ?>">Find similar experts <?php echo icon('arrow-right'); ?></a>
                    <?php endif; ?>
                    <?php if ($canMessage): ?>
                        <a class="btn btn-quiet" <?php echo $leads('message'); ?>><?php echo icon('message'); ?> <span>Message<span class="profile-to"> <?php echo e($first); ?></span></span></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php echo heartThread(); ?>

    <div class="profile-columns">
        <?php if ($services): ?>
            <section class="profile-services" id="services" aria-labelledby="servicesTitle">
                <h2 id="servicesTitle">Repair services</h2>
                <ul role="list">
                    <?php foreach (array_slice($services, 0, count($services) > SERVICES_ON_PROFILE + 1 ? SERVICES_ON_PROFILE : null) as $service): ?>
                        <li><a href="pages/service-details.php?id=<?php echo $service['service_id']; ?>">
                            <img src="<?php echo e($service['photo']); ?>" alt="" width="210" height="190" loading="lazy">
                            <span><b><?php echo e($service['title']); ?></b> <small><?php echo e($service['terms']); ?></small></span>
                            <?php echo icon('chevron-right'); ?>
                        </a></li>
                    <?php endforeach; ?>
                </ul>
                <?php if (count($services) > SERVICES_ON_PROFILE + 1): ?>
                    <a href="pages/browse-services.php?expert=<?php echo $expertId; ?>" class="details-link"><span>View all <?php echo count($services); ?> services <?php echo icon('arrow-right'); ?></span></a>
                <?php endif; ?>
            </section>
            <?php echo heartThread(); // only between them on a phone ?>
        <?php endif; ?>

        <section class="profile-work" id="recentWork" aria-labelledby="workTitle">
            <div class="work-head">
                <h2 id="workTitle">Recent work</h2>
                <?php if (count($work) > 1): ?>
                    <div class="work-steps">
                        <button type="button" data-step="-1" aria-label="Previous repair" aria-disabled="true"><?php echo icon('chevron-left'); ?></button>
                        <p role="status"><span class="visually-hidden">Repair </span><span data-number>1</span> <span aria-hidden="true">/</span><span class="visually-hidden">of</span> <?php echo count($work); ?></p>
                        <button type="button" data-step="1" aria-label="Next repair"><?php echo icon('chevron-right'); ?></button>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($work): ?>
                <!-- A row to swipe (photoRow in assets/js/lightbox.js). A photo opens in full screen. -->
                <ul class="work-track" role="list" data-track<?php echo count($work) > 1 ? ' tabindex="0" aria-label="' . count($work) . ' repairs. The left and right arrow keys go through them."' : ''; ?>>
                    <?php foreach ($work as $at => $repair): ?>
                        <li data-title="<?php echo e($repair['item']); ?>" data-about="<?php echo e($repair['about']); ?>">
                            <div class="work-pair">
                                <?php foreach (['Before' => $repair['before'], 'After' => $repair['after'][0]] as $when => $file): ?>
                                    <div>
                                        <a href="<?php echo e($file); ?>" target="_blank" rel="noopener" data-caption="<?php echo $when; ?>"><img src="<?php echo e($file); ?>" alt="<?php echo $when; ?> the repair: <?php echo e($repair['item']); ?>. Enlarge" loading="lazy"></a>
                                        <p aria-hidden="true"><?php echo $when; ?></p>
                                    </div>
                                <?php endforeach; ?>
                                <?php foreach (array_slice($repair['after'], 1) as $file): // more of them, in full screen ?>
                                    <a href="<?php echo e($file); ?>" data-caption="After" hidden></a>
                                <?php endforeach; ?>
                            </div>
                            <p class="work-about"><?php echo e(implode(' · ', array_filter([$repair['item'], $repair['about']]))); ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div class="profile-none">
                    <svg class="no-work" viewBox="0 0 186 84" aria-hidden="true" focusable="false"><rect x="2" y="2" width="104" height="78" rx="4"/><circle cx="76" cy="25" r="9"/><path d="M2 61 30 37l25 24 15-13 36 27"/><path d="M106 62c14 4 26 2 34-5 9-5 15-12 15-18 0-4-3-7-7-7-4 0-7 2-8 6-1-4-4-6-8-6-4 0-7 3-7 7 0 6 6 13 15 18 12 6 24 4 42-4"/></svg>
                    <h3>No repair photos yet</h3>
                    <?php if ($isOwn): ?>
                        <p>They show here when a customer adds photos from before and after to a review.</p>
                    <?php elseif ($role !== 'expert' && $canMessage): ?>
                        <a class="details-link" <?php echo $leads('message'); ?>><span>Ask <?php echo e($first); ?> about a similar repair</span></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <?php echo heartThread(); // for the same, when there are no photos ?>

    <section class="profile-reviews" id="reviews" aria-labelledby="reviewsTitle">
        <h2 id="reviewsTitle">Customer reviews</h2>
        <?php if ($reviews): ?>
            <p class="profile-average"><?php echo $score('profile-score'); ?></p>
            <div class="review-list">
                <?php $reviewShows = 'title'; ?>
                <?php foreach ($reviews as $review) { include __DIR__ . '/../includes/public-review.php'; } ?>
            </div>
            <a href="<?php echo $toAll; ?>" class="details-link profile-all"><span>View <?php echo $rating['count'] === 1 ? '1 review' : "all $number"; ?> <?php echo icon('arrow-right'); ?></span></a>
        <?php else: ?>
            <div class="profile-none">
                <div class="no-reviews"><?php echo icon('message') . icon('star'); ?></div>
                <h3>No reviews yet</h3>
                <p>Customers can leave a review after a completed repair.</p>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($role !== 'expert'): ?>
        <!-- The heart belongs to it. With scripts it doesn't leave the page. -->
        <form id="saveForm" action="actions/favorite-expert.php" method="post" hidden><?php echo csrfField(); ?><input type="hidden" name="list" value="<?php echo e($here); ?>"></form>
    <?php endif; ?>
</main>

<?php if ($expert['verified']): ?>
    <!-- What an admin does before somebody gets the badge (admin/experts.php), and no more than that -->
    <dialog class="sheet slim-sheet profile-sheet" id="verifiedSheet" aria-labelledby="verifiedTitle">
        <div class="sheet-head">
            <h2 id="verifiedTitle"><?php echo icon('badge-check'); ?> <span>Verified expert</span></h2>
            <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
        </div>
        <div class="sheet-body">
            <p>Mendly reviewed <?php echo e($first); ?>’s expert application before approving their profile.</p>
            <p>Ratings come from customers with completed repairs.</p>
            <div class="sheet-actions"><button type="button" class="btn btn-main" data-close autofocus>Got it</button></div>
        </div>
    </dialog>
<?php endif; ?>

<?php
if (($canRequest && $chooses('request')) || ($role !== 'expert' && $canMessage && $chooses('message'))) {
    $chosen = $from ?: $services[0]['service_id'];
    include __DIR__ . '/../includes/choose-service.php';
}

// What a visitor wants needs an account. Each of these says what happens after that, and sends
// it along to the login or to a new account (keepWish in includes/auth.php). The one for the
// heart is also there for a login that has ended.
$face   = $photo ? '<img src="' . e($photo) . '" alt="" loading="lazy">' : '<span class="avatar initials-avatar" aria-hidden="true">' . e(nameInitials($name)) . '</span>';
$logins = $role === 'expert' ? [] : ['Save' => ["Log in to save $first", $face, $name, $profile['craft'], "We’ll save $first as soon as you’re in, and bring you back here.",
    'action="actions/favorite-expert.php" method="post"', csrfField() . '<input type="hidden" name="list" value="' . e($here) . '"><input type="hidden" name="save" value="' . $expertId . '">']];
if ($role === 'guest' && $canRequest) {
    $logins['Request'] = ['Log in to continue', '<img src="' . e($services[0]['photo']) . '" alt="" loading="lazy">', $services[0]['title'], $name, 'We’ll keep your selection and take you back to your request.',
        'action="pages/login.php"', '<input type="hidden" name="service" value="' . $services[0]['service_id'] . '"><input type="hidden" name="then" value="book">'];
}
if ($role === 'guest' && $canMessage) {
    $logins['Message'] = ["Log in to message $first", $face, $name, $profile['craft'], 'We’ll open your conversation as soon as you’re in. Nothing is sent until you write.',
        'action="pages/login.php"', '<input type="hidden" name="expert" value="' . $expertId . '"><input type="hidden" name="then" value="message">'];
}
?>
<?php foreach ($logins as $what => [$title, $picture, $heading, $line, $text, $goes, $sent]): ?>
    <dialog class="sheet slim-sheet login-sheet profile-sheet" id="login<?php echo $what; ?>" aria-labelledby="login<?php echo $what; ?>Title">
        <div class="sheet-head">
            <h2 id="login<?php echo $what; ?>Title"><?php echo e($title); ?></h2>
            <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
        </div>
        <form class="sheet-body" <?php echo $goes; ?>>
            <?php echo $sent; ?>
            <div class="login-who"><?php echo $picture; ?><p><b><?php echo e($heading); ?></b> <small><?php echo e($line); ?></small></p></div>
            <p><?php echo e($text); ?></p>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-main" autofocus>Log in</button>
                <button type="submit" class="btn btn-quiet" name="join" value="1">Create an account</button>
            </div>
        </form>
    </dialog>
<?php endforeach; ?>

<div class="toasts"><div role="status"></div></div>
<?php echo iconTemplate(['close', 'chevron-left', 'chevron-right']); // for the photos ?>
<?php endif; ?>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<?php foreach (['tools', 'sheet', 'lightbox', 'expert-profile'] as $script): ?>
    <script src="<?php echo asset("assets/js/$script.js"); ?>"></script>
<?php endforeach; ?>

</body>

</html>
