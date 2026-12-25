<main id="main-content">

    <!-- Hero: what Mendly is, plus a quick search into Browse Services -->
    <section class="hero">
        <div class="hero-photo">
            <img src="assets/images/services/footwear-repair.jpg" alt="A cobbler stitching the sole of a leather shoe" width="1600" height="893" fetchpriority="high">
        </div>

        <div class="hero-label sewn">
            <div class="hero-copy">
                <h1>Repair, <span>don’t replace.</span></h1>

                <p class="hero-lead">
                    <strong>Malaysia’s craft repair marketplace.</strong>
                    Find skilled local artisans to restore the things you love, from heirloom
                    cheongsams and childhood teddy bears to vintage books and leather bags.
                </p>

                <div class="hero-find">
                    <form class="hero-search" action="pages/browse-services.php" method="get" role="search">
                        <label for="heroSearch" class="field-label">What needs fixing?</label>
                        <div class="search-row">
                            <input id="heroSearch" class="field" type="search" name="search" placeholder="e.g. bag, shoes, doll">
                            <button type="submit" class="btn btn-main">Search</button>
                        </div>
                    </form>
                    <div class="hero-links">
                        <a href="pages/browse-services.php" class="text-link">Browse all services</a>
                        <?php if (!isset($_SESSION['user_id'])): ?>
                            <a href="pages/register-expert.php" class="text-link">Join as a repair expert</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- The quilt: eight crafts in three groups. Every craft is one link to the
         services in its category; the number is the category_id. -->
    <div class="quilt">

        <!-- ================= TEXTILES & APPAREL (categories 1 to 3) ================= -->
        <section class="patches patches-textiles">
            <div class="patch-head">
                <h2>Textiles & Apparel Restoration</h2>
                <div class="patch-intro">
                    <p>Expert care for everyday garments, heritage traditional wear, and home fabrics.</p>
                    <a href="pages/browse-services.php?category[]=1&category[]=2&category[]=3" class="text-link">More textile and apparel services</a>
                </div>
            </div>

            <a class="craft craft-traditional" href="pages/browse-services.php?category[]=2">
                <div class="craft-photo"><img src="assets/images/services/traditional-wear.jpg" alt="" width="1600" height="1066" loading="lazy"></div>
                <div class="craft-label sewn">
                    <h3>Cultural & Traditional Wear Restoration</h3>
                    <p>Delicate embroidery fixing and fitting for Cheongsam, Baju Melayu, and heritage attire.</p>
                </div>
            </a>

            <a class="craft craft-tailoring" href="pages/browse-services.php?category[]=1">
                <div class="craft-photo"><img src="assets/images/services/clothing-alteration.jpg" alt="" width="1600" height="1068" loading="lazy"></div>
                <div class="craft-label sewn">
                    <h3>General Clothing Alteration & Tailoring</h3>
                    <p>Resizing, zipper replacement, hem adjustments, and seamless garment repair.</p>
                </div>
            </a>

            <a class="craft craft-home" href="pages/browse-services.php?category[]=3">
                <div class="craft-photo"><img src="assets/images/services/home-textiles.jpg" alt="" width="1600" height="893" loading="lazy"></div>
                <div class="craft-label sewn">
                    <h3>Home Textiles & Furnishing Repair</h3>
                    <p>Restoration for curtains, carpets, cushions, and sofa covers to extend their lifespan.</p>
                </div>
            </a>
        </section>

        <!-- ================= TOYS & MEMORABILIA (categories 4 to 6) ================= -->
        <section class="patches patches-toys">
            <div class="patch-head">
                <h2>Toys & Memorabilia Conservation</h2>
                <div class="patch-intro">
                    <p>Preserving cherished childhood memories, vintage plushies, antique books, and paper art.</p>
                    <a href="pages/browse-services.php?category[]=4&category[]=5&category[]=6" class="text-link">More toy and memorabilia services</a>
                </div>
            </div>

            <a class="craft craft-plushie" href="pages/browse-services.php?category[]=4">
                <div class="craft-photo"><img src="assets/images/services/plushie-doctor.jpg" alt="" width="1600" height="1066" loading="lazy"></div>
                <div class="craft-label sewn">
                    <h3>Plushie & Doll Doctor Services</h3>
                    <p>Cotton re-stuffing, limb re-attachment, cleaning, and delicate seam repairs for stuffed toys.</p>
                </div>
            </a>

            <a class="craft craft-books" href="pages/browse-services.php?category[]=5">
                <div class="craft-photo"><img src="assets/images/services/book-restoration.jpg" alt="" width="1600" height="893" loading="lazy"></div>
                <div class="craft-label sewn">
                    <h3>Second-hand & Antique Book Restoration</h3>
                    <p>Spine re-binding, damaged cover restoration, and page reinforcement for old reads.</p>
                </div>
            </a>

            <a class="craft craft-paper" href="pages/browse-services.php?category[]=6">
                <div class="craft-photo"><img src="assets/images/services/paper-memorabilia.jpg" alt="" width="1600" height="893" loading="lazy"></div>
                <div class="craft-label sewn">
                    <h3>Paper Memorabilia & Artwork Conservation</h3>
                    <p>Restoring old photographs, vintage certificates, calligraphy, and historic paper documents.</p>
                </div>
            </a>
        </section>

        <!-- ================= LEATHER & ACCESSORIES (categories 7 and 8) ================= -->
        <section class="patches patches-leather">
            <div class="patch-head">
                <h2>Leather Goods & Accessories Repair</h2>
                <div class="patch-intro">
                    <p>Professional reconditioning and craftsmanship for leather bags, shoes, and luxury accessories.</p>
                    <a href="pages/browse-services.php?category[]=7&category[]=8" class="text-link">More leather services</a>
                </div>
            </div>

            <a class="craft craft-bags" href="pages/browse-services.php?category[]=7">
                <div class="craft-photo"><img src="assets/images/services/bag-refurbishment.jpg" alt="" width="1600" height="893" loading="lazy"></div>
                <div class="craft-label sewn">
                    <h3>Bag & Leather Goods Refurbishment</h3>
                    <p>Color restoration, leather deep cleaning, edge paint repair, and hardware polish.</p>
                </div>
            </a>

            <a class="craft craft-shoes" href="pages/browse-services.php?category[]=8">
                <div class="craft-photo"><img src="assets/images/services/footwear-repair.jpg" alt="" width="1600" height="893" loading="lazy"></div>
                <div class="craft-label sewn">
                    <h3>Footwear Repair & Sole Replacement</h3>
                    <p>Resoling, heel tip restoration, leather stitching, and protective rubber sole addition.</p>
                </div>
            </a>
        </section>

        <?php if (!isset($_SESSION['user_id'])): ?>
            <a href="pages/register-expert.php" class="join"><span>Join as a repair expert</span></a>
        <?php endif; ?>
    </div>

</main>
