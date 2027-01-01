<?php
require_once __DIR__ . '/../includes/helpers.php';     // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/dashboard.php';   // what waits for the expert
/** @var mysqli $conn */

// Where an expert starts: the requests that need a quote, the repairs to start or to finish, and
// the customers who wait for a reply. A part without anything to do isn't there. Whatever
// changes meanwhile shows by itself: dashboard.js takes #work from this page again.
$expertId    = requireRole('expert');
$currentPage = 'dashboard';
$firstName   = firstName($_SESSION['full_name']);

try {
    $account = allRows($conn, 'SELECT approval_status, rejection_reason, accepting_requests FROM experts WHERE expert_id = ?', [$expertId])[0];
    $work    = expertWork($conn, $expertId);
} catch (RuntimeException $problem) {
    error_log('Mendly: ' . $problem->getMessage());
    http_response_code(500);
    $work = null;   // never an empty list, because that would say there is nothing to do
}

$isLive    = $work && $account['approval_status'] === 'approved';
$isOpen    = $isLive && $account['accepting_requests'];
$toRequest = fn(array $request, string $more = ''): string => workAddress((int) $request['request_id'], $more);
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
    <title>Dashboard | Mendly</title>
    <meta name="description" content="Your requests, repairs and messages on Mendly.">
    <!-- Fetch the fonts early so the headings don't change shape while loading -->
    <link rel="preload" href="assets/fonts/besley-latin.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/public-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
    <?php foreach (['global', 'base', 'home-shared', 'details-shared', 'request-dialogs', 'dashboard'] as $style): ?>
        <link rel="stylesheet" href="<?php echo asset("assets/css/$style.css"); ?>">
    <?php endforeach; ?>
</head>

<body>

<?php include __DIR__ . '/../includes/home-header.php'; ?>

<main id="main-content" class="details dashboard">
    <div id="work">
        <div class="work-head">
            <h1 tabindex="-1"><?php echo $work && $work['isNew'] ? 'Welcome' : 'Welcome back'; ?>, <?php echo e($firstName); ?></h1>
            <?php if ($isLive): ?>
                <button type="button" class="availability" data-availability="<?php echo $isOpen ? 'resume' : 'pause'; ?>" aria-haspopup="dialog">
                    <span class="dot<?php echo $isOpen ? ' is-on' : ''; ?>"></span>
                    <?php echo $isOpen ? 'Taking new requests' : 'Not taking new requests'; ?>
                    <?php echo icon('chevron-down'); ?>
                </button>
            <?php endif; ?>
        </div>

        <?php if (!$work): ?>
            <div class="work-note">
                <h2>Your work didn’t load</h2>
                <p>Nothing is lost. Check your connection, then try again.</p>
                <div class="note-buttons">
                    <a class="btn btn-main" href="pages/dashboard.php">Try again</a>
                </div>
            </div>
        <?php elseif ($account['approval_status'] === 'pending'): ?>
            <p class="work-status"><strong>Your expert profile is being reviewed.</strong> Customers will see your services once it’s approved, usually within 1-2 working days.</p>
        <?php elseif (!$isLive): ?>
            <p class="work-status">
                <strong>Your expert application wasn’t approved.</strong>
                <?php echo $account['rejection_reason'] ? 'Reason: ' . e($account['rejection_reason']) . '.' : ''; ?>
                Your services stay hidden from customers. If you think this is a mistake, please <a href="pages/contact.php">contact us</a>.
            </p>
        <?php endif; ?>

        <?php if ($work && $work['quotes']): ?>
            <section aria-labelledby="quotesTitle">
                <h2 id="quotesTitle">Needs your quote</h2>
                <ul class="work-list" role="list">
                    <?php foreach ($work['quotes'] as $request): ?>
                        <?php
                        $last         = $request['quotations'][0] ?? null;   // the customer has declined it
                        $photos       = count($request['photos']);
                        $photos       = ($photos ?: 'no') . ($photos === 1 ? ' photo' : ' photos');
                        [$when, $look] = neededInWords($request);
                        ?>
                        <li class="work-row" id="quote-<?php echo (int) $request['request_id']; ?>">
                            <div class="row-words">
                                <h3><a href="<?php echo $toRequest($request); ?>"><?php echo e(itemName($request)); ?></a></h3>
                                <p class="row-text"><?php echo e(excerpt((string) $request['repair_description'])); ?></p>
                                <p class="row-more"><?php echo e($request['customer_name']); ?><span class="on-phone">, <?php echo $photos; ?></span></p>
                                <?php if ($last): ?>
                                    <p class="row-more">Your quote of <?php echo ringgit((float) $last['total']); ?> was declined.</p>
                                <?php endif; ?>
                            </div>
                            <p class="row-facts">
                                <strong<?php echo $look; ?>><?php echo $when; ?></strong>
                                <span class="on-wide"><?php echo ucfirst($photos); ?>, sent <?php echo daySince((int) $request['submitted_time']); ?></span>
                            </p>
                            <a class="btn btn-main" href="<?php echo e($toRequest($request, '&quote=1')); ?>"><?php echo $last ? 'Change quote' : 'Write quote'; ?><span class="visually-hidden"> for <?php echo e(itemName($request)); ?></span></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if ($work && $work['repairs']): ?>
            <section aria-labelledby="repairsTitle">
                <h2 id="repairsTitle">Your repairs</h2>
                <ul class="work-list" role="list">
                    <?php foreach ($work['repairs'] as $request): ?>
                        <?php
                        $ask           = questionBefore($request);
                        [$when, $look] = neededInWords($request);
                        ?>
                        <li class="work-row has-photo" id="repair-<?php echo (int) $request['request_id']; ?>">
                            <img src="<?php echo e($request['photo']); ?>" alt="" width="208" height="133">
                            <div class="row-words">
                                <h3><a href="<?php echo $toRequest($request); ?>"><?php echo e(itemName($request)); ?></a></h3>
                                <p class="row-text"><?php echo e(excerpt((string) $request['repair_description'])); ?></p>
                                <p class="row-more"><?php echo e($request['customer_name']); ?></p>
                            </div>
                            <p class="row-facts">
                                <strong<?php echo $look; ?>><?php echo $when; ?></strong>
                                <span><?php echo e(termsInWords($request)); ?></span>
                            </p>
                            <button type="button" class="btn btn-main" aria-haspopup="dialog"
                                data-request="<?php echo (int) $request['request_id']; ?>"
                                data-status="<?php echo $ask['status']; ?>"<?php echo $ask['talk'] ? ' data-talk' : ''; ?>
                                data-title="<?php echo e($ask['title']); ?>"
                                data-text="<?php echo e($ask['text']); ?>"
                                data-yes="<?php echo $ask['yes']; ?>"
                                data-first="<?php echo e(firstName($request['customer_name'])); ?>"><?php echo $ask['button']; ?><span class="visually-hidden">: <?php echo e(itemName($request)); ?></span></button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if ($work && $work['replies']): ?>
            <section aria-labelledby="repliesTitle">
                <h2 id="repliesTitle">Waiting for your reply</h2>
                <ul class="work-list" role="list">
                    <?php foreach ($work['replies'] as $talk): ?>
                        <?php
                        $sent  = (int) $talk['sent_at'];
                        $since = daySince($sent);
                        ?>
                        <li class="work-row" id="reply-<?php echo (int) $talk['conversation_id']; ?>">
                            <div class="row-words">
                                <h3><?php echo e($talk['customer_name']); ?></h3>
                                <p class="row-text"><?php echo e(previewOf($talk, 'expert')); ?></p>
                            </div>
                            <p class="row-facts">
                                <strong><?php echo e($talk['about']); ?></strong>
                                <span><?php echo $since === 'today' ? malaysianTime("@$sent")->format('g:i a') : ucfirst($since); ?></span>
                            </p>
                            <a class="btn btn-quiet" href="pages/messages.php?<?php echo str_replace('-', '=', conversationKey($talk, 'expert')); ?>">Reply<span class="visually-hidden"> to <?php echo e($talk['customer_name']); ?> about <?php echo e($talk['about']); ?></span></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <?php if ($work && $work['isEmpty'] && $work['isNew']): ?>
            <div class="work-note">
                <h2>No requests yet</h2>
                <p>Customers choose you by the photos and prices on your services, so check those first.</p>
                <div class="note-buttons">
                    <a class="btn btn-main" href="pages/my-services.php">Check my services</a>
                    <a class="btn btn-quiet" href="pages/expert-profile.php?id=<?php echo $expertId; ?>">See my page as a customer</a>
                </div>
            </div>
        <?php elseif ($work && $work['isEmpty']): ?>
            <div class="work-note">
                <h2>You’re all caught up</h2>
                <p>New requests and messages will show here.</p>
            </div>
        <?php endif; ?>

        <?php if ($work && ($last = $work['last'])): ?>
            <section aria-labelledby="lastTitle">
                <h2 id="lastTitle">Your last repair</h2>
                <ul class="work-list" role="list">
                    <li class="work-row has-photo">
                        <img src="<?php echo e($last['photo']); ?>" alt="" width="208" height="133">
                        <div class="row-words">
                            <h3><a href="<?php echo $toRequest($last); ?>"><?php echo e(itemName($last)); ?></a></h3>
                            <p class="row-more"><?php echo e($last['customer_name']); ?></p>
                        </div>
                        <p class="row-facts">
                            <strong>Completed<?php echo $last['completed_time'] ? ' ' . dayInShort(malaysianTime("@{$last['completed_time']}")) : ''; ?></strong>
                            <span><?php echo $last['quoted_price'] === null ? '' : ringgit((float) $last['quoted_price']); ?></span>
                        </p>
                    </li>
                </ul>
            </section>
        <?php endif; ?>
    </div>

    <!-- 1. Before a repair is started or finished. dashboard.js fills it in. -->
    <dialog class="sheet work-sheet" id="stepSheet" aria-labelledby="stepTitle" aria-describedby="stepText">
        <div class="sheet-head">
            <h2 id="stepTitle"></h2>
            <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
        </div>
        <form class="sheet-body" id="stepForm" method="dialog">
            <p id="stepText"></p>
            <p class="message message-error" role="alert" hidden></p>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-main"></button>
                <button type="button" class="btn btn-quiet" id="stepLater" data-close>Not yet</button>
                <a class="btn btn-quiet" id="stepTalk" href="pages/messages.php"></a>
            </div>
        </form>
    </dialog>

    <?php if ($isLive): ?>
        <!-- 2. Taking new requests, or a break: the same as on My Services -->
        <dialog class="sheet work-sheet" id="availabilitySheet" aria-labelledby="availabilityTitle">
            <div class="sheet-head">
                <h2 id="availabilityTitle">New requests</h2>
                <button type="button" data-close aria-label="Close"><?php echo icon('close'); ?></button>
            </div>
            <form class="sheet-body" id="availabilityForm" method="dialog">
                <div class="availability-choices" role="radiogroup" aria-labelledby="availabilityTitle">
                    <label><span class="dot is-on"></span> Taking new requests <input type="radio" name="availability" value="resume" aria-describedby="resumeText"></label>
                    <label><span class="dot"></span> Not taking new requests <input type="radio" name="availability" value="pause" aria-describedby="pauseText"></label>
                </div>
                <p id="resumeText">Customers can send you new requests.</p>
                <p id="pauseText">Customers will see that you’re taking a break. Your current requests and repairs stay open.</p>
                <p class="message message-error" role="alert" hidden></p>
                <div class="sheet-actions">
                    <button type="submit" class="btn btn-main">Save</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>
</main>

<div class="toasts"><div role="status"></div></div>

<?php include __DIR__ . '/../includes/home-footer.php'; ?>

<script src="<?php echo asset('assets/js/tools.js'); ?>"></script>
<script src="<?php echo asset('assets/js/sheet.js'); ?>"></script>
<script src="<?php echo asset('assets/js/dashboard.js'); ?>"></script>

</body>

</html>
