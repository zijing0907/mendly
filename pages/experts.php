<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), currentRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/experts.php';
/** @var mysqli $conn */

// Find experts: search by what needs fixing or by name, choose a category, and have the nearest
// or the best rated first. The address keeps it all (expertChoices). Every change asks
// api/experts.php for the experts, and without scripts the links and the search still work.
$currentPage = 'find-experts';
$role        = currentRole();

try {
    $results = expertResults($conn, $_GET);
    $failed  = false;
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    $results = ['choices' => expertChoices($_GET), 'experts' => [], 'all' => 0, 'others' => 0];
    $failed  = true;
}
$choices = $results['choices'];
$state   = expertsState($results);

// An expert who has just been saved on the way here, after a login
$justSaved = $_SESSION['saved_expert'] ?? null;
unset($_SESSION['saved_expert']);

// What a form takes along to come back to this list
$sentAlong = csrfField() . '<input type="hidden" name="list" value="' . e($state['back']) . '">';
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
    <title>Find experts | Mendly</title>
    <meta name="description" content="Find somebody near you who repairs bags, leather, clothes, shoes, toys or books, with reviews from real customers.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'home-shared', 'details-shared', 'request-dialogs', 'experts'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="browse experts-page">
    <div class="experts-top">
        <h1>Find experts</h1>
        <form class="expert-search" id="expertSearch" action="pages/experts.php" role="search">
            <label for="expertWords" class="visually-hidden">What needs fixing?</label>
            <?php echo icon('search'); ?>
            <input type="search" id="expertWords" name="search" value="<?php echo e($choices['search']); ?>" maxlength="100"
                placeholder="What needs fixing?" autocomplete="off" enterkeyhint="search">
            <button type="button" id="clearWords" aria-label="Clear search" hidden><?php echo icon('close'); ?></button>
            <?php foreach (['category', 'near', 'sort'] as $name): // what is chosen stays, also without scripts ?>
                <?php if ($choices[$name] !== ''): ?>
                    <input type="hidden" name="<?php echo $name; ?>" value="<?php echo e($choices[$name]); ?>">
                <?php endif; ?>
            <?php endforeach; ?>
        </form>
    </div>

    <div class="experts-bar">
        <nav class="expert-chips" id="expertChips" aria-label="Categories"<?php echo $results['all'] || $failed ? '' : ' hidden'; ?>>
            <ul role="list">
                <?php foreach (['' => ['All']] + EXPERT_CATEGORIES as $category => [$name]): ?>
                    <li><a href="<?php echo e(expertsUrl($choices, ['category' => $category])); ?>" data-category="<?php echo $category; ?>"<?php echo $category === $choices['category'] ? ' aria-current="true"' : ''; ?>><?php echo $name; ?><?php if ($category === ''): ?> <span id="everybody"><?php echo $failed ? '' : $results['all']; ?></span><?php endif; ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <button type="button" class="expert-order" id="openOrder" aria-haspopup="dialog" aria-expanded="false" aria-controls="orderSheet"<?php echo $results['experts'] ? '' : ' hidden'; ?>><span><?php echo e($state['order']); ?></span> <?php echo icon('chevron-down'); ?></button>
    </div>

    <p class="visually-hidden" role="status" id="expertsStatus"></p>
    <div id="expertsFound" data-state="<?php echo e(json_encode($state)); ?>"<?php echo $justSaved ? ' data-saved="' . e(json_encode($justSaved)) . '"' : ''; ?>>
        <?php if (!$failed) { include __DIR__ . '/../includes/expert-results.php'; } ?>
    </div>
    <div class="experts-note" id="expertsProblem" role="alert"<?php echo $failed ? '' : ' hidden'; ?>>
        <h2>We couldn’t load the experts</h2>
        <p>Check your connection, then try again.</p>
        <a class="btn btn-main" id="tryAgain" href="<?php echo e($state['url']); ?>">Try again</a>
    </div>

    <?php if ($role !== 'expert'): ?>
        <!-- The hearts belong to it. With scripts they don't leave the page. -->
        <form id="saveForm" action="actions/favorite-expert.php" method="post" hidden><?php echo $sentAlong; ?></form>
    <?php endif; ?>
</main>

<!-- The order, and where somebody is: below its button, and a sheet on a phone -->
<dialog class="sheet slim-sheet order-sheet" id="orderSheet" aria-labelledby="orderTitle">
    <div class="sheet-head">
        <h2 id="orderTitle">Show experts</h2>
        <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
    </div>
    <form class="sheet-body" id="orderForm" novalidate>
        <fieldset role="radiogroup" aria-labelledby="orderTitle">
            <label><span>Nearest first</span> <input type="radio" class="radio" name="sort" value="nearest" checked></label>
            <label><span>Highest rated</span> <input type="radio" class="radio" name="sort" value="rating"></label>
        </fieldset>
        <label for="place" class="place-label">Your location</label>
        <div class="place-field">
            <?php echo icon('map-pin'); ?>
            <input type="text" id="place" name="near" placeholder="City or area" autocomplete="off" role="combobox"
                aria-expanded="false" aria-autocomplete="list" aria-controls="placeList" aria-describedby="placeHint">
        </div>
        <p class="place-hint" id="placeHint" role="status"></p>
        <ul id="placeList" role="listbox" aria-label="Places" tabindex="-1" hidden></ul>
        <button type="button" class="text-button" id="usePosition">Use my current location</button>
        <div class="sheet-actions"><button type="submit" class="btn btn-main" id="showExperts">Show experts</button></div>
    </form>
</dialog>

<?php if ($role !== 'expert'): ?>
    <!-- For a visitor who wants to save somebody, and for a login that has ended -->
    <dialog class="sheet slim-sheet login-sheet" id="loginSheet" aria-labelledby="loginTitle"<?php echo $role === 'guest' ? ' data-guest' : ''; ?>>
        <div class="sheet-head">
            <h2 id="loginTitle">Log in to save <span data-first></span></h2>
            <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
        </div>
        <form class="sheet-body" id="loginForm" action="actions/favorite-expert.php" method="post">
            <?php echo $sentAlong; ?>
            <input type="hidden" name="save">
            <div class="login-who">
                <span data-photo></span>
                <p>We’ll save <span data-name></span> as soon as you’re in, and bring you back here.</p>
            </div>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-main">Log in</button>
                <button type="submit" class="btn btn-quiet" name="join" value="1">Create an account</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>

<div class="toasts"><div role="status"></div></div>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<?php foreach (['tools', 'sheet', 'experts'] as $script): ?>
    <script src="<?php echo asset("assets/js/$script.js"); ?>"></script>
<?php endforeach; ?>

</body>

</html>
