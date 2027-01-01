<?php
// Whether customers can see an expert, and whether that expert takes new requests, for the
// Dashboard and for My services.

// What an expert reads until an admin has approved them (see expertApproval in db.php)
function accountNotice(array $account): string
{
    return match ($account['approval_status']) {
        'approved' => '',
        'pending'  => '<p class="work-status"><strong>Your expert profile is being reviewed.</strong> Customers will see your services once it’s approved, usually within 1-2 working days.</p>',
        default    => '<p class="work-status"><strong>Your expert application wasn’t approved.</strong> '
            . ($account['rejection_reason'] ? 'Reason: ' . e($account['rejection_reason']) . '. ' : '')
            . 'Your services stay hidden from customers. If you think this is a mistake, please <a href="pages/contact.php">contact us</a>.</p>',
    };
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
                <label><span class="dot is-on"></span> Taking new requests <input type="radio" name="availability" value="resume" aria-describedby="resumeText"></label>
                <label><span class="dot"></span> Not taking new requests <input type="radio" name="availability" value="pause" aria-describedby="pauseText"></label>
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
