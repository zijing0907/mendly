<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <!-- All relative links on this page resolve from the project root -->
    <base href="<?php echo e(url()); ?>">
    <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Account | Mendly</title>
    <meta name="description" content="Join Mendly as a customer or a repair expert and be part of our craft repair community.">

    <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
    <link rel="stylesheet" href="<?php echo asset('assets/css/create-account.css'); ?>">
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <main>

        <section class="join">

            <div class="page-head page-head-wine page-head-split join-head">
                <div class="wrap">
                    <h1>Create Account</h1>

                    <p class="page-lead">
                        <strong>Join Mendly.</strong>
                        Create an account and be part of our craft
                        repair community.
                    </p>
                </div>
            </div>

            <!-- Two doors: the whole tile opens the right form -->
            <div class="wrap doors">
                <h2>I want to join as</h2>

                <article class="door">
                    <div class="door-photo">
                        <img src="assets/images/services/plushie-doctor.jpg" alt="Teddy bears in soft, curly fur" width="1600" height="1066">
                    </div>

                    <div class="door-label sewn">
                        <h3><a class="door-link" href="pages/register-customer.php" id="customerCard"><span>Customer</span></a></h3>

                        <p>
                            Find trusted repair experts for your
                            beloved items.
                        </p>

                        <ul>
                            <li>Browse repair services</li>
                            <li>Save favourites</li>
                            <li>Submit repair requests</li>
                        </ul>
                    </div>
                </article>

                <article class="door">
                    <div class="door-photo">
                        <img src="assets/images/services/footwear-repair.jpg" alt="A shoemaker working on a wine-red leather shoe" width="1600" height="893">
                    </div>

                    <div class="door-label sewn">
                        <h3><a class="door-link" href="pages/register-expert.php" id="expertCard"><span>Repair Expert</span></a></h3>

                        <p>
                            Grow your repair business and connect
                            with more customers.
                        </p>

                        <ul>
                            <li>List your repair services</li>
                            <li>Showcase your work</li>
                            <li>Manage repair requests</li>
                        </ul>
                    </div>
                </article>

                <p class="doors-login">
                    Already have an account?
                    <a class="text-link" href="pages/login.php">Login</a>
                </p>
            </div>

        </section>

        <section class="why-join">
            <div class="wrap">
                <div>
                    <h2>
                        Repair,<br>
                        Don’t Replace.
                    </h2>

                    <p>
                        Join Mendly and become part of a community that
                        values skilled craftsmanship and sustainable repair.
                    </p>
                </div>

                <div class="why-points">
                    <div>
                        <h3>Find Trusted Experts</h3>

                        <p>
                            Discover skilled repair specialists for your
                            treasured belongings.
                        </p>
                    </div>

                    <div>
                        <h3>Support Local Artisans</h3>

                        <p>
                            Connect with independent craftsmen and small
                            repair businesses.
                        </p>
                    </div>

                    <div>
                        <h3>Choose Sustainability</h3>

                        <p>
                            Repair and restore items instead of replacing them.
                        </p>
                    </div>
                </div>
            </div>
        </section>

    </main>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

</body>

</html>
