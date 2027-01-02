<?php
// Whether customers can see an expert, and whether that expert takes new requests, for the
// Dashboard, My services and My account.
require_once __DIR__ . '/own-application.php';

// What these pages need to know of an account. "steps" is what has happened to its application, as
// long as that isn't decided.
function accountState(mysqli $conn, int $expertId): array
{
    $account = allRows($conn, 'SELECT approval_status, rejection_reason, accepting_requests FROM experts WHERE expert_id = ?', [$expertId])[0];
    return $account + ['steps' => $account['approval_status'] === 'pending' ? applicationSteps($conn, $expertId) : []];
}

// What an expert reads until an admin has approved them (see expertApproval in db.php). $isLinked
// leads to what they have sent (pages/application.php).
function accountNotice(array $account, bool $isLinked = true): string
{
    return match ($account['approval_status']) {
        'approved' => '',
        'pending'  => waitingNotice($account['steps'], $isLinked),
        default    => '<p class="work-status"><strong>Your expert application wasn’t approved.</strong> '
            . ($account['rejection_reason'] ? 'Reason: ' . e($account['rejection_reason']) . '. ' : '')
            . 'Your services stay hidden from customers. If you think this is a mistake, please <a href="pages/contact.php">contact us</a>.</p>',
    };
}

// While they wait: that it takes a little, or what an admin needs from them first
function waitingNotice(array $steps, bool $isLinked): string
{
    $request = openRequest($steps);
    if ($request) {
        return '<div class="work-status">
            <p><strong>We need a few details before we can decide.</strong> Customers will see your services once your profile is approved.</p>
            <p class="asked-for">' . e($request['note']) . '</p>
            <a class="btn btn-main" href="pages/application.php">Send details</a>
        </div>';
    }
    // An email about a decision that an admin has taken back is still in their inbox
    $last = array_values(array_filter(array_reverse($steps), fn(array $step): bool => (bool) $step['is_emailed']))[0]['action'] ?? '';
    $sent = $isLinked ? '<a href="pages/application.php">the details you sent</a>' : 'the details you sent';
    return '<p class="work-status"><strong>Your expert profile is being reviewed.</strong> '
        . (lastDetails($steps) ? "We have $sent. " : '')
        . (in_array($last, ['approved', 'rejected'], true) ? 'We’re looking at it again, so please ignore our last email about it. ' : '')
        . 'Customers will see your services once it’s approved, usually within 1-2 working days.</p>';
}

// The button for taking new requests, or a break, and the question that it opens
// (assets/js/availability.js). Only an expert whom customers can see has it. It is about the
// expert: a service that is hidden stays hidden when they go on.
const BREAK_WORDS = 'Customers can still see your services and message you. Your open requests carry on.';

function availabilityButton(bool $isOpen): string
{
    return '<button type="button" class="availability" data-availability="' . ($isOpen ? 'resume' : 'pause') . '" aria-haspopup="dialog">
        <span class="dot' . ($isOpen ? ' is-on' : '') . '"></span> ' . ($isOpen ? 'Taking new requests' : 'Not taking new requests') . ' ' . icon('chevron-down') . '
    </button>';
}

function availabilitySheet(): string
{
    return '<dialog class="sheet work-sheet" id="availabilitySheet" aria-labelledby="availabilityTitle">
        <div class="sheet-head">
            <h2 id="availabilityTitle">New requests</h2>
            <button type="button" data-close aria-label="Close">' . icon('close') . '</button>
        </div>
        <form class="sheet-body" id="availabilityForm" method="dialog">
            <div class="availability-choices" role="radiogroup" aria-labelledby="availabilityTitle">
                <label><span class="dot is-on"></span> Taking new requests <input type="radio" class="radio" name="availability" value="resume" aria-describedby="resumeText"></label>
                <label><span class="dot"></span> Not taking new requests <input type="radio" class="radio" name="availability" value="pause" aria-describedby="pauseText"></label>
            </div>
            <p id="resumeText">Customers can send you new requests.</p>
            <p id="pauseText">' . BREAK_WORDS . '</p>
            <p class="message message-error" role="alert" hidden></p>
            <div class="sheet-actions">
                <button type="submit" class="btn btn-main">Save</button>
            </div>
        </form>
    </dialog>';
}
