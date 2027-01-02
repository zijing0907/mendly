<?php
// The queue of an admin workbench: on the left of a wide window, and a page of its own on a small
// one (assets/css/workbench.css, assets/js/workbench.js). The page sets $queue before including:
//   title, label   its heading, and what its search looks through
//   path, keep     the address of the page, and what stays the same while somebody searches
//   search, found  the words that were searched for, and how many were found
//   tabs           ['Waiting 3' => [address, is it this one?], ...]
//   filter         a list to choose from beside the tabs: name, label, value, options. Not every
//                  queue has one.
//   rows           each with id, href, isOpen, title, when, isLate, words and about. What is
//                  done also has undo: the words of its button, the action and the fields that go
//                  with it, the name of the person for what the script says, and if somebody has
//                  to confirm it, ask: the question (choose() in assets/js/workbench.js). Or it
//                  has open, the words that say where the row leads.
//   more           the address with more rows, or ''
//   empty          without any rows: title, text, and button ([words, address]) or null
$hidden = fn(array $fields): string => implode('', array_map(
    fn(string $name, $value): string => '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">',
    array_keys($fields),
    $fields
));
?>
<section class="queue<?php echo $queue['search'] === '' ? '' : ' is-searching'; ?>" aria-labelledby="queueTitle">
    <div class="queue-head">
        <h1 id="queueTitle" tabindex="-1"><?php echo e($queue['title']); ?></h1>
        <button type="button" id="queueFind" aria-label="<?php echo e($queue['label']); ?>" aria-controls="queueSearch"><?php echo icon('search'); ?></button>

        <form class="queue-search" id="queueSearch" role="search" action="<?php echo e($queue['path']); ?>">
            <?php echo $hidden($queue['keep']), icon('search'); ?>
            <input type="search" name="search" value="<?php echo e($queue['search']); ?>" maxlength="100" placeholder="<?php echo 'Search ', e(lcfirst($queue['title'])); ?>" aria-label="<?php echo e($queue['label']); ?>" autocomplete="off" enterkeyhint="search">
            <button type="button" id="queueClear" aria-label="Clear search"><?php echo icon('close'); ?></button>
        </form>
    </div>

    <div class="queue-tools" id="queueTools">
        <?php if ($queue['search'] === ''): ?>
            <nav class="queue-tabs" aria-label="<?php echo e($queue['title']); ?>">
                <?php foreach ($queue['tabs'] as $words => [$address, $isThis]): ?>
                    <a href="<?php echo e($address); ?>"<?php echo $isThis ? ' aria-current="true"' : ''; ?>><?php echo e($words); ?></a>
                <?php endforeach; ?>
            </nav>
        <?php else: ?>
            <p class="queue-found"><?php echo e($queue['found']); ?></p>
        <?php endif; ?>

        <?php if (isset($queue['filter'])): ?>
            <form class="queue-filter" action="<?php echo e($queue['path']); ?>">
                <?php echo $hidden(array_diff_key($queue['keep'], [$queue['filter']['name'] => '']) + array_filter(['search' => $queue['search']])); ?>
                <select name="<?php echo e($queue['filter']['name']); ?>" id="queueFilter" aria-label="<?php echo e($queue['filter']['label']); ?>" autocomplete="off" data-pick="all">
                    <?php foreach ($queue['filter']['options'] as $value => $words): ?>
                        <option value="<?php echo e($value); ?>"<?php echo $value === $queue['filter']['value'] ? ' selected' : ''; ?>><?php echo e($words); ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button>Show</button></noscript>
            </form>
        <?php endif; ?>
    </div>

    <div class="queue-list">
        <div id="queueRows">
            <?php if ($queue['rows']): ?>
                <ul>
                    <?php foreach ($queue['rows'] as $row): ?>
                        <li class="queue-item">
                            <a class="queue-row" href="<?php echo e($row['href']); ?>" data-id="<?php echo (int) $row['id']; ?>"<?php echo $row['isOpen'] ? ' aria-current="true"' : ''; ?>>
                                <strong><?php echo e($row['title']); ?></strong>
                                <span class="queue-when<?php echo $row['isLate'] ? ' is-late' : ''; ?>"><?php echo e($row['when']); ?></span>
                                <span class="queue-words"><?php echo e($row['words']); ?></span>
                                <span class="queue-about"><?php echo e($row['about']); ?></span>
                                <?php if (isset($row['open'])): ?>
                                    <span class="queue-open"><?php echo e($row['open']); ?></span>
                                <?php endif; ?>
                            </a>
                            <?php if (isset($row['undo'])): ?>
                                <form class="queue-undo" method="post" action="<?php echo e($queue['path']); ?>" data-decide data-name="<?php echo e($row['undo']['name']); ?>">
                                    <?php echo csrfField(), $hidden($row['undo']['fields']); ?>
                                    <button type="submit" name="action" value="<?php echo e($row['undo']['action']); ?>"<?php echo isset($row['undo']['ask']) ? ' data-ask="' . e(json_encode($row['undo']['ask'])) . '"' : ''; ?>><?php echo e($row['undo']['words']); ?><span class="visually-hidden">, <?php echo e($row['title']); ?></span></button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($queue['more'] !== ''): ?>
                    <a class="btn btn-quiet queue-more" href="<?php echo e($queue['more']); ?>">Show more</a>
                <?php endif; ?>
            <?php else: ?>
                <div class="empty-card">
                    <h2><?php echo e($queue['empty']['title']); ?></h2>
                    <p><?php echo e($queue['empty']['text']); ?></p>
                    <?php if ($queue['empty']['button']): ?>
                        <a class="btn btn-main" href="<?php echo e($queue['empty']['button'][1]); ?>"><?php echo e($queue['empty']['button'][0]); ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <p class="visually-hidden" role="status" id="queueSaid"></p>
</section>
