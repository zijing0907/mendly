<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, checks the CSRF token
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/experts.php';
/** @var mysqli $conn */

// The heart of an expert, on Find experts and on their profile: save=4 saves the expert,
// unsave=4 takes them out again, also on Saved, where undo=1 puts them back in their old place. The
// script of the page (assets/js/experts.js, expert-profile.js, wishlist.js) gets JSON and stays there.
//
// As a form it is for a visitor who has to log in first, and for browsers without scripts.
// list is the address of the list or the profile to come back to, and join=1 asks for a new
// account.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/experts.php');
}
$isSaved  = !isset($_POST['unsave']);
$expertId = (int) filter_var($_POST[$isSaved ? 'save' : 'unsave'] ?? 0, FILTER_VALIDATE_INT);

if (wantsJson()) {
    answerJson(function () use ($conn, $expertId, $isSaved): array {
        saveExpert($conn, sentBy('customer'), $expertId, $isSaved, isset($_POST['undo']));
        return ['saved' => $isSaved];
    });
}

$address          = is_string($_POST['list'] ?? null) ? $_POST['list'] : '';
[$profile, $from] = profileAt($address);
$list             = $profile ? profileUrl($profile, $from) : expertsUrl(choicesAt($address));
if (currentRole() === 'guest' && $expertId > 0) {
    // They come back to it, and then the expert is saved (pageAfterLogin in includes/auth.php)
    $_SESSION['wish'] = [$expertId, 'save-expert', $list];
    redirect(isset($_POST['join']) ? 'pages/create-account.php' : 'pages/login.php?then=save-expert');
}
saveAndReturn($conn, $expertId, $isSaved);
redirect($list);
