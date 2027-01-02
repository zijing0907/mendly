<?php
// The reviews of an expert or a service, and what they can be filtered and sorted by. Part of
// pages/expert-review.php, from reviewPart(). assets/js/expert-reviews.js follows the links
// with data-filter without loading the page again.
['show' => $show, 'stars' => $stars, 'sort' => $sort] = $choices;
$url     = fn(array $changes): string => e(reviewsUrl($scope, $choices, $changes));
$clear   = $url(['show' => '', 'stars' => 0]);
$words   = ($stars === 1 ? '1 star' : "$stars stars") . ($show ? ' with photos' : '');
$current = fn(bool $isIt): string => $isIt ? ' aria-current="true"' : '';
?>
<div class="reviews-tools">
    <nav class="tabs review-tabs" aria-label="Which reviews">
        <a href="<?php echo $clear; ?>" id="allReviews" data-filter<?php echo $current($show === ''); ?>>All <?php echo number_format($rating['count']); ?></a>
        <a href="<?php echo $url(['show' => 'photos']); ?>" id="photoReviews" data-filter<?php echo $current($show !== ''); ?>>With photos <?php echo number_format($withPhotos); ?></a>
    </nav>
    <?php if ($rating['count'] >= MANY_REVIEWS): ?>
        <form class="review-order" action="pages/expert-review.php">
            <?php foreach ($scope['address'] + array_filter(['show' => $show, 'stars' => $stars]) as $name => $value): ?>
                <input type="hidden" name="<?php echo $name; ?>" value="<?php echo $value; ?>">
            <?php endforeach; ?>
            <span aria-hidden="true"><?php echo REVIEW_ORDERS[$sort]; ?></span><?php echo icon('chevron-down'); ?>
            <select name="sort" id="reviewOrder" aria-label="Order of the reviews" data-pick="all">
                <?php foreach (REVIEW_ORDERS as $value => $name): ?>
                    <option value="<?php echo $value; ?>"<?php echo $value === $sort ? ' selected' : ''; ?>><?php echo $name; ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button>Sort</button></noscript>
        </form>
    <?php endif; ?>
</div>

<?php if (!$reviews): ?>
    <div class="reviews-none">
        <h3><?php echo $stars ? 'No matching reviews' : 'No reviews with photos yet.'; ?></h3>
        <?php if ($stars): ?>
            <p>Nobody has given <?php echo $words; ?> yet.</p>
        <?php endif; ?>
        <a class="btn btn-quiet" href="<?php echo $clear; ?>" data-filter><?php echo $stars ? 'Clear filters' : 'View all reviews'; ?></a>
    </div>
<?php elseif ($stars): ?>
    <p class="reviews-chosen"><span><?php echo "$words: " . reviewCount($found); ?></span> <a class="review-edit" href="<?php echo $clear; ?>" data-filter>Clear filters</a></p>
<?php endif; ?>

<div id="reviewList"><?php echo reviewPart('list', ['reviews' => $reviews]); ?></div>
<?php if ($hasMore): ?>
    <a class="btn btn-quiet" id="moreReviews" href="<?php echo $url(['page' => $choices['page'] + 1]) . '#review-' . end($reviews)['review_id']; ?>">Load more reviews</a>
<?php endif; ?>
