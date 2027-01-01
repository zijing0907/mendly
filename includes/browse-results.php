<?php
// The results on Browse Services: the filters in use, how many services there are, their
// cards and pages, or what to do when there are none. The page shows it at first, and
// api/browse-services.php sends it again when something changes. It needs $conn, $choices,
// $count, $pages, $services and $expertName, see browseResults() in browse.php.
$filters = filtersInUse($choices, $expertName);
?>
<?php if ($filters): ?>
    <ul class="chips" role="list" aria-label="Filters in use">
        <?php foreach ($filters as [$label, $without]): ?>
            <li><a class="chip" href="<?php echo e(browseUrl($choices, $without)); ?>"><span class="visually-hidden">Remove filter </span><span class="chip-name"><?php echo e($label); ?></span> <?php echo icon('close'); ?></a></li>
        <?php endforeach; ?>
        <li><a class="browse-link" href="<?php echo e(browseUrl($choices, NO_FILTERS)); ?>">Clear all</a></li>
    </ul>
<?php endif; ?>

<?php if ($count === 0): ?>
    <?php [$title, $text, $links] = nothingFound($conn, $choices, $expertName); ?>
    <div class="nothing">
        <img src="assets/images/browse/teddy-search.webp" alt="" width="693" height="408">
        <h2 id="resultCount" tabindex="-1"><?php echo e($title); ?></h2>
        <p><?php echo e($text); ?></p>
        <?php foreach ($links as $number => [$label, $address]): ?>
            <a href="<?php echo e($address); ?>" class="<?php echo $number ? 'browse-link' : 'btn btn-main'; ?>"><?php echo e($label); ?><?php echo $number ? '' : ' ' . icon('arrow-right'); ?></a>
        <?php endforeach; ?>
        <button type="button" class="browse-link" data-open-assistant aria-controls="assistantPanel" aria-expanded="false"><?php echo icon('sparkles'); ?> Ask Mendly</button>
    </div>
<?php else: ?>
    <h2 class="result-count<?php echo $choices['search'] !== '' ? ' searched' : ''; ?>" id="resultCount" tabindex="-1"><?php echo serviceCount($count); ?></h2>

    <ul class="results" role="list">
        <?php foreach ($services as $number => $service): ?>
            <?php $id = (int) $service['service_id']; ?>
            <li class="result">
                <div class="result-photo"><img src="<?php echo e(featuredPhoto(fittingPhoto($service['photo'], $service['title']))); ?>" alt="" width="720" height="480"<?php echo $number < 3 ? '' : ' loading="lazy"'; ?>></div>
                <?php if (currentRole() !== 'expert'): // only customers have favorites, and a visitor can log in ?>
                    <button
                        class="wishlist-heart<?php echo $service['is_favorite'] ? ' active' : ''; ?>"
                        type="button"
                        aria-label="<?php echo $service['is_favorite'] ? 'Remove from favorites' : 'Save to favorites'; ?>"
                        aria-describedby="service<?php echo $id; ?>"
                        aria-pressed="<?php echo $service['is_favorite'] ? 'true' : 'false'; ?>"
                        data-service-id="<?php echo $id; ?>"
                    ><?php echo icon('heart'); ?></button>
                <?php endif; ?>
                <h3 id="service<?php echo $id; ?>"><a href="pages/service-details.php?id=<?php echo $id; ?>"><?php echo e($service['title']); ?></a></h3>
                <p class="result-expert">
                    <span><?php echo e($service['full_name']); ?></span>
                    <?php if ($service['average_rating'] === null): ?>
                        <span class="result-unrated">No reviews yet</span>
                    <?php else: ?>
                        <span class="result-rating"><?php echo icon('star', 'icon-fill'); ?> <span class="visually-hidden">Rated </span><?php echo number_format($service['average_rating'], 1); ?><span class="visually-hidden"> out of 5</span> (<?php echo reviewCount((int) $service['total_reviews']); ?>)</span>
                    <?php endif; ?>
                </p>
                <p class="result-place"><?php if (placeName($service) !== ''): ?><?php echo icon('map-pin'); ?> <?php echo e(placeName($service)); ?><?php endif; ?></p>
                <p class="result-price">
                    <?php if ($service['starting_price'] > 0): ?>
                        <b>From <strong><?php echo ringgit((float) $service['starting_price']); ?></strong></b>
                    <?php else: ?>
                        <b>Price on request</b>
                    <?php endif; ?>
                    <?php if (durationText($service['estimated_duration']) !== ''): ?>
                        <span><?php echo icon('clock'); ?> <span class="visually-hidden">Takes about </span><?php echo e(durationText($service['estimated_duration'])); ?></span>
                    <?php endif; ?>
                </p>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($pages > 1): ?>
        <?php $page = $choices['page']; ?>
        <nav class="pagination" aria-label="Pages of services">
            <?php if ($page > 1): ?>
                <a href="<?php echo e(browseUrl($choices, ['page' => $page - 1])); ?>" aria-label="Previous page"><?php echo icon('chevron-left'); ?></a>
            <?php endif; ?>
            <?php foreach (pageNumbers($page, $pages) as $number): ?>
                <?php if ($number === 0): ?>
                    <span aria-hidden="true">…</span>
                <?php else: ?>
                    <a href="<?php echo e(browseUrl($choices, ['page' => $number])); ?>" aria-label="Page <?php echo $number; ?>"<?php echo $number === $page ? ' class="current" aria-current="page"' : ''; ?>><?php echo $number; ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($page < $pages): ?>
                <a href="<?php echo e(browseUrl($choices, ['page' => $page + 1])); ?>" aria-label="Next page"><?php echo icon('chevron-right'); ?></a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
