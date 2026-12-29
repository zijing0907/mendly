<main id="main-content" class="home">

    <!-- Hero: what Mendly is, the search, and a photo of the work -->
    <section class="hero">
        <div class="hero-copy">
            <p class="hero-label">Malaysia’s craft repair marketplace</p>
            <h1>Repair, <em>don’t replace.</em></h1>
            <p class="hero-lead">Find local artisans to restore the things you love.</p>
        </div>

        <!-- The search leads to Browse Services, also without scripts. With them it
             offers suggestions while somebody types (assets/js/main.js). -->
        <form class="hero-search" action="pages/browse-services.php" method="get" role="search">
            <div class="search-field">
                <?php echo icon('search'); ?>
                <label for="heroSearch" class="visually-hidden">What needs fixing?</label>
                <input
                    id="heroSearch"
                    type="text"
                    name="search"
                    placeholder="What needs fixing?"
                    maxlength="100"
                    autocomplete="off"
                    autocapitalize="none"
                    spellcheck="false"
                    enterkeyhint="search"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded="false"
                    aria-controls="searchOptions"
                >
                <button type="button" class="search-clear" id="searchClear" aria-label="Clear search" hidden><?php echo icon('close'); ?></button>
            </div>

            <div class="search-panel" id="searchPanel" hidden>
                <ul class="search-options" id="searchOptions" role="listbox" aria-label="Suggestions"></ul>
                <p class="search-note" id="searchNote"></p>
            </div>
            <p class="visually-hidden" id="searchStatus" role="status"></p>

            <div class="search-place">
                <?php echo icon('map-pin'); ?>
                <label for="heroLocation" class="visually-hidden">Location</label>
                <select id="heroLocation" name="location">
                    <option value="">All Malaysia</option>
                    <?php foreach (searchStates($conn) as $state): ?>
                        <option value="<?php echo e($state); ?>"><?php echo e($state); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php echo icon('chevron-down'); ?>
            </div>

            <button type="submit" class="btn btn-main">Search</button>
        </form>

        <p class="hero-popular">
            <span>Popular:</span>
            <?php foreach (['Bag repair', 'Alterations', 'Plushie repair'] as $number => $term): ?>
                <span><a href="pages/browse-services.php?<?php echo e(http_build_query(['search' => $term])); ?>"><?php echo $term; ?></a><?php echo $number < 2 ? ',' : ''; ?></span>
            <?php endforeach; ?>
        </p>

        <div class="hero-photo">
            <img
                class="hero-picture"
                src="assets/images/home/hero-artisan.webp"
                srcset="assets/images/home/hero-artisan-720.webp 720w, assets/images/home/hero-artisan.webp 1308w"
                sizes="(max-width: 640px) calc(100vw - 40px), (max-width: 1440px) 46vw, 654px"
                alt="An artisan in a floral headscarf and glasses sewing the edge of a brown leather bag by hand"
                width="1308"
                height="955"
                fetchpriority="high"
            >
            <!-- One thread, tied into a heart on its way under the small photo -->
            <svg class="hero-thread" viewBox="0 0 544 397" aria-hidden="true" focusable="false"><path d="M173 410c25-11 39-16 53-16 26 0 44 15 74 12 18-2 29-5 40-13 12-10 24-20 24-32 0-10-6-16-13-16s-11 5-11 11c-1-6-5-11-12-11s-13 6-13 16c0 12 12 22 25 32 12 9 26 13 40 11 16-3 24-12 29-20"/></svg>
            <img class="hero-polaroid" src="assets/images/home/polaroid-teddy.webp" alt="A teddy bear with a gingham heart sewn onto its chest" width="400" height="426" loading="lazy">
        </div>
    </section>

    <!-- The eight crafts: each one is a link to its services -->
    <section class="crafts">
        <div class="crafts-head">
            <h2>Browse by category</h2>
            <a href="pages/browse-services.php" class="view-all">View all services <?php echo icon('arrow-right'); ?></a>
        </div>

        <ul class="craft-list">
            <?php foreach (CRAFTS as $id => $craft): ?>
                <li>
                    <a class="craft" href="pages/browse-services.php?category[]=<?php echo $id; ?>">
                        <span class="craft-photo"><img
                            src="assets/images/home/<?php echo $craft['photo']; ?>.webp"
                            srcset="assets/images/home/<?php echo $craft['photo']; ?>-360.webp 360w, assets/images/home/<?php echo $craft['photo']; ?>.webp 600w"
                            sizes="(max-width: 640px) 50vw, (max-width: 1024px) 25vw, 14vw"
                            alt=""
                            width="600"
                            height="500"
                            loading="lazy"
                        ></span>
                        <?php echo e($craft['label']); ?>

                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <!-- On a phone the link comes after the pictures -->
        <a href="pages/browse-services.php" class="view-all view-all-below">View all services <?php echo icon('arrow-right'); ?></a>
    </section>

    <section class="ask sewn">
        <h2>Not sure what needs fixing?</h2>
        <button type="button" class="btn" data-open-assistant aria-controls="assistantPanel" aria-expanded="false"><?php echo icon('message'); ?> Ask Mendly</button>
    </section>

    <!-- Four services, the best rated first (includes/search.php). On a phone it is a row
         to swipe, with a dot for each pair of cards (assets/js/main.js). -->
    <?php if ($featured): ?>
        <section class="featured">
            <h2>Featured repair services</h2>
            <ul class="featured-list" id="featuredList" role="list">
                <?php foreach ($featured as $service): ?>
                    <li class="featured-card">
                        <div class="featured-photo"><img src="<?php echo e(featuredPhoto($service['photo'])); ?>" alt="" width="720" height="480" loading="lazy"></div>
                        <?php if (currentRole() !== 'expert'): // only customers have favorites, and a visitor can log in ?>
                            <button
                                class="wishlist-heart<?php echo $service['is_favorite'] ? ' active' : ''; ?>"
                                type="button"
                                aria-label="<?php echo $service['is_favorite'] ? 'Remove from favorites' : 'Save to favorites'; ?>"
                                aria-describedby="featured<?php echo $service['service_id']; ?>"
                                aria-pressed="<?php echo $service['is_favorite'] ? 'true' : 'false'; ?>"
                                data-service-id="<?php echo $service['service_id']; ?>"
                            ><?php echo icon('heart'); ?></button>
                        <?php endif; ?>
                        <h3 id="featured<?php echo $service['service_id']; ?>"><?php echo e($service['title']); ?></h3>
                        <p class="featured-expert"><span><?php echo e($service['full_name']); ?></span> <span><?php echo e($service['city'] ?: $service['state']); ?></span></p>
                        <p class="featured-price">
                            From RM&nbsp;<?php echo number_format($service['starting_price'], fmod($service['starting_price'], 1) ? 2 : 0); ?>

                            <a href="pages/service-details.php?id=<?php echo $service['service_id']; ?>"><span class="visually-hidden">View details of <?php echo e($service['title']); ?></span><?php echo icon('arrow-right'); ?></a>
                        </p>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="featured-dots" id="featuredDots" role="group" aria-label="Choose the services to show"></div>
        </section>
    <?php endif; ?>

    <!-- Three steps, sewn together: one thread goes from picture to picture and ties a
         heart on its way. "How it works" in the menu leads here. -->
    <section class="how" id="how-it-works">
        <h2 tabindex="-1">How it works</h2>
        <ol class="how-steps" role="list">
            <?php foreach ([
                [
                    'Find an expert', 'Search by item and location.',
                    '<circle cx="66" cy="42" r="30"/><path d="M66 57.5C57 51 52.5 46.5 52.5 40.5a7 7 0 0 1 13.5-2.5 7 7 0 0 1 13.5 2.5C79.5 46.5 75 51 66 57.5z"/><path d="M44.8 63.2 39.5 68.5M40.8 67.2l4.9 4.9a2.5 2.5 0 0 1 0 3.5L30.4 90.9a5.97 5.97 0 0 1-8.4-8.4L37.3 67.2a2.5 2.5 0 0 1 3.5 0z"/><path d="M100 16.5l6-9.5M106 22.5l10.5-7M108.5 30.5h11.5"/>',
                ],
                [
                    'Request a repair', 'Describe the damage and add photos.',
                    '<path d="M96 32V20a8 8 0 0 0-8-8H20a8 8 0 0 0-8 8v62a8 8 0 0 0 8 8h68a8 8 0 0 0 8-8v-6"/><path d="M30 35h44M30 49h34M30 63h24"/><path d="M69 80l4.2-14.8L107 31.4a4.5 4.5 0 0 1 6.4 0l4.2 4.2a4.5 4.5 0 0 1 0 6.4L83.8 75.8zM73.2 65.2l10.6 10.6M100.5 37.9l10.6 10.6"/>',
                ],
                [
                    'Track your repair', 'See when your item is ready to collect.',
                    '<path d="M36 17H25a8 8 0 0 0-8 8v60a8 8 0 0 0 8 8h60a8 8 0 0 0 8-8V25a8 8 0 0 0-8-8H74"/><path d="M40 27h30a4 4 0 0 0 4-4v-6a4 4 0 0 0-4-4h-5.5a9.5 9.5 0 0 0-19 0H40a4 4 0 0 0-4 4v6a4 4 0 0 0 4 4z"/><path d="M39 59l11.5 12L72 45"/><path d="M103 16.5l5.5-9.5M108.5 23l10.5-6.5M110.5 31h11.5"/>',
                ],
            ] as $number => [$title, $text, $drawing]): ?>
                <li>
                    <svg class="how-icon" viewBox="0 0 128 100" aria-hidden="true" focusable="false"><?php echo $drawing; ?></svg>
                    <?php if ($number < 2): ?>
                        <svg class="how-thread" viewBox="0 0 382 80" aria-hidden="true" focusable="false"><path d="M2 48c24 15 56 24 90 24 32 0 58-8 82-24 15-10 22-19 21-30-1-9-8-13-14-11-4 1-6 4-7 9-2-5-5-8-9-9-6-1-12 4-12 12 0 12 10 21 23 31 13 9 24 13 38 12 42-2 78-37 124-37 16 0 30 5 42 10"/></svg>
                        <svg class="how-thread-down" viewBox="0 0 30 44" aria-hidden="true" focusable="false"><path d="M15 1v14M15 32C8 27 4.5 23.5 4.5 18.5a5.5 5.5 0 0 1 10.5-2 5.5 5.5 0 0 1 10.5 2C25.5 23.5 22 27 15 32v11"/></svg>
                    <?php endif; ?>
                    <div class="how-words">
                        <h3><?php echo $title; ?></h3>
                        <p><?php echo $text; ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <?php if (!isset($_SESSION['user_id'])): ?>
        <section class="join">
            <img src="assets/images/home/artisan-shoe.webp" alt="An artisan repairing the sole of a leather shoe" width="1060" height="374" loading="lazy">
            <div>
                <h2>Share your craft</h2>
                <p>Reach new customers across Malaysia.</p>
            </div>
            <a href="pages/register-expert.php" class="btn btn-main">Become an expert <?php echo icon('arrow-right'); ?></a>
        </section>
    <?php endif; ?>

</main>
