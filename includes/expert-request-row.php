<?php
// One request in the list of an expert (pages/my-requests-expert.php). The page sets $request
// (a row of requestsOfExpert) and $openId, the request whose details are open.
$number = (int) $request['request_id'];
$item   = itemName($request);
$first  = firstName($request['customer_name']);
$state  = $request['state'];
$stage  = REQUEST_STATES[$state]['stage'];
$kind   = workKind($request);
$about  = aboutWork($request);
$chat   = "pages/messages.php?request=$number";
$talk   = $request['customer_is_gone'] ? 'View messages' : "Message $first";
$price  = $request['quoted_price'];
[$badge, $badgeLook]  = WORK_KINDS[$kind];
[$when, $look, $more] = rowFacts($request);

// The button for the next step: what it does, and its words. Where nothing is to be done, it
// leads to the details first, and there or for a completed repair to the customer.
[$act, $words] = match ($kind) {
    'needs'     => ['quote', 'Write quote'],
    'declined'  => ['quote', 'Change quote'],
    'send'      => ['send', 'Mark as sent'],
    'sent'      => ['details', 'View quote'],
    'cancelled',
    'refused'   => ['details', 'View details'],
    'completed' => ['talk', $talk],
    default     => ['step', $about['request']['step']['button']],
};
$hasTalkButton = in_array($act, ['details', 'talk'], true);

// Its last quote, and the arrangement for the way back
$last = $request['quotations'][0] ?? null;
$wish = $request['wish'];
$day  = fn(?string $date): ?string => $date === null ? null : malaysianTime($date)->format('j M Y');

// What is known of the repair. What a phone already says in the head of the row ($inHead) isn't
// repeated there.
$facts = array_filter([
    'Submitted'       => $request['submitted_time'] ? shortDay((int) $request['submitted_time']) : null,
    'Completed'       => $state === 'completed' && $request['completed_time'] ? shortDay((int) $request['completed_time']) : null,
    'Handover'        => HANDOVER_METHODS[$request['handover_method'] ?? ''][0] ?? null,
    'Needed by'       => $day($request['preferred_date']),
    'Agreed quote'    => $request['was_agreed'] && $price !== null ? ringgit((float) $price) : null,
    'Previous quote'  => $kind === 'declined' ? ringgit((float) $last['total']) : null,
    'Estimated time'  => $last && $kind !== 'sent' ? durationText($last['estimated_duration']) : null,
    'Collection'      => $wish ? implode(', ', array_filter([COLLECTION_METHODS[$wish['method']][0], $day($wish['preferred_date'])])) : null,
    'Arrangement'     => $wish && $state === 'ready' ? arrangementState($wish, 'expert', ['customer' => $first]) : null,
    'Courier'         => $wish['courier_name'] ?? null,
    'Tracking number' => $wish['tracking_number'] ?? null,
    'Brand'           => $request['brand'],
    'Service'         => $request['title'],
], fn(?string $text): bool => trim((string) $text) !== '');
$inHead = match ($kind) {
    'accepted', 'progress', 'collect' => ['Needed by', 'Agreed quote', 'Handover'],
    'send', 'away'                    => ['Needed by', 'Agreed quote'],
    'completed'                       => ['Completed', 'Agreed quote'],
    default                           => ['Needed by', 'Previous quote'],
};

$description = trim((string) $request['repair_description']);
$notes       = trim((string) $request['additional_notes']);
?>
<article class="request-row<?php echo $kind === 'sent' || $kind === 'declined' ? ' has-answer' : ($stage === null ? ' is-over' : ''); ?>" id="request-<?php echo $number; ?>" aria-labelledby="item-<?php echo $number; ?>" data-about="<?php echo e(json_encode($about, JSON_INVALID_UTF8_SUBSTITUTE)); ?>">
    <!-- The customer's own photo, or else one of such an item or of the service -->
    <img class="row-photo" src="<?php echo e($request['photo']); ?>" alt="" width="360" height="266" loading="lazy">

    <div class="row-words">
        <h2 id="item-<?php echo $number; ?>"><?php echo e($item); ?></h2>
        <?php if ($description !== ''): ?>
            <p class="row-text"><?php echo e(excerpt($description)); ?></p>
        <?php endif; ?>
        <p class="row-person"><?php echo e($request['customer_name']); ?></p>
    </div>

    <div class="row-state">
        <p class="badge badge-<?php echo $badgeLook; ?>"><?php echo $badge; ?></p>
        <p class="row-when"><?php echo $when === '' ? '' : "<strong$look>$when</strong> "; ?><?php echo $more === '' ? '' : '<span>' . e($more) . '</span>'; ?></p>
    </div>

    <div class="row-do">
        <?php if ($act !== 'talk'): ?>
            <button type="button" class="btn <?php echo $act === 'details' ? 'btn-quiet' : 'btn-main'; ?> row-cta" data-act="<?php echo $act; ?>"<?php echo $act === 'details' ? " aria-expanded=\"false\" aria-controls=\"details-$number\"" : ' aria-haspopup="dialog"'; ?>><?php echo $words; ?><span class="visually-hidden">: <?php echo e($item); ?></span></button>
        <?php endif; ?>
        <?php if ($hasTalkButton): ?>
            <a class="btn btn-quiet row-cta" href="<?php echo $chat; ?>"><span><?php echo e($talk); ?></span><span class="visually-hidden"> about <?php echo e($item); ?></span></a>
        <?php endif; ?>
        <button type="button" class="row-toggle" aria-expanded="<?php echo $number === $openId ? 'true' : 'false'; ?>" aria-controls="details-<?php echo $number; ?>"><span><?php echo $number === $openId ? 'Hide details' : 'Details'; ?></span><span class="visually-hidden"> of <?php echo e($item); ?></span> <?php echo icon('chevron-down'); ?></button>
    </div>

    <div class="row-details" id="details-<?php echo $number; ?>">
        <div class="row-progress">
            <?php if ($stage === null): ?>
                <!-- It went no further, so there are no stages -->
                <h3><?php echo e(endingInWords($request, 'expert')); ?></h3>
                <?php if ($request['cancelled_time']): ?>
                    <p>On <?php echo shortDay((int) $request['cancelled_time']); ?>.</p>
                <?php endif; ?>
                <?php if ($request['cancel_reason'] !== null): ?>
                    <p>Your reason: <?php echo nl2br(e($request['cancel_reason'])); ?></p>
                <?php endif; ?>
            <?php else: ?>
                <?php include __DIR__ . '/repair-stages.php'; ?>
            <?php endif; ?>
        </div>

        <div class="row-columns">
            <?php if ($description . $notes !== '' || $request['photos']): ?>
                <div class="row-needs">
                    <h3><?php echo $stage === null || $state === 'completed' ? 'The request' : 'What ' . e($first) . ' needs'; ?></h3>
                    <?php if ($description !== ''): ?>
                        <p><?php echo nl2br(e($description)); ?></p>
                    <?php endif; ?>
                    <?php if ($notes !== ''): ?>
                        <p class="row-notes"><?php echo nl2br(e($notes)); ?></p>
                    <?php endif; ?>
                    <?php if ($request['photos']): ?>
                        <!-- my-requests-expert.js opens them in full screen -->
                        <ul class="card-photos" role="list">
                            <?php foreach ($request['photos'] as $i => $file): ?>
                                <li><a href="<?php echo e($file); ?>" target="_blank" rel="noopener"><img src="<?php echo e($file); ?>" alt="Enlarge photo <?php echo $i + 1; ?> of <?php echo count($request['photos']); ?>" width="452" height="294" loading="lazy"></a></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php
                        $lightbox = ['name' => $item, 'photos' => array_fill_keys($request['photos'], '')];
                        include __DIR__ . '/lightbox.php';
                        ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="row-more">
                <?php if ($kind === 'sent'): ?>
                    <div class="row-answer">
                        <h3>Waiting for <?php echo e($first); ?></h3>
                        <p>You can start once <?php echo e($first); ?> accepts.</p>
                        <dl class="rows">
                            <?php foreach ($last['items'] as $part): ?>
                                <div><dt><?php echo e($part['description']); ?></dt> <dd><?php echo ringgit((float) $part['amount']); ?></dd></div>
                            <?php endforeach; ?>
                            <div><dt>Total</dt> <dd><?php echo ringgit((float) $last['total']); ?></dd></div>
                            <?php if (durationText($last['estimated_duration']) !== ''): ?>
                                <div><dt>Time</dt> <dd><?php echo e(durationText($last['estimated_duration'])); ?></dd></div>
                            <?php endif; ?>
                        </dl>
                    </div>
                <?php elseif ($kind === 'declined'): ?>
                    <div class="row-answer">
                        <?php if ($last['decline_reason'] !== null): ?>
                            <div class="quote-words">
                                <h3>Note from <?php echo e($first); ?></h3>
                                <p><?php echo e($last['decline_reason']); ?></p>
                            </div>
                        <?php else: ?>
                            <p><?php echo e($first); ?> gave no reason. You can ask in your chat, or change your quote.</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="row-facts">
                    <h3>Repair details</h3>
                    <dl class="rows">
                        <?php foreach ($facts as $name => $text): ?>
                            <div<?php echo in_array($name, $inHead, true) ? ' class="in-head"' : ''; ?>><dt><?php echo $name; ?></dt> <dd><?php echo e($text); ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                </div>

                <div class="row-links">
                    <?php if (!$hasTalkButton): ?>
                        <a class="details-link row-talk" href="<?php echo $chat; ?>"><?php echo icon('message'); ?><span><?php echo e($talk); ?></span></a>
                    <?php endif; ?>
                    <div class="row-ways">
                        <?php if ($kind === 'sent'): ?>
                            <button type="button" class="details-link" data-act="quote" aria-haspopup="dialog"><span>Change quote</span></button>
                        <?php elseif ($last): ?>
                            <button type="button" class="details-link" data-act="view" aria-haspopup="dialog"><span>View quote</span></button>
                        <?php endif; ?>
                        <?php if ($state === 'ready'): ?>
                            <button type="button" class="details-link" data-act="<?php echo $wish ? 'plan' : 'collect'; ?>" aria-haspopup="dialog"><span><?php echo $wish ? 'View arrangement' : 'Suggest a collection'; ?></span></button>
                        <?php endif; ?>
                        <?php if ($about['request']['review']): ?>
                            <a class="details-link" href="<?php echo e($about['request']['review']['href']); ?>"><span>View review</span></a>
                        <?php endif; ?>
                        <?php if (in_array($request['status'] ?: 'Pending', EXPERT_CAN_REFUSE, true)): ?>
                            <button type="button" class="details-link row-no" data-act="refuse" aria-haspopup="dialog"><span><?php echo $state === 'accepted' ? 'Cancel repair' : 'Decline request'; ?></span></button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</article>
