<?php
// One request on My requests (pages/my-requests.php). The page sets $request (a row of
// requestsOfCustomer), $itsTab and $itsWords for my-requests.js, $isShown, and $openId, the
// request whose details are open.
$number    = (int) $request['request_id'];
$item      = $request['item_name'];
$expert    = $request['expert_name'];
$firstName = $request['first_name'];
$state     = $request['state'];
$isPending = $state === 'awaiting' || $state === 'quoted';
$isOver    = $state === 'completed' || $state === 'cancelled';
$isOpen    = $number === $openId;
['name' => $badge, 'icon' => $badgeIcon, 'stage' => $stage, 'turn' => $turn] = REQUEST_STATES[$state];

// The price: the one agreed on, or that of the quotation which waits for an answer, or else
// what the service starts at
$quotation = $request['quotations'][0] ?? null;
$agreed    = $quotation && $quotation['status'] === 'accepted' ? $quotation : null;
$price     = $isPending ? null : $request['quoted_price'];
$price   ??= $quotation && $quotation['status'] === 'sent' ? $quotation['total'] : null;
$startsAt  = $request['starting_price'] > 0 ? ringgit((float) $request['starting_price']) : 'Price on request';

// The day it is about: when it was over, if that is on record, or else when it was sent
$over = $isOver ? $request[$state . '_time'] : null;
$day  = $over ? ucfirst($state) . ' ' . shortDay((int) $over) : 'Submitted ' . shortDay((int) $request['submitted_time']);

// The button for the next step. For a repair that is only waited for, it opens the details.
$opensDetails = in_array($state, ['accepted', 'progress', 'cancelled'], true) || $state === 'awaiting' && !$request['can_write'];
$toggleWords  = $opensDetails ? ($state === 'progress' ? 'Track repair' : 'View details') : 'Details';

// The conversation about this request (chat.js)
$chat = 'data-expert-id="' . (int) $request['expert_id'] . '" data-expert-name="' . e($expert) . '" data-request-id="' . $number . '"';

// What was agreed, and what the customer would like. Whatever isn't known isn't there.
$facts = array_filter([
    'Expert'                => $expert,
    'Starting price'        => $startsAt,
    'Agreed quote'          => $price !== null && ($agreed || !$isPending && $state !== 'cancelled') ? ringgit((float) $price) : null,
    'Estimated repair time' => $agreed ? durationText($agreed['estimated_duration']) : null,
    'Preferred date'        => isset($request['preferred_date']) ? dateInWords($request['preferred_date']) : null,
    'Handover'              => HANDOVER_METHODS[$request['handover_method'] ?? ''][0] ?? null,
    'Collection'            => $request['wish'] ? collectionInWords($request['wish']) : null,
    'Payment'               => $isOver ? null : "Arrange payment with $firstName",
    'Notes'                 => $request['additional_notes'],
], fn(?string $text): bool => trim((string) $text) !== '');

// Quotations that were declined, or replaced by a later one
$earlier = array_filter($request['quotations'], fn(array $one): bool => in_array($one['status'], ['declined', 'replaced'], true));
?>
<article class="request-card" id="request-<?php echo $number; ?>" aria-labelledby="item-<?php echo $number; ?>" data-tab="<?php echo $itsTab; ?>" data-words="<?php echo e($itsWords); ?>" data-turn="<?php echo $turn; ?>" data-number="<?php echo $number; ?>"<?php echo $isShown ? '' : ' hidden'; ?>>
    <!-- The customer's own photo, or else that of the service -->
    <img class="card-photo" src="<?php echo e($request['photo']); ?>" alt="" width="336" height="270" loading="lazy">

    <div class="card-words">
        <h2 id="item-<?php echo $number; ?>"><?php echo e($item); ?></h2>
        <p><span class="card-service"><?php echo e($request['title']); ?>, </span><?php echo e($expert); ?></p>
        <p class="card-day"><?php echo $day; ?></p>
    </div>

    <div class="card-state">
        <p class="badge badge-<?php echo $state; ?>"><?php echo icon($badgeIcon); ?> <?php echo $badge; ?></p>
        <?php if ($price !== null): ?>
            <p class="card-price">Quote <strong><?php echo ringgit((float) $price); ?></strong></p>
        <?php elseif ($request['starting_price'] > 0): ?>
            <p class="card-price">From <strong><?php echo $startsAt; ?></strong></p>
        <?php else: ?>
            <p class="card-price"><?php echo $startsAt; ?></p>
        <?php endif; ?>
    </div>

    <div class="card-do">
        <?php if ($state === 'quoted'): ?>
            <button type="button" class="btn btn-main card-cta" data-review="<?php echo $number; ?>">Review quote<span class="visually-hidden">: <?php echo e($item); ?></span></button>
        <?php elseif ($state === 'ready'): ?>
            <button type="button" class="btn btn-main card-cta" data-collect="<?php echo $number; ?>" data-item="<?php echo e($item); ?>" data-expert="<?php echo e($expert); ?>" data-expert-number="<?php echo (int) $request['expert_id']; ?>" data-first-name="<?php echo e($firstName); ?>">Arrange collection<span class="visually-hidden">: <?php echo e($item); ?></span></button>
        <?php elseif ($state === 'completed'): ?>
            <a class="btn btn-quiet card-cta" href="pages/review.php#request-<?php echo $number; ?>"><?php echo $request['review_id'] ? 'View your review' : 'Write a review'; ?><span class="visually-hidden">: <?php echo e($item); ?></span></a>
        <?php elseif (!$opensDetails): ?>
            <button type="button" class="btn btn-quiet card-cta" <?php echo $chat; ?>><span>Message <?php echo e($firstName); ?></span><span class="visually-hidden"> about <?php echo e($item); ?></span></button>
        <?php endif; ?>

        <button type="button" class="<?php echo $opensDetails ? 'btn btn-quiet card-cta' : 'card-toggle'; ?>" aria-expanded="<?php echo $isOpen ? 'true' : 'false'; ?>" aria-controls="details-<?php echo $number; ?>" data-closed="<?php echo $toggleWords; ?>"><span><?php echo $isOpen ? 'Hide details' : $toggleWords; ?></span><span class="visually-hidden"> of <?php echo e($item); ?></span> <?php echo icon('chevron-down'); ?></button>
    </div>

    <div class="card-details" id="details-<?php echo $number; ?>">
        <div class="card-progress">
            <?php if ($stage === null): ?>
                <h3>This request was cancelled</h3>
                <?php if ($over): ?>
                    <p>On <?php echo shortDay((int) $over); ?>.</p>
                <?php endif; ?>
            <?php else: ?>
                <h3 id="progress-<?php echo $number; ?>">Repair progress</h3>
                <ol class="stages" role="list" aria-labelledby="progress-<?php echo $number; ?>">
                    <?php foreach (REQUEST_STAGES as $i => $name): ?>
                        <?php
                        // A repair from before there were quotations may have none on record
                        [$class, $spoken] = match (true) {
                            $i === 1 && $stage > 1 && $price === null  => ['is-unknown', ', not on record'],
                            $i < $stage || $state === 'completed'      => ['is-done', ', done'],
                            $i === $stage                              => ['is-now', ''],
                            default                                    => ['', ''],
                        };
                        ?>
                        <li class="<?php echo $class; ?>"<?php echo $i === $stage ? ' aria-current="step"' : ''; ?>><?php echo $class === 'is-done' ? icon('check') : ''; ?><span><?php echo $name; ?></span><span class="visually-hidden"><?php echo $spoken; ?></span></li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>

        <div class="card-columns">
            <div class="card-request">
                <h3>Your request</h3>
                <p><?php echo nl2br(e($request['repair_description'])); ?></p>
                <?php if (trim((string) $request['brand']) !== ''): ?>
                    <p>Brand: <?php echo e($request['brand']); ?></p>
                <?php endif; ?>

                <?php if ($request['photos']): ?>
                    <!-- my-requests.js opens them in full screen -->
                    <h3 class="photos-title">Your photos</h3>
                    <ul class="card-photos" role="list">
                        <?php foreach ($request['photos'] as $i => $file): ?>
                            <li><a href="<?php echo e($file); ?>" target="_blank" rel="noopener"><img src="<?php echo e($file); ?>" alt="Enlarge photo <?php echo $i + 1; ?> of <?php echo count($request['photos']); ?>" width="336" height="270" loading="lazy"></a></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php
                    $lightbox = ['name' => $item, 'photos' => array_fill_keys($request['photos'], '')];
                    include __DIR__ . '/lightbox.php';
                    ?>
                <?php endif; ?>
            </div>

            <div class="card-more">
                <div class="card-facts">
                    <h3>Repair details</h3>
                    <dl class="rows">
                        <!-- On a phone the card has no room for these two -->
                        <div class="on-phones"><dt>Service</dt><dd><?php echo e($request['title']); ?></dd></div>
                        <div class="on-phones"><dt>Submitted</dt><dd><?php echo shortDay((int) $request['submitted_time']); ?></dd></div>
                        <?php foreach ($facts as $name => $text): ?>
                            <div<?php echo $name === 'Expert' ? ' class="on-desktops"' : ''; ?>>
                                <dt><?php echo $name; ?></dt>
                                <dd<?php echo $name === 'Notes' ? ' class="row-text"' : ''; ?>><?php echo nl2br(e($text)); ?></dd>
                                <?php if ($name === 'Agreed quote' && $agreed && $agreed['items']): ?>
                                    <dd class="row-parts">
                                        <?php foreach ($agreed['items'] as $part): ?>
                                            <span><span><?php echo e($part['description']); ?></span> <span><?php echo ringgit((float) $part['amount']); ?></span></span>
                                        <?php endforeach; ?>
                                    </dd>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <?php foreach ($earlier as $one): ?>
                            <?php $when = $one['status'] === 'declined' ? $one['declined_at'] : $one['sent_at']; ?>
                            <div>
                                <dt><?php echo $one['status'] === 'declined' ? 'Declined quote' : 'Earlier quote'; ?></dt>
                                <dd><?php echo ringgit((float) $one['total']); ?><?php echo $when ? ', ' . shortDay((int) $when) : ''; ?></dd>
                                <?php if ($one['decline_reason'] !== null): ?>
                                    <dd class="row-parts">You wrote: <?php echo nl2br(e($one['decline_reason'])); ?></dd>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </div>

                <div class="card-links">
                    <?php if ($request['can_write'] && $state !== 'awaiting'): ?>
                        <button type="button" class="details-link" <?php echo $chat; ?>><?php echo icon('message'); ?><span>Message <?php echo e($firstName); ?></span></button>
                    <?php endif; ?>
                    <?php if ($request['is_offered']): ?>
                        <a class="details-link" href="pages/service-details.php?id=<?php echo (int) $request['service_id']; ?>"><span>View service</span><?php echo icon('arrow-right'); ?></a>
                    <?php endif; ?>
                    <?php if ($isPending): ?>
                        <!-- my-requests.js asks first -->
                        <form method="post" action="actions/cancel-request.php" class="cancel-form" data-item="<?php echo e($item); ?>" data-first-name="<?php echo e($firstName); ?>">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="request_id" value="<?php echo $number; ?>">
                            <button type="submit">Cancel request<span class="visually-hidden">: <?php echo e($item); ?></span></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if ($state === 'quoted' || $state === 'ready'): ?>
        <!-- The item, at the top of "Review quote" and "Arrange collection" -->
        <template class="card-item">
            <img src="<?php echo e($request['photo']); ?>" alt="" width="308" height="246">
            <div>
                <h3><?php echo e($item); ?></h3>
                <p><?php echo $state === 'quoted' ? e($request['title']) . ', ' : ''; ?><?php echo e($expert); ?></p>
                <?php if ($state === 'ready'): ?>
                    <p class="badge badge-ready"><?php echo icon($badgeIcon); ?> <?php echo $badge; ?></p>
                <?php endif; ?>
            </div>
        </template>
    <?php endif; ?>
    <?php if ($state === 'quoted'): ?>
        <!-- What follows in "Review quote". A quotation from before there were parts has only its total. -->
        <template class="card-quote">
            <?php if ($quotation['items']): ?>
                <h3 class="sheet-title">Repair breakdown</h3>
                <dl class="rows quote-parts">
                    <?php foreach ($quotation['items'] as $part): ?>
                        <div>
                            <dt><?php echo e($part['description']); ?></dt>
                            <dd><?php echo ringgit((float) $part['amount']); ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            <?php endif; ?>
            <p class="quote-total"><span>Total quote</span> <strong><?php echo ringgit((float) $quotation['total']); ?></strong></p>
            <dl class="rows">
                <?php if (durationText($quotation['estimated_duration']) !== ''): ?>
                    <div>
                        <dt>Estimated repair time</dt>
                        <dd><?php echo e(durationText($quotation['estimated_duration'])); ?></dd>
                    </div>
                <?php endif; ?>
                <div>
                    <dt>Payment</dt>
                    <dd>Arrange payment with <?php echo e($firstName); ?></dd>
                </div>
            </dl>
            <p class="quote-note">No payment is taken when you accept.</p>
            <p class="message message-error" role="alert" hidden></p>
            <div class="sheet-actions">
                <button type="button" class="btn btn-main" data-accept="<?php echo (int) $quotation['quotation_id']; ?>" data-request="<?php echo $number; ?>" data-first-name="<?php echo e($firstName); ?>">Accept quote</button>
                <button type="button" class="btn btn-quiet" <?php echo $chat; ?>><?php echo icon('message'); ?> <span>Message <?php echo e($firstName); ?></span></button>
                <button type="button" class="text-button" data-decline>Decline quote</button>
            </div>
        </template>
    <?php endif; ?>
</article>
