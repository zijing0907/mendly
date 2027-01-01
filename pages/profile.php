<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

// Must be logged in to view this page
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . url('pages/login.php'));
    exit;
}

require_once __DIR__ . '/../includes/db.php';

// Experts have a page of their own. The rest of this one is for customers.
if (currentRole() === 'expert') {
    include __DIR__ . '/../includes/my-account-expert.php';
    exit;
}

require_once __DIR__ . '/../includes/passwords.php';
require_once __DIR__ . '/../includes/locations.php';

$userId = (int) $_SESSION['user_id'];

$stmt = mysqli_prepare(
    $conn,
    "SELECT full_name, email, phone, state, city, created_at, avatar, avatar_mime
     FROM customers WHERE customer_id = ?"
);
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

// If the account no longer exists (e.g. deleted), sign them out
if (!$user) {
    session_unset();
    session_destroy();
    header('Location: ' . url('pages/login.php'));
    exit;
}

// The avatar is stored as raw binary data in the database, not as a file path —
// build it into a data URI (a text string with the whole image encoded inline)
// so it can be used directly as <img src="..."> without a separate
// image-serving script.
if (!empty($user['avatar']) && !empty($user['avatar_mime'])) {
    $user['avatar'] = 'data:' . $user['avatar_mime'] . ';base64,' . base64_encode($user['avatar']);
} else {
    $user['avatar'] = null;
}

// Feedback banners after a redirect from actions/update-profile.php / actions/update-password.php
$profileErrorMessages = [
    'missing_fields'      => 'Please fill in all required fields.',
    'invalid_name'        => INVALID_NAME_MESSAGE,
    'invalid_email'       => 'Please enter a valid email address.',
    'invalid_phone'       => INVALID_PHONE_MESSAGE,
    'invalid_location'    => INVALID_LOCATION_MESSAGE,
    'duplicate_email'     => 'That email address is already used by another account.',
    'photo_invalid_type'  => 'Your photo must be a JPG or PNG file (HEIC and other formats are not supported).',
    'photo_too_large'     => 'Your photo must be smaller than 5MB.',
    'photo_rejected'      => "That photo didn’t pass our safety check (no blood, violence, nudity or other disturbing content). Please choose a different photo.",
    'photo_upload_failed' => 'We could not save your photo. Please try a different file.',
    'photo_folder_error'  => 'The server could not access the photo upload folder. Please tell your dev team (this usually means assets/uploads/ needs to be created or made writable).',
    'server_error'        => 'Something went wrong saving your details. Please try again.',
];

$passwordErrorMessages = [
    'missing_fields'    => 'Please fill in all password fields.',
    'wrong_password'    => 'Your current password is incorrect.',
    'password_mismatch' => 'New password and confirmation do not match.',
    'server_error'       => 'Something went wrong updating your password. Please try again.',
] + PASSWORD_ERROR_MESSAGES;

$deleteErrorMessages = [
    'missing_password' => 'Please enter your password to confirm.',
    'wrong_password'    => 'That password is incorrect.',
    'has_requests'       => 'Your account has repair request history linked to it, so it can’t be deleted. Please contact support if you need help with this.',
    'server_error'       => 'Something went wrong deleting your account. Please try again.',
];

$deleteError = isset($_GET['delete_error'])
    ? ($deleteErrorMessages[$_GET['delete_error']] ?? 'Something went wrong. Please try again.')
    : null;

$profileUpdated  = isset($_GET['updated']);
$profileError    = isset($_GET['profile_error'])
    ? ($profileErrorMessages[$_GET['profile_error']] ?? 'Something went wrong. Please try again.')
    : null;
$passwordUpdated = isset($_GET['password_updated']);
$passwordError   = isset($_GET['password_error'])
    ? ($passwordErrorMessages[$_GET['password_error']] ?? 'Something went wrong. Please try again.')
    : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>My Account | Mendly</title>
    <meta name="description" content="View and update the details linked to your Mendly account.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/profile.css'); ?>">
</head>

<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<main>

    <div class="page-head page-head-app account-head">
        <div class="wrap">
            <nav class="breadcrumb" aria-label="Breadcrumb">
                <ol>
                    <li><a href="index.php">Home</a></li>
                    <li aria-current="page">My Account</li>
                </ol>
            </nav>

            <h1>My Account</h1>
            <p class="page-lead">View and update the details linked to your Mendly account.</p>
        </div>
    </div>

    <div class="wrap account">

        <!-- Whose account this is -->
        <aside class="person sewn">
            <span class="avatar initials-avatar person-photo" id="profileSummaryAvatar" aria-hidden="true">
                <?php if (!empty($user['avatar'])): ?>
                    <img src="<?php echo htmlspecialchars($user['avatar']); ?>" alt="Profile photo">
                <?php else: ?>
                    <?php echo htmlspecialchars(mb_strtoupper(mb_substr($user['full_name'], 0, 1))); ?>
                <?php endif; ?>
            </span>

            <div class="person-words">
                <h2><?php echo htmlspecialchars($user['full_name']); ?></h2>
                <p>Customer</p>
                <p>Member since <?php echo date('d M Y', strtotime($user['created_at'])); ?></p>
            </div>

            <a href="actions/logout.php" class="btn btn-quiet">Log Out</a>
        </aside>

        <div class="account-sections">

            <section id="accountDetailsView" <?php echo $profileError ? 'hidden' : ''; ?>>

                <h2>Account Details</h2>

                <?php if ($profileUpdated): ?>
                    <p class="message" role="status">Your account details were updated successfully.</p>
                <?php endif; ?>

                <dl class="details">
                    <div>
                        <dt>Full Name</dt>
                        <dd><?php echo htmlspecialchars($user['full_name']); ?></dd>
                    </div>
                    <div>
                        <dt>Email Address</dt>
                        <dd><?php echo htmlspecialchars($user['email']); ?></dd>
                    </div>
                    <div>
                        <dt>Phone Number</dt>
                        <dd><?php echo htmlspecialchars($user['phone']); ?></dd>
                    </div>
                    <div>
                        <dt>Location</dt>
                        <dd><?php echo htmlspecialchars(placeName($user)); ?></dd>
                    </div>
                </dl>

                <div class="form-actions">
                    <button type="button" id="editDetailsBtn" class="btn btn-main">Edit Details</button>
                </div>

            </section>

            <form id="accountDetailsForm" action="actions/update-profile.php" method="post" enctype="multipart/form-data" novalidate <?php echo $profileError ? '' : 'hidden'; ?>>
                <?php echo csrfField(); ?>

                <h2>Account Details</h2>

                <?php if ($profileError): ?>
                    <p class="message message-error" role="alert"><?php echo htmlspecialchars($profileError); ?></p>
                <?php endif; ?>

                <div class="form-fields">

                    <div class="form-row">
                        <div class="form-field">
                            <label class="field-label" for="fullName">Full Name</label>
                            <input type="text" id="fullName" name="fullName" class="field" autocomplete="name" maxlength="100" required aria-describedby="fullNameError" value="<?php echo htmlspecialchars($user['full_name']); ?>">
                            <span class="field-error" id="fullNameError"></span>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="email">Email Address</label>
                            <input type="email" id="email" name="email" class="field" autocomplete="email" required aria-describedby="emailError" value="<?php echo htmlspecialchars($user['email']); ?>">
                            <span class="field-error" id="emailError"></span>
                        </div>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="phone">Phone Number</label>
                        <input type="text" inputmode="tel" id="phone" name="phone" class="field" autocomplete="tel" required aria-describedby="phoneNote phoneError" value="<?php echo htmlspecialchars($user['phone']); ?>">
                        <span class="field-note" id="phoneNote">10 or 11 digits, or 9 for a landline</span>
                        <span class="field-error" id="phoneError"></span>
                    </div>

                    <?php locationFields($user['state'], $user['city']); ?>

                    <div class="form-field">
                        <span class="field-label" id="avatarTitle">Profile Photo</span>

                        <div class="photo-field">
                            <label for="avatar" class="photo-preview photo-round" id="avatarPreview">
                                <?php if (!empty($user['avatar'])): ?>
                                    <img src="<?php echo htmlspecialchars($user['avatar']); ?>" alt="Current profile photo">
                                <?php else: ?>
                                    <?php echo icon('user'); ?>
                                <?php endif; ?>
                            </label>

                            <div>
                                <input type="file" id="avatar" name="avatar" class="file-input" accept="image/png, image/jpeg" aria-labelledby="avatarTitle avatarButton" aria-describedby="avatarNote">
                                <label for="avatar" class="btn btn-quiet" id="avatarButton">Replace Photo</label>
                                <span class="field-note" id="avatarNote">JPG, PNG up to 5MB. Leave empty to keep your current photo.</span>
                            </div>
                        </div>
                    </div>

                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-main">Save Changes</button>
                    <button type="button" id="cancelEditBtn" class="btn btn-quiet">Cancel</button>
                </div>

            </form>

            <form id="changePasswordForm" action="actions/update-password.php" method="post" novalidate>
                <?php echo csrfField(); ?>

                <!-- Tells a password manager which login to update; not sent -->
                <input type="text" autocomplete="username" value="<?php echo e($user['email']); ?>" hidden>

                <h2>Change Password</h2>

                <?php if ($passwordUpdated): ?>
                    <p class="message" role="status">Your password was updated successfully.</p>
                <?php elseif ($passwordError): ?>
                    <p class="message message-error" role="alert"><?php echo htmlspecialchars($passwordError); ?></p>
                <?php endif; ?>

                <div class="password-fields">
                    <div class="form-field">
                        <label class="field-label" for="currentPassword">Current Password</label>
                        <div class="password-wrap">
                            <input type="password" id="currentPassword" name="currentPassword" class="field" autocomplete="current-password" required aria-describedby="currentPasswordError">
                            <?php echo eyeButton(); ?>
                        </div>
                        <span class="field-error" id="currentPasswordError"></span>
                    </div>

                    <?php newPasswordFields('newPassword', 'New Password', [$user['full_name'], $user['email']]); ?>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-main" aria-disabled="true">Update Password</button>
                </div>

            </form>

            <section>

                <h2>Delete Account</h2>

                <div id="deleteAccountView" <?php echo $deleteError ? 'hidden' : ''; ?>>

                    <p>
                        Deleting your account is permanent and cannot be undone.
                        All your saved details and wishlist will be removed.
                    </p>

                    <div class="form-actions">
                        <button type="button" id="deleteAccountBtn" class="btn btn-danger">Delete Account</button>
                    </div>

                </div>

                <form id="deleteAccountForm" action="actions/delete-account.php" method="post" novalidate <?php echo $deleteError ? '' : 'hidden'; ?>>
                    <?php echo csrfField(); ?>

                    <?php if ($deleteError): ?>
                        <p class="message message-error" role="alert"><?php echo htmlspecialchars($deleteError); ?></p>
                    <?php endif; ?>

                    <div class="password-fields">
                        <div class="form-field">
                            <label class="field-label" for="deletePassword">Enter your password to confirm</label>
                            <div class="password-wrap">
                                <input type="password" id="deletePassword" name="deletePassword" class="field" autocomplete="current-password" required aria-describedby="deletePasswordError">
                                <?php echo eyeButton(); ?>
                            </div>
                            <span class="field-error" id="deletePasswordError"></span>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-danger" aria-disabled="true">Permanently Delete Account</button>
                        <button type="button" id="cancelDeleteBtn" class="btn btn-quiet">Cancel</button>
                    </div>

                </form>

            </section>

        </div>

    </div>

</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
<script src="<?php echo asset('assets/js/profile.js'); ?>"></script>

</body>
</html>
