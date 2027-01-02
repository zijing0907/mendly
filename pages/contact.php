<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()

$currentPage = 'contact';
$pageTitle = 'Contact Us | Mendly';

// Result passed back from actions/process-inquiry.php (success / empty / error)
$status = $_GET['status'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    <meta name="description" content="Have questions about our repair services or need assistance? We’re here to help.">
    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/forms.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/contact.css'); ?>">
</head>

<body>

    <!-- Header -->
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <main id="contact-main">

        <!-- Contact details (left) sewn to the map (right) -->
        <div class="bleed">
            <div class="place">
                <div class="place-details">
                    <h1>Contact Us</h1>

                    <section>
                        <h2>Our Location &amp; Contact</h2>

                        <dl class="details">
                            <div>
                                <dt class="with-icon"><?php echo icon('map-pin'); ?> Address</dt>
                                <dd>123, Jalan Bukit Bintang, Bukit Bintang,<br>55100 Kuala&nbsp;Lumpur, Wilayah Persekutuan Kuala&nbsp;Lumpur, Malaysia</dd>
                            </div>

                            <div>
                                <dt class="with-icon"><?php echo icon('clock'); ?> Operating Hours</dt>
                                <dd>Monday – Saturday:<br>9:00 AM – 6:00 PM<br>Sunday &amp; Public Holidays: Closed</dd>
                            </div>

                            <div>
                                <dt class="with-icon"><?php echo icon('phone'); ?> Phone &amp; WhatsApp</dt>
                                <dd>
                                    <a href="tel:+60321234567">+60 3-2123 4567</a>
                                    <a href="tel:+60123456789">+60 12-345 6789</a>
                                </dd>
                            </div>

                            <div>
                                <dt class="with-icon"><?php echo icon('mail'); ?> Email</dt>
                                <dd><a href="mailto:support@mendly.my">support@mendly.my</a></dd>
                            </div>
                        </dl>
                    </section>
                </div>

                <!-- Embedded Google Map -->
                <div class="place-map sewn">
                    <iframe
                        title="Map of Bukit Bintang, Kuala Lumpur"
                        src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d15935.267812984131!2d101.7032223!3d3.1478144!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x31cc36284a1e3f87%3A0x62a8747f561917f8!2sBukit%20Bintang%2C%20Kuala%20Lumpur%2C%20Federal%20Territory%20of%20Kuala%20Lumpur!5e0!3m2!1sen!2smy!4v1700000000000!5m2!1sen!2smy"
                        width="100%"
                        height="100%"
                        allowfullscreen=""
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade">
                    </iframe>
                </div>
            </div>
        </div>

        <!-- Inquiry form. actions/process-inquiry.php comes back to #inquiry,
             so the answer is on screen straight away. -->
        <section class="wrap inquiry" id="inquiry">
            <div class="inquiry-head">
                <h2>Inquiry Form</h2>
                <p class="page-lead">Have questions about our repair services or need assistance? We’re here to help.</p>
            </div>

            <!-- Submits to actions/process-inquiry.php -->
            <form action="actions/process-inquiry.php" method="POST" class="inquiry-form">
                <?php echo csrfField(); ?>

                <!-- Feedback after submitting -->
                <?php if ($status === 'success'): ?>
                    <div class="message" role="status">
                        <?php echo icon('check-circle'); ?>
                        <p><strong>Thank you for reaching out!</strong> Your inquiry has been submitted successfully. We will contact you soon.</p>
                    </div>
                <?php elseif ($status === 'empty'): ?>
                    <div class="message message-error" role="alert">
                        <?php echo icon('alert-circle'); ?>
                        <p>Please fill in all required fields before submitting.</p>
                    </div>
                <?php elseif ($status === 'invalid_name'): ?>
                    <div class="message message-error" role="alert">
                        <?php echo icon('alert-circle'); ?>
                        <p><?php echo INVALID_NAME_MESSAGE; ?></p>
                    </div>
                <?php elseif ($status === 'invalid_email'): ?>
                    <div class="message message-error" role="alert">
                        <?php echo icon('alert-circle'); ?>
                        <p>Please enter a valid email address.</p>
                    </div>
                <?php elseif ($status === 'error'): ?>
                    <div class="message message-error" role="alert">
                        <?php echo icon('alert-circle'); ?>
                        <p>Something went wrong while sending your inquiry. Please try again later.</p>
                    </div>
                <?php endif; ?>

                <div class="form-row">
                    <div class="form-field">
                        <label class="field-label" for="full_name">Full Name <span class="field-required">*</span></label>
                        <input class="field" type="text" id="full_name" name="full_name" autocomplete="name" maxlength="100" required aria-describedby="fullNameError">
                        <span class="field-error" id="fullNameError"></span>
                    </div>

                    <div class="form-field">
                        <label class="field-label" for="email">Email Address <span class="field-required">*</span></label>
                        <input class="field" type="email" id="email" name="email" autocomplete="email" required aria-describedby="emailError">
                        <span class="field-error" id="emailError"></span>
                    </div>
                </div>

                <!-- Inquiry category (values match the inquiries.subject_type ENUM) -->
                <div class="form-field">
                    <label class="field-label" for="subject_type">Inquiry Category <span class="field-required">*</span></label>
                    <span class="select-wrap">
                        <select class="field" id="subject_type" name="subject_type" required aria-describedby="subjectError" data-pick>
                            <option value="" disabled selected>Please select…</option>
                            <option value="Suggestion">Suggestion</option>
                            <option value="Complaint">Complaint</option>
                            <option value="Question">Question</option>
                        </select>
                    </span>
                    <span class="field-error" id="subjectError"></span>
                </div>

                <div class="form-field">
                    <label class="field-label" for="message">Message / Inquiry Details <span class="field-required">*</span></label>
                    <textarea class="field" id="message" name="message" rows="6" aria-describedby="messageNote messageError" required></textarea>
                    <span class="field-note" id="messageNote">Please describe your enquiry or concern in detail</span>
                    <span class="field-error" id="messageError"></span>
                </div>

                <div class="form-actions">
                    <button type="submit" name="submit_inquiry" class="btn btn-main" aria-disabled="true">Submit Inquiry</button>
                </div>
            </form>

            <!-- Social media accounts -->
            <div class="social">
                <h3>Connect With Us</h3>
                <ul>
                    <li><a href="https://facebook.com" target="_blank" rel="noopener noreferrer"><?php echo icon('facebook'); ?> <span class="visually-hidden">Facebook</span> <span>@MendlyMalaysia</span></a></li>
                    <li><a href="https://instagram.com" target="_blank" rel="noopener noreferrer"><?php echo icon('instagram'); ?> <span class="visually-hidden">Instagram</span> <span>@mendly.official</span></a></li>
                    <li><a href="https://xiaohongshu.com" target="_blank" rel="noopener noreferrer"><?php echo icon('xiaohongshu'); ?> <span class="visually-hidden">Red Note</span> <span lang="zh-Hans">Mendly旧物修复</span></a></li>
                    <li><a href="https://twitter.com" target="_blank" rel="noopener noreferrer"><?php echo icon('x'); ?> <span class="visually-hidden">Twitter</span> <span>@mendly_my</span></a></li>
                </ul>
            </div>
        </section>
    </main>

    <!-- Footer -->
    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="<?php echo asset('assets/js/pick-list.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/forms.js'); ?>"></script>
    <script src="<?php echo asset('assets/js/contact.js'); ?>"></script>

</body>

</html>
