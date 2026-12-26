<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

// Must be logged in to view this page
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . url('pages/login.php'));
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/passwords.php';

$userId = (int) $_SESSION['user_id'];
$role   = $_SESSION['role'] ?? 'customer';

// Fetch the account details from the correct table for this role
if ($role === 'expert') {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT full_name, email, phone, location, created_at, avatar, avatar_mime,
                business_name, experience, description, photo_path, photo_path_mime
         FROM experts WHERE expert_id = ?"
    );
} else {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT full_name, email, phone, location, created_at, avatar, avatar_mime
         FROM customers WHERE customer_id = ?"
    );
}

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

$user['role'] = $role;

// The avatar/business photo are stored as raw binary data in the
// database, not file paths — build them into data URIs (a text string
// with the whole image encoded inline) so they can be used directly as
// <img src="..."> without a separate image-serving script.
if (!empty($user['avatar']) && !empty($user['avatar_mime'])) {
    $user['avatar'] = 'data:' . $user['avatar_mime'] . ';base64,' . base64_encode($user['avatar']);
} else {
    $user['avatar'] = null;
}

if ($role === 'expert' && !empty($user['photo_path']) && !empty($user['photo_path_mime'])) {
    $user['photo_path'] = 'data:' . $user['photo_path_mime'] . ';base64,' . base64_encode($user['photo_path']);
} else {
    $user['photo_path'] = null;
}

// Business details already came back on the same row for experts
$expert = $role === 'expert' ? $user : null;

mysqli_close($conn);

$experienceLabels = [
    '0-1'  => 'Less than 1 year',
    '1-3'  => '1 – 3 years',
    '3-5'  => '3 – 5 years',
    '5-10' => '5 – 10 years',
    '10+'  => '10+ years',
];

// Feedback banners after a redirect from actions/update-profile.php / actions/update-password.php
$profileErrorMessages = [
    'missing_fields'      => 'Please fill in all required fields.',
    'invalid_name'        => 'Full name can only contain letters, spaces, hyphens and apostrophes.',
    'invalid_email'       => 'Please enter a valid email address.',
    'invalid_phone'       => 'Please enter a valid phone number (numbers only, at least 9 digits).',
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
                <p><?php echo $user['role'] === 'expert' ? 'Repair Expert' : 'Customer'; ?></p>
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
                        <dt><?php echo $expert ? 'Business Location' : 'Location'; ?></dt>
                        <dd><?php echo htmlspecialchars($user['location']); ?></dd>
                    </div>
                </dl>

                <?php if ($expert): ?>
                    <h2>Business Details</h2>

                    <dl class="details">
                        <div>
                            <dt>Business / Workshop Name</dt>
                            <dd><?php echo htmlspecialchars($expert['business_name']); ?></dd>
                        </div>
                        <div>
                            <dt>Years of Experience</dt>
                            <dd><?php echo htmlspecialchars($experienceLabels[$expert['experience']] ?? $expert['experience']); ?></dd>
                        </div>
                        <div>
                            <dt>Business Photo</dt>
                            <dd class="business-photo">
                                <?php if (!empty($expert['photo_path'])): ?>
                                    <img src="<?php echo htmlspecialchars($expert['photo_path']); ?>" alt="Current business photo">
                                <?php else: ?>
                                    <?php echo icon('image'); ?>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <div>
                            <dt>Professional Description</dt>
                            <dd><?php echo nl2br(htmlspecialchars($expert['description'] ?? '')); ?></dd>
                        </div>
                    </dl>
                <?php endif; ?>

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
                            <input type="text" id="fullName" name="fullName" class="field" autocomplete="name" required aria-describedby="fullNameError" value="<?php echo htmlspecialchars($user['full_name']); ?>">
                            <span class="field-error" id="fullNameError"></span>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="email">Email Address</label>
                            <input type="email" id="email" name="email" class="field" autocomplete="email" required aria-describedby="emailError" value="<?php echo htmlspecialchars($user['email']); ?>">
                            <span class="field-error" id="emailError"></span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-field">
                            <label class="field-label" for="phone">Phone Number</label>
                            <input type="text" inputmode="tel" id="phone" name="phone" class="field" autocomplete="tel" required aria-describedby="phoneError" value="<?php echo htmlspecialchars($user['phone']); ?>">
                            <span class="field-error" id="phoneError"></span>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="location"><?php echo $expert ? 'Business Location' : 'Location'; ?></label>
                            <input type="text" id="location" name="location" class="field" autocomplete="address-level2" required aria-describedby="locationError" value="<?php echo htmlspecialchars($user['location']); ?>">
                            <span class="field-error" id="locationError"></span>
                        </div>
                    </div>

                    <?php if ($expert): ?>

                        <h2>Business Details</h2>

                        <div class="form-row">
                            <div class="form-field">
                                <label class="field-label" for="businessName">Business / Workshop Name</label>
                                <input type="text" id="businessName" name="businessName" class="field" autocomplete="organization" required aria-describedby="businessNameError" value="<?php echo htmlspecialchars($expert['business_name']); ?>">
                                <span class="field-error" id="businessNameError"></span>
                            </div>

                            <div class="form-field">
                                <label class="field-label" for="experience">Years of Experience</label>
                                <span class="select-wrap">
                                    <select id="experience" name="experience" class="field">
                                        <?php foreach ($experienceLabels as $value => $label): ?>
                                            <option value="<?php echo htmlspecialchars($value); ?>"
                                                <?php echo $expert['experience'] === $value ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($label); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </span>
                                <span class="field-error"></span>
                            </div>
                        </div>

                        <div class="form-field">
                            <span class="field-label" id="businessPhotoTitle">Business Photo</span>

                            <div class="photo-field">
                                <label for="businessPhoto" class="photo-preview" id="businessPhotoPreview">
                                    <?php if (!empty($expert['photo_path'])): ?>
                                        <img src="<?php echo htmlspecialchars($expert['photo_path']); ?>" alt="Current business photo">
                                    <?php else: ?>
                                        <?php echo icon('image'); ?>
                                    <?php endif; ?>
                                </label>

                                <div>
                                    <input type="file" id="businessPhoto" name="businessPhoto" class="file-input" accept="image/png, image/jpeg" aria-labelledby="businessPhotoTitle businessPhotoButton" aria-describedby="businessPhotoNote">
                                    <label for="businessPhoto" class="btn btn-quiet" id="businessPhotoButton">Replace Photo</label>
                                    <span class="field-note" id="businessPhotoNote">JPG, PNG up to 5MB. Leave empty to keep your current photo.</span>
                                </div>
                            </div>
                        </div>

                        <div class="form-field">
                            <label class="field-label" for="description">Professional Description</label>
                            <textarea id="description" name="description" class="field" rows="4"><?php echo htmlspecialchars($expert['description'] ?? ''); ?></textarea>
                        </div>

                    <?php else: ?>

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

                    <?php endif; ?>

                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-main">Save Changes</button>
                    <button type="button" id="cancelEditBtn" class="btn btn-quiet">Cancel</button>
                </div>

            </form>

            <form id="changePasswordForm" action="actions/update-password.php" method="post" novalidate>
                <?php echo csrfField(); ?>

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
                            <button type="button" id="toggleCurrentPassword" aria-label="Show current password">Show</button>
                        </div>
                        <span class="field-error" id="currentPasswordError"></span>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="newPassword">New Password</label>
                        <div class="password-wrap">
                            <input type="password" id="newPassword" name="newPassword" class="field" autocomplete="new-password" required <?php echo newPasswordRules(); ?> aria-describedby="newPasswordNote newPasswordError">
                            <button type="button" id="toggleNewPassword" aria-label="Show new password">Show</button>
                        </div>
                        <span class="field-note" id="newPasswordNote">At least <?php echo PASSWORD_MIN_LENGTH; ?> characters</span>
                        <span class="field-error" id="newPasswordError"></span>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="confirmNewPassword">Confirm New Password</label>
                        <div class="password-wrap">
                            <input type="password" id="confirmNewPassword" name="confirmNewPassword" class="field" autocomplete="new-password" required aria-describedby="confirmNewPasswordError">
                            <button type="button" id="toggleConfirmNewPassword" aria-label="Show confirmed new password">Show</button>
                        </div>
                        <span class="field-error" id="confirmNewPasswordError"></span>
                    </div>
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
                        All your saved details<?php echo $role === 'customer' ? ' and wishlist' : ' and services'; ?>
                        will be removed.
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
                                <button type="button" id="toggleDeletePassword" aria-label="Show password">Show</button>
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
