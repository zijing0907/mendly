<?php
// What the three parts of the admin area have in common (admin/*.php): who may come in, how much
// waits in each of them, and since when something has been waiting.
require_once __DIR__ . '/moderation.php';   // waitingReports(), and with it malaysianTime()

// How long an admin can take back what they have decided
const UNDO_MINUTES = 10;

// Only lets admins in, and returns which one it is. Everybody else gets to the login, and a
// script hears about it.
function requireAdmin(): int
{
    if (isset($_SESSION['admin_id'])) {
        return (int) $_SESSION['admin_id'];
    }
    if (wantsJson()) {
        answerJson(fn() => throw new Refusal('Please log in as an admin first.', 401));
    }
    redirect('admin/login.php');
}

// How much there is to do in each part, for the menu (includes/admin-nav.php)
function adminCounts(mysqli $conn): array
{
    return [
        'inquiries' => allRows($conn, "SELECT COUNT(*) AS number FROM inquiries WHERE status IN ('Pending', 'In Progress')")[0]['number'],
        'experts'   => allRows($conn, "SELECT COUNT(*) AS number FROM experts WHERE approval_status = 'pending'")[0]['number'],
        'reviews'   => waitingReports($conn),
    ];
}

// How many days ago something happened (a UNIX time), by the calendar in Malaysia
function daysSince(int $time): int
{
    return max(0, (int) malaysianTime("@$time")->setTime(0, 0)->diff(malaysianTime('today'))->format('%r%a'));
}

// How long something has been waiting: "Today", "Waiting 1 day"
function waitingTime(int $since): string
{
    $days = daysSince($since);
    return $days === 0 ? 'Today' : "Waiting $days day" . ($days === 1 ? '' : 's');
}

// "2 Jan 2027, 10:16 am"
function dayAndTime(int $time): string
{
    return malaysianTime("@$time")->format('j M Y, g:i a');
}
