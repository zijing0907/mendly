<?php
require_once __DIR__ . '/../includes/helpers.php';   // starts the session, url(), e(), requireRole()
$currentPage = 'about';
$pageTitle = 'About Us | Mendly';

require_once __DIR__ . '/../includes/db.php';

// What customers can see now, like on the Experts and Browse Services pages:
// approved experts, and their active services
$countStmt = prepareOrFail(
  $conn,
  "SELECT (SELECT COUNT(*) FROM experts WHERE approval_status = 'approved') AS experts,
          (SELECT COUNT(*)
           FROM services s
           INNER JOIN experts e ON s.expert_id = e.expert_id
           WHERE s.status = 'active' AND e.approval_status = 'approved') AS services"
);
mysqli_stmt_execute($countStmt);
$counts = mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt));
mysqli_stmt_close($countStmt);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <!-- All relative links on this page resolve from the project root -->
  <base href="<?php echo e(url()); ?>">
  <meta name="csrf-token" content="<?php echo e(csrfToken()); ?>">
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo htmlspecialchars($pageTitle); ?></title>
  <meta name="description" content="Mendly connects skilled experts, including artisans and service professionals, with customers looking for quality services.">
  <link rel="stylesheet" href="<?php echo asset('assets/css/global.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/base.css'); ?>">
  <link rel="stylesheet" href="<?php echo asset('assets/css/about.css'); ?>">
</head>

<body>

  <?php include __DIR__ . '/../includes/header.php'; ?>

  <main>

    <!-- OPENING: each half of the headline is sewn to its own photo -->
    <div class="bleed">
      <div class="opening">
        <h1>
          <span>Skilled hands,</span>
          <span>meaningful work.</span>
        </h1>

        <div class="opening-hands sewn">
          <img src="assets/images/services/clothing-alteration.jpg" alt="Two hands pinning a paper pattern to black cloth" width="1600" height="1068">
        </div>

        <p class="opening-intro">
          Mendly connects skilled experts, including artisans and
          service professionals, with customers looking for quality
          services. Experts can showcase their skills and services,
          while customers can easily find the right expert for their needs.
        </p>

        <div class="opening-work sewn">
          <img src="assets/images/services/traditional-wear.jpg" alt="A row of embroidered blouses with visible mending" width="1600" height="1066">
        </div>
      </div>
    </div>

    <!-- OUR STORY -->
    <section class="wrap story">
      <div class="story-side">
        <h2>Our story</h2>

        <dl class="figures">
          <div>
            <dt>Experts joined</dt>
            <dd class="figure"><?php echo (int) $counts['experts']; ?></dd>
          </div>

          <div>
            <dt>Services offered</dt>
            <dd class="figure"><?php echo (int) $counts['services']; ?></dd>
          </div>

          <div>
            <dt>Service discovery</dt>
            <dd class="figure">24/7</dd>
          </div>
        </dl>
      </div>

      <div class="story-text">
        <p>
          <strong>
            Mendly was created with a simple purpose:
            to help experts turn their skills into opportunities.
          </strong>
          We believe everyone has skills and experience worth sharing,
          but many experts struggle to reach customers and promote their services.
        </p>

        <p>
          Mendly brings experts and customers together on one platform. Experts
          can create a profile, showcase their work, and offer their services.
          Customers can browse services and find the right expert for their needs.
        </p>

        <p>
          Mendly is more than a service platform. We want to support experts,
          including artisans and skilled professionals, while making it easier
          for customers to find reliable services.
        </p>
      </div>
    </section>

    <!-- MISSION & VISION: brown cloth sewn to a photo -->
    <div class="values-photo sewn">
      <img src="assets/images/services/paper-memorabilia.jpg" alt="Gloved hands restoring an old paper document at a workbench" width="1600" height="893" loading="lazy">
    </div>

    <section class="values" id="values">
      <div class="wrap">
        <h2>
          <span>Empowering experts.</span>
          <span>Connecting skills.</span>
          <span>Creating opportunities.</span>
        </h2>

        <ul class="value-list">
          <li>
            <h3>Empower every expert</h3>
            <p class="value-name">Mission</p>
            <p>
              Help experts showcase their skills,
              offer their services, reach customers,
              and grow their opportunities.
            </p>
          </li>

          <li>
            <h3>Make every skill discoverable</h3>
            <p class="value-name">Vision</p>
            <p>
              Become a trusted platform where every expert has
              the opportunity to be discovered and every customer can easily
              find the right expert for their needs.
            </p>
          </li>

          <li>
            <h3>Connect experts and customers</h3>
            <p class="value-name">Community</p>
            <p>
              Bring experts and customers together, making it easier for
              experts to share their skills and for customers to find the services they need.
            </p>
          </li>

          <li>
            <h3>Build meaningful connections</h3>
            <p class="value-name">Trust</p>
            <p>
              Create a trusted platform where experts can clearly present their services
              and customers can make informed choices.
            </p>
          </li>
        </ul>
      </div>
    </section>
  </main>

  <?php include __DIR__ . '/../includes/footer.php'; ?>

</body>

</html>
