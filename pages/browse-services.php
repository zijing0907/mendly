<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), currentRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/browse.php';    // the search, the filters and the services for them
$currentPage = 'services';

[
    'choices'    => $choices,
    'count'      => $count,
    'pages'      => $pages,
    'services'   => $services,
    'expertName' => $expertName,
] = browseResults($conn, $_GET);
$filterCount = filterCount($choices);

// The price slider: its two ends, and where a price is between them (0 to 1)
[$lowest, $highest] = priceBounds($conn);
$share = fn(float $price): float => round((max($lowest, min($highest, $price)) - $lowest) / ($highest - $lowest), 4);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Repair services | Mendly</title>
    <meta name="description" content="Find a skilled local expert for the repair your item needs.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/service-card.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/home-shared.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/browse-services.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="browse">

    <div class="browse-head">
        <h1>Repair services</h1>
        <?php include __DIR__ . '/../includes/home-search.php'; ?>
    </div>

    <!-- All filters and the order belong to the search form above (form="searchForm"), so
         they are sent together, also without scripts. With them every change shows its
         services at once (assets/js/browse-services.js). -->
    <div class="browse-layout">

        <!-- Filters: a column on wide screens. On small ones the groups move into the sheet
             at the end of this page while it is open. -->
        <aside class="filter-side" aria-label="Filters">
            <div class="filter-column">
                <h2><?php echo icon('sliders'); ?> Filters</h2>

                <!-- Each group can be folded by its name, and the categories are until one is chosen.
                     In the sheet only they can: the others have a heading there. -->
                <div id="filterGroups">
                    <details class="filter-group"<?php echo $choices['category'] ? ' open' : ''; ?>>
                        <summary>Category <?php echo icon('chevron-down'); ?></summary>
                        <div role="group" aria-label="Category">
                            <?php foreach (CRAFTS as $id => $craft): ?>
                                <label class="filter-check">
                                    <input type="checkbox" name="category[]" value="<?php echo $id; ?>" form="searchForm"<?php echo in_array($id, $choices['category'], true) ? ' checked' : ''; ?>>
                                    <?php echo e($craft['label']); ?>

                                </label>
                            <?php endforeach; ?>
                        </div>
                    </details>

                    <!-- An empty field means no limit, and shows how far the prices go -->
                    <details class="filter-group" open>
                        <summary>Starting price <?php echo icon('chevron-down'); ?></summary>
                        <h3 class="filter-name">Starting price</h3>
                        <button type="button" class="browse-link price-clear" id="clearPrice" aria-label="Clear starting price" hidden>Clear</button>
                        <div class="price-fields" role="group" aria-label="Starting price in RM" aria-describedby="priceHint">
                            <?php foreach (['min' => $lowest, 'max' => $highest] as $name => $end): ?>
                                <div>
                                    <label for="<?php echo $name; ?>Price"><?php echo ucfirst($name); ?></label>
                                    <div class="price-field">
                                        <input class="browse-field" type="text" inputmode="decimal" enterkeyhint="done" autocomplete="off" maxlength="10" name="<?php echo $name; ?>_price" id="<?php echo $name; ?>Price" value="<?php echo $choices[$name . '_price'] ?: ''; ?>" placeholder="<?php echo $end ?: ''; ?>" form="searchForm">
                                        <span aria-hidden="true">RM</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($lowest < $highest): // with only one price there is nothing to slide ?>
                            <div class="price-slider" id="priceSlider" style="--from: <?php echo $share($choices['min_price'] ?: $lowest); ?>; --to: <?php echo $share($choices['max_price'] ?: $highest); ?>">
                                <input type="range" min="<?php echo $lowest; ?>" max="<?php echo $highest; ?>" value="<?php echo $lowest; ?>" autocomplete="off" aria-label="Minimum starting price">
                                <input type="range" min="<?php echo $lowest; ?>" max="<?php echo $highest; ?>" value="<?php echo $highest; ?>" autocomplete="off" aria-label="Maximum starting price">
                                <span></span>
                            </div>
                        <?php endif; ?>
                        <p class="filter-hint" id="priceHint" role="status"></p>
                    </details>

                    <details class="filter-group" open>
                        <summary>Minimum rating <?php echo icon('chevron-down'); ?></summary>
                        <h3 class="filter-name">Minimum rating</h3>
                        <div role="radiogroup" aria-label="Minimum rating">
                            <?php foreach (['' => 'Any rating'] + MINIMUM_RATINGS as $stars => $label): ?>
                                <label class="filter-rating">
                                    <input type="radio" name="rating" value="<?php echo $stars; ?>" form="searchForm"<?php echo $choices['rating'] === (int) $stars ? ' checked' : ''; ?>>
                                    <?php if ($stars): ?>
                                        <span class="filter-stars"><?php echo str_repeat(icon('star', 'icon-fill'), $stars) . str_repeat(icon('star'), 5 - $stars); ?></span>
                                        <span class="visually-hidden">Stars: </span>
                                    <?php endif; ?>
                                    <?php echo e($label); ?>

                                </label>
                            <?php endforeach; ?>
                        </div>
                    </details>

                    <noscript><button type="submit" class="btn btn-main filter-submit" form="searchForm">Show services</button></noscript>
                </div>

                <?php include __DIR__ . '/../includes/browse-help.php'; ?>
            </div>
        </aside>

        <section class="browse-results" id="browseResults" aria-labelledby="resultCount">
            <button type="button" class="filter-open" id="openFilters" aria-haspopup="dialog"><?php echo icon('sliders'); ?> <span>Filters<span id="filterCount"><?php echo $filterCount ? " ($filterCount)" : ''; ?></span></span></button>

            <div class="browse-sort">
                <label for="sortOrder">Sort by</label>
                <span class="browse-select">
                    <!-- The usual order has no value, so it isn't part of the address -->
                    <select class="browse-field" name="sort" id="sortOrder" form="searchForm" data-pick="all">
                        <?php foreach (sortOrders($choices) as $order => $label): ?>
                            <option value="<?php echo $order === usualOrder($choices) ? '' : $order; ?>"<?php echo $order === $choices['sort'] ? ' selected' : ''; ?>><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php echo icon('chevron-down'); ?>
                </span>
            </div>
            <input type="hidden" name="expert" id="expertFilter" value="<?php echo $choices['expert'] ?: ''; ?>" form="searchForm">

            <div class="browse-found" id="browseFound" data-url="<?php echo e(browseUrl($choices, ['page' => $choices['page']])); ?>" data-count="<?php echo $count; ?>">
                <?php include __DIR__ . '/../includes/browse-results.php'; ?>
            </div>
        </section>
    </div>

    <?php include __DIR__ . '/../includes/browse-help.php'; ?>
</main>

<!-- Filters on small screens. Nothing changes until "Show ... services" is pressed. -->
<dialog class="filter-sheet" id="filterSheet" aria-labelledby="sheetTitle">
    <div class="sheet-head" id="sheetHead">
        <h2 id="sheetTitle" tabindex="-1"><?php echo icon('sliders'); ?> Filters</h2>
        <button type="button" class="sheet-close" id="closeFilters" aria-label="Close filters"><?php echo icon('close'); ?></button>
    </div>
    <div class="sheet-body" id="sheetBody"></div>
    <div class="sheet-actions">
        <p id="sheetNote" role="status"></p>
        <button type="button" class="browse-link" id="resetFilters">Reset</button>
        <button type="button" class="btn btn-main" id="showServices">Show services</button>
    </div>
</dialog>

<!-- Short messages: how many services there are (for screen readers), "Saved"
     (assets/js/favorites.js), and what to do without a connection -->
<p class="visually-hidden" id="browseStatus" role="status"></p>
<div class="toasts">
    <div role="status"></div>
    <div class="toast" id="browseProblem" role="alert" hidden>
        <p>The services couldn’t be loaded. Please check your connection.</p>
        <button type="button" id="retry">Try again</button>
    </div>
</div>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<script src="<?php echo asset('assets/js/tools.js'); ?>"></script>
<script src="<?php echo asset('assets/js/favorites.js'); ?>"></script>
<script src="<?php echo asset('assets/js/pick-list.js'); ?>"></script>
<script src="<?php echo asset('assets/js/search.js'); ?>"></script>
<script src="<?php echo asset('assets/js/browse-services.js'); ?>"></script>

</body>
</html>
