<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

// Must be logged in to update a profile
if (!isset($_SESSION['user_id'])) {
    if (wantsJson()) {
        answerJson(fn() => throw new Refusal('Please log in first.', 401));
    }
    header('Location: ' . url('pages/login.php'));
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/ai.php';
require_once __DIR__ . '/../includes/locations.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url('pages/profile.php'));
    exit;
}

$userId = (int) $_SESSION['user_id'];
$role   = $_SESSION['role'] ?? 'customer';

// Experts have a page of their own, and this is its public profile
if ($role === 'expert') {
    require_once __DIR__ . '/../includes/expert-account.php';
    answerForm('profile', fn(): array => saveProfile($conn, sentBy('expert')));
}

// Collect and trim the submitted fields
$fullName = trim($_POST['fullName'] ?? '');
$email    = trim($_POST['email'] ?? '');
$phone    = trim($_POST['phone'] ?? '');
$state    = trim($_POST['state'] ?? '');
$city     = trim($_POST['city'] ?? '');

if ($fullName === '' || $email === '' || $phone === '' || $state === '' || $city === '') {
    header('Location: ' . url('pages/profile.php?profile_error=missing_fields'));
    exit;
}

if (!isFullName($fullName)) {
    header('Location: ' . url('pages/profile.php?profile_error=invalid_name'));
    exit;
}

if (!isEmailAddress($email)) {
    header('Location: ' . url('pages/profile.php?profile_error=invalid_email'));
    exit;
}

$phone = phoneNumber($phone);
if ($phone === null) {
    header('Location: ' . url('pages/profile.php?profile_error=invalid_phone'));
    exit;
}

if (!isCityInState($city, $state)) {
    header('Location: ' . url('pages/profile.php?profile_error=invalid_location'));
    exit;
}

// Check whether this email is already used by a DIFFERENT account, in
// either table (own current row is excluded from its own table's check)
$ownTableCheck   = "SELECT customer_id FROM customers WHERE email = ? AND customer_id != ?";
$otherTableCheck = "SELECT expert_id FROM experts WHERE email = ?";

$checkOwnStmt = mysqli_prepare($conn, $ownTableCheck);
mysqli_stmt_bind_param($checkOwnStmt, 'si', $email, $userId);
mysqli_stmt_execute($checkOwnStmt);
mysqli_stmt_store_result($checkOwnStmt);
$emailTaken = mysqli_stmt_num_rows($checkOwnStmt) > 0;
mysqli_stmt_close($checkOwnStmt);

if (!$emailTaken) {
    $checkOtherStmt = mysqli_prepare($conn, $otherTableCheck);
    mysqli_stmt_bind_param($checkOtherStmt, 's', $email);
    mysqli_stmt_execute($checkOtherStmt);
    mysqli_stmt_store_result($checkOtherStmt);
    $emailTaken = mysqli_stmt_num_rows($checkOtherStmt) > 0;
    mysqli_stmt_close($checkOtherStmt);
}

if ($emailTaken) {
    header('Location: ' . url('pages/profile.php?profile_error=duplicate_email'));
    exit;
}

// Only touch the photo if a new one was actually uploaded — otherwise
// keep whatever is already stored.
$avatarData = null;
$avatarMime = null;

if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {

    // Something was actually selected — if it failed to arrive at all
    // (too big for php.ini's limits, etc.), tell the user why instead
    // of silently keeping their old photo with no explanation.
    if ($_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
        $uploadErrorCode = $_FILES['avatar']['error'];

        if ($uploadErrorCode === UPLOAD_ERR_INI_SIZE || $uploadErrorCode === UPLOAD_ERR_FORM_SIZE) {
            header('Location: ' . url('pages/profile.php?profile_error=photo_too_large'));
        } else {
            header('Location: ' . url('pages/profile.php?profile_error=photo_upload_failed'));
        }
        exit;
    }

    // getimagesize() reads the actual image header bytes to confirm
    // this really is a JPEG/PNG — it's built into PHP core, unlike
    // mime_content_type()/finfo, which silently return false (and so
    // silently skip the whole upload) if the fileinfo extension isn't
    // enabled on a given machine.
    $allowedImageTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG];
    $imageInfo          = @getimagesize($_FILES['avatar']['tmp_name']);

    if ($imageInfo === false || !in_array($imageInfo[2], $allowedImageTypes, true)) {
        // Not a real JPEG/PNG (e.g. a HEIC photo straight off an
        // iPhone, or a renamed non-image file).
        header('Location: ' . url('pages/profile.php?profile_error=photo_invalid_type'));
        exit;
    }

    if ($_FILES['avatar']['size'] > 5 * 1024 * 1024) {
        header('Location: ' . url('pages/profile.php?profile_error=photo_too_large'));
        exit;
    }

    if (photoRejectionReason($_FILES['avatar']['tmp_name']) !== null) {
        redirect('pages/profile.php?profile_error=photo_rejected');
    }

    $avatarData = file_get_contents($_FILES['avatar']['tmp_name']);
    $avatarMime = image_type_to_mime_type($imageInfo[2]);

    if ($avatarData === false) {
        header('Location: ' . url('pages/profile.php?profile_error=photo_upload_failed'));
        exit;
    }
}

if ($avatarData !== null) {
    $updateStmt = mysqli_prepare(
        $conn,
        "UPDATE customers SET full_name = ?, email = ?, phone = ?, state = ?, city = ?, avatar = ?, avatar_mime = ? WHERE customer_id = ?"
    );

    mysqli_stmt_bind_param(
        $updateStmt,
        'sssssssi',
        $fullName,
        $email,
        $phone,
        $state,
        $city,
        $avatarData,
        $avatarMime,
        $userId
    );
} else {
    $updateStmt = mysqli_prepare(
        $conn,
        "UPDATE customers SET full_name = ?, email = ?, phone = ?, state = ?, city = ? WHERE customer_id = ?"
    );

    mysqli_stmt_bind_param($updateStmt, 'sssssi', $fullName, $email, $phone, $state, $city, $userId);
}

if (mysqli_stmt_execute($updateStmt)) {
    // Keep the session's display name (and avatar, if it just changed) in
    // sync with the new values, so the nav dropdown updates immediately
    // instead of waiting for the next login.
    $_SESSION['full_name'] = $fullName;

    if ($avatarData !== null) {
        $_SESSION['avatar'] = 'data:' . $avatarMime . ';base64,' . base64_encode($avatarData);
    }

    mysqli_stmt_close($updateStmt);
    mysqli_close($conn);

    header('Location: ' . url('pages/profile.php?updated=1'));
    exit;
} else {
    mysqli_stmt_close($updateStmt);
    mysqli_close($conn);

    header('Location: ' . url('pages/profile.php?profile_error=server_error'));
    exit;
}
