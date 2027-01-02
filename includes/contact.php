<?php
// What somebody writes on the Contact page (pages/contact.php). actions/process-inquiry.php saves
// it, and admins find it in admin/inquiries.php, where a new one waits.

// The values of inquiries.subject_type, in the order of the list
const INQUIRY_TOPICS = ['Question', 'Suggestion', 'Complaint'];

const INQUIRY_LENGTH = 1000;

// Checks the form and saves it. Returns the email that the answer will go to.
function sendInquiry(mysqli $conn): array
{
    $name    = sentText('full_name');
    $email   = sentText('email');
    $topic   = sentText('subject_type');
    $message = sentText('message');

    // The page has the same rules (assets/js/contact.js)
    $mistakes = array_filter([
        'full_name'    => $name === '' ? 'Enter your full name.' : (isFullName($name) ? '' : INVALID_NAME_MESSAGE),
        'email'        => isEmailAddress($email) && strlen($email) <= 100 ? '' : 'Enter a valid email address.',
        'subject_type' => in_array($topic, INQUIRY_TOPICS, true) ? '' : 'Choose a topic.',
        'message'      => $message === '' ? 'Tell us how we can help.'
            : (mb_strlen($message) > INQUIRY_LENGTH ? 'Keep your message within ' . number_format(INQUIRY_LENGTH) . ' characters.' : ''),
    ]);
    if ($mistakes) {
        throw new Refusal('Please check the form.', 422, ['errors' => $mistakes]);
    }

    // The same words once more within ten minutes: a second click, or another try because the first
    // answer got lost on its way. They are saved already.
    $print = hash('sha256', json_encode([$name, $email, $topic, $message]));
    [$last, $time] = $_SESSION['last_inquiry'] ?? ['', 0];
    if ($print !== $last || time() - $time > 600) {
        runSql(
            $conn,
            'INSERT INTO inquiries (full_name, email, user_type, subject_type, message) VALUES (?, ?, ?, ?, ?)',
            [$name, $email, inquirySender($conn, $email), $topic, $message]
        );
        $_SESSION['last_inquiry'] = [$print, time()];
    }
    return ['email' => $email];
}

// For inquiries.user_type. Whoever is logged in is what their login says, whatever email they
// want the answer at. A guest can have an account too, with the same email.
function inquirySender(mysqli $conn, string $email): string
{
    if (currentRole() !== 'guest') {
        return ucfirst(currentRole());
    }
    if (allRows($conn, 'SELECT customer_id FROM customers WHERE email = ?', [$email])) {
        return 'Customer';
    }
    return allRows($conn, 'SELECT expert_id FROM experts WHERE email = ?', [$email]) ? 'Expert' : 'Guest';
}

// The name and email of whoever is logged in, to begin with
function inquiryStart(mysqli $conn): array
{
    $sql = match (currentRole()) {
        'customer' => 'SELECT full_name, email FROM customers WHERE customer_id = ?',
        'expert'   => 'SELECT full_name, email FROM experts WHERE expert_id = ?',
        default    => '',
    };
    return $sql ? allRows($conn, $sql, [(int) $_SESSION['user_id']])[0] ?? [] : [];
}
