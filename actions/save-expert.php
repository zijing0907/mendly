<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/ai.php';
require_once __DIR__ . '/../includes/registration.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . url('pages/register-expert.php'));
    exit;
}

// The page sends the form with a script and stays open, so that a photo and a
// password are still there if something is wrong (section 4 in
// assets/js/register-expert.js). The script gets $json. Without JavaScript the
// browser goes to $path.
function answer(array $json, string $path): never
{
    if (!wantsJson()) {
        redirect($path);
    }
    header('Content-Type: application/json');
    echo json_encode($json);
    exit;
}

// Something is wrong: what, and in which field, so the form opens at that step.
// The status stays 200, because the browser would report any other as an error of
// the page itself.
function refuse(string $error): never
{
    answer([
        'code'  => $error,
        'error' => SIGN_UP_ERRORS[$error],
        'field' => signUpErrorField($error, $_SESSION['sign_up']),
    ], 'pages/register-expert.php?error=' . $error);
}

// Collect and trim the submitted fields
$fullName       = trim($_POST['fullName'] ?? '');
$businessName   = trim($_POST['businessName'] ?? '');
$email          = trim($_POST['email'] ?? '');
$phone          = trim($_POST['phone'] ?? '');
$password       = $_POST['password'] ?? '';
$confirm        = $_POST['confirmPassword'] ?? '';
$experience     = trim($_POST['experience'] ?? '');
$state          = trim($_POST['state'] ?? '');
$city           = trim($_POST['city'] ?? '');
$description    = trim(str_replace("\r\n", "\n", $_POST['description'] ?? '')); // a line break is one character

// If something is wrong, the page shows the details again instead of an empty
// form. Not the passwords: those never leave this script.
$_SESSION['sign_up'] = array_map(
    fn (string $detail): string => mb_substr($detail, 0, 300),
    [
        'fullName' => $fullName, 'email' => $email, 'phone' => $phone,
        'businessName' => $businessName, 'experience' => $experience,
        'state' => $state, 'city' => $city, 'description' => $description,
    ]
);

if (
    $fullName === '' || $businessName === '' || $email === '' || $phone === ''
    || $password === '' || $confirm === '' || $experience === '' || $state === '' || $city === ''
    || $description === ''
) {
    refuse('missing_fields');
}

if (!isFullName($fullName)) {
    refuse('invalid_name');
}

if (!isBusinessName($businessName)) {
    refuse('invalid_business');
}

if (!isset(EXPERIENCE_LABELS[$experience])) {
    refuse('invalid_experience');
}

if (!isEmailAddress($email)) {
    refuse('invalid_email');
}

$phone = phoneNumber($phone, true); // the form has a fixed +60
if ($phone === null) {
    refuse('invalid_phone');
}

if (!isCityInState($city, $state)) {
    refuse('invalid_location');
}

if (!isDescription($description)) {
    refuse('invalid_description');
}

if ($passwordError = newPasswordError($password, [$fullName, $businessName, $email])) {
    refuse($passwordError);
}

if ($password !== $confirm) {
    refuse('password_mismatch');
}

if (empty($_POST['terms'])) {
    refuse('missing_terms');
}

// Check whether this email is already registered (as a customer or an expert)
$checkStmt = mysqli_prepare($conn, "SELECT expert_id FROM experts WHERE email = ?");
mysqli_stmt_bind_param($checkStmt, 's', $email);
mysqli_stmt_execute($checkStmt);
mysqli_stmt_store_result($checkStmt);

$emailTaken = mysqli_stmt_num_rows($checkStmt) > 0;
mysqli_stmt_close($checkStmt);

if (!$emailTaken) {
    $checkCustomerStmt = mysqli_prepare($conn, "SELECT customer_id FROM customers WHERE email = ?");
    mysqli_stmt_bind_param($checkCustomerStmt, 's', $email);
    mysqli_stmt_execute($checkCustomerStmt);
    mysqli_stmt_store_result($checkCustomerStmt);

    $emailTaken = mysqli_stmt_num_rows($checkCustomerStmt) > 0;
    mysqli_stmt_close($checkCustomerStmt);
}

if ($emailTaken) {
    refuse('duplicate_email');
}

// Handle the optional business photo upload — the photo itself gets
// stored directly in the database (as binary data), not saved as a file
// on disk. $photoData holds the raw image bytes, $photoMime remembers
// whether it's a JPEG or PNG so it can be served back correctly later.
// The same photo doubles as both the business photo and the personal
// avatar shown in the nav dropdown.
$photoData = null;
$photoMime = null;

if (isset($_FILES['businessPhoto']) && $_FILES['businessPhoto']['error'] !== UPLOAD_ERR_NO_FILE) {

    // Something was actually selected — if it failed to arrive at all
    // (too big for php.ini's limits, etc.), tell the user why instead of
    // silently registering them with no photo.
    if ($_FILES['businessPhoto']['error'] !== UPLOAD_ERR_OK) {
        $uploadErrorCode = $_FILES['businessPhoto']['error'];

        if ($uploadErrorCode === UPLOAD_ERR_INI_SIZE || $uploadErrorCode === UPLOAD_ERR_FORM_SIZE) {
            refuse('photo_too_large');
        }
        refuse('photo_upload_failed');
    }

    // getimagesize() reads the actual image header bytes to confirm this
    // really is a JPEG/PNG — it's built into PHP core, unlike
    // mime_content_type()/finfo, which silently return false (and so
    // silently skip the whole upload) if the fileinfo extension isn't
    // enabled on a given machine.
    $allowedImageTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG];
    $imageInfo          = @getimagesize($_FILES['businessPhoto']['tmp_name']);

    if ($imageInfo === false || !in_array($imageInfo[2], $allowedImageTypes, true)) {
        // Not a real JPEG/PNG (e.g. a HEIC photo straight off an iPhone,
        // or a renamed non-image file) — tell the user instead of
        // silently dropping their photo.
        refuse('photo_invalid_type');
    }

    if ($_FILES['businessPhoto']['size'] > 5 * 1024 * 1024) {
        refuse('photo_too_large');
    }

    // AI safety check (no gore/violence or sexual content); skipped if AI is off
    if (photoRejectionReason($_FILES['businessPhoto']['tmp_name']) !== null) {
        refuse('photo_rejected');
    }

    $photoData = file_get_contents($_FILES['businessPhoto']['tmp_name']);
    $photoMime = image_type_to_mime_type($imageInfo[2]);

    if ($photoData === false) {
        refuse('photo_upload_failed');
    }
}

// Never store plain-text passwords — hash it first
$hashedPassword = hashPassword($password);

// Insert the expert account (base details + business details in one row).
// first_login_done starts FALSE so their very first login redirects to
// pages/add-service.php to set up a service listing, instead of the home page.
$insertExpertStmt = mysqli_prepare(
    $conn,
    "INSERT INTO experts
        (full_name, email, phone, state, city, password,
         business_name, experience, description,
         photo_path, photo_path_mime, avatar, avatar_mime, first_login_done, approval_status)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, FALSE, 'pending')"
);

// If the query itself is invalid (e.g. the database schema is out of
// date and one of these columns doesn't exist yet), mysqli_prepare()
// returns false instead of throwing — catch that here with a clear
// message instead of letting bind_param() crash on a non-object below.
if (!$insertExpertStmt) {
    mysqli_close($conn);

    refuse('server_error');
}

mysqli_stmt_bind_param(
    $insertExpertStmt,
    'sssssssssssss',
    $fullName,
    $email,
    $phone,
    $state,
    $city,
    $hashedPassword,
    $businessName,
    $experience,
    $description,
    $photoData,
    $photoMime,
    $photoData,
    $photoMime
);

if (mysqli_stmt_execute($insertExpertStmt)) {
    mysqli_stmt_close($insertExpertStmt);
    mysqli_close($conn);

    // New experts wait for an admin to approve them (admin/experts.php)
    unset($_SESSION['sign_up']);
    $next = 'pages/login.php?registered=expert';
    answer(['next' => url($next)], $next);
} else {
    mysqli_stmt_close($insertExpertStmt);
    mysqli_close($conn);

    refuse('server_error');
}
