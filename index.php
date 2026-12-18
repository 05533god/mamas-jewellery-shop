<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDB();
$user = currentUser();
$flashes = getFlashes();

// Cart count from session
$cart = $_SESSION['cart'] ?? [];
$cartCount = 0;
foreach ($cart as $qty) {
    $cartCount += (int) $qty;
}

// Filters
$categorySlug = trim($_GET['category'] ?? '');
$search = trim($_GET['q'] ?? '');

// Fetch categories with product count and representative image
$categoriesRaw = $pdo->query(
    'SELECT c.*,
            COUNT(p.id) AS product_count,
            COALESCE(
                MAX(CASE WHEN p.image_path IS NOT NULL AND p.image_path <> "" THEN p.image_path END),
                ""
            ) AS sample_image
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id AND p.status = "active"
     GROUP BY c.id
     ORDER BY c.id ASC'
)->fetchAll();

// Map the 4 core luxury categories requested: Necklaces, Earrings, Bracelets, Rings
$catBySlug = [];
foreach ($categoriesRaw as $catRow) {
    $catBySlug[$catRow['slug']] = $catRow;
}

$featuredCategories = [
    [
        'label' => 'Necklaces',
        'slug' => 'necklaces',
        'subtitle' => '22K Chains & Pendants',
        'image' => $catBySlug['necklaces']['sample_image'] ?? 'uploads/products/jwl-2003.jpg',
        'count' => (int) ($catBySlug['necklaces']['product_count'] ?? 0),
    ],
    [
        'label' => 'Earrings',
        'slug' => 'earrings',
        'subtitle' => 'Royal Drops & Studs',
        'image' => $catBySlug['earrings']['sample_image'] ?? 'uploads/products/jwl-2005.jpg',
        'count' => (int) ($catBySlug['earrings']['product_count'] ?? 0),
    ],
    [
        'label' => 'Bracelets',
        'slug' => 'bracelets',
        'subtitle' => 'Ashanti Bangles & Cuffs',
        'image' => $catBySlug['bracelets']['sample_image'] ?? 'uploads/products/jwl-2004.jpg',
        'count' => (int) ($catBySlug['bracelets']['product_count'] ?? 0),
    ],
    [
        'label' => 'Rings',
        'slug' => 'rings',
        'subtitle' => 'Signets & Solitaires',
        'image' => $catBySlug['rings']['sample_image'] ?? 'uploads/products/jwl-2001.jpg',
        'count' => (int) ($catBySlug['rings']['product_count'] ?? 0),
    ],
];

// Fetch all active products (so live client-side search & category filter work instantaneously on all 8+ items)
$sql = 'SELECT p.*, c.name AS category_name, c.slug AS category_slug
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id
        WHERE p.status = "active"
        ORDER BY p.quantity > 0 DESC, p.id ASC';
$products = $pdo->query($sql)->fetchAll();

// Curated luxury ratings & badges per product code
$productMeta = [
    'JWL-2001' => ['badge' => 'Bestseller', 'rating' => '5.0', 'reviews' => 48],
    'JWL-2002' => ['badge' => 'Bestseller', 'rating' => '4.9', 'reviews' => 36],
    'JWL-2003' => ['badge' => 'New',        'rating' => '4.9', 'reviews' => 29],
    'JWL-2004' => ['badge' => 'Bestseller', 'rating' => '5.0', 'reviews' => 54],
    'JWL-2005' => ['badge' => 'New',        'rating' => '4.8', 'reviews' => 21],
    'JWL-2006' => ['badge' => 'Bestseller', 'rating' => '5.0', 'reviews' => 63],
    'JWL-2007' => ['badge' => 'New',        'rating' => '4.8', 'reviews' => 19],
    'JWL-2008' => ['badge' => 'New',        'rating' => '4.9', 'reviews' => 17],
];

$csrfToken = $_SESSION['csrf_token'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Mama's Jewelry | Luxury Gold &amp; Fine Jewellery in Ghana</title>
  <?php include __DIR__ . '/includes/pwa_head.php'; ?>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,600&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <style>
    :root {
      --ivory: #FAF7F2;
      --cream: #FFFDF9;
      --sand: #F2EBE0;
      --gold: #C9A227;
      --gold-dark: #A88418;
      --gold-soft: #F7F0DC;
      --ink: #121110;
      --ink-muted: #5C564E;
      --border-soft: rgba(201, 162, 39, 0.22);
    }

    * {
      box-sizing: border-box;
    }

    html {
      scroll-behavior: smooth;
    }

    body {
      font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
      background-color: var(--ivory);
      color: var(--ink);
      overflow-x: hidden;
    }

    h1, h2, h3, h4, .font-serif {
      font-family: 'Playfair Display', Georgia, serif;
    }

    .font-display {
      font-family: 'Cormorant Garamond', 'Playfair Display', Georgia, serif;
    }

    /* 1. Top Announcement Bar */
    .announcement-bar {
      background: var(--ink);
      color: #F7F0DC;
      font-size: 0.78rem;
      letter-spacing: 0.04em;
      padding: 0.55rem 1rem;
      text-align: center;
      border-bottom: 1px solid rgba(201, 162, 39, 0.35);
    }
    .announcement-bar span.gold-dot {
      color: var(--gold);
      margin: 0 0.4rem;
    }

    /* 2. Navbar */
    .luxury-nav {
      background: rgba(255, 253, 249, 0.94);
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      border-bottom: 1px solid rgba(18, 17, 16, 0.07);
      transition: box-shadow 0.25s ease;
    }
    .luxury-nav.scrolled {
      box-shadow: 0 10px 30px rgba(18, 17, 16, 0.06);
    }
    .brand-logo {
      font-family: 'Playfair Display', serif;
      font-weight: 700;
      font-size: 1.35rem;
      color: var(--ink);
      text-decoration: none;
      letter-spacing: 0.01em;
      display: inline-flex;
      align-items: center;
      gap: 0.55rem;
    }
    .brand-emblem {
      width: 34px;
      height: 34px;
      border-radius: 50%;
      background: linear-gradient(135deg, #D9B64E, #C9A227);
      color: #fff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.9rem;
      box-shadow: 0 4px 12px rgba(201, 162, 39, 0.3);
    }
    .nav-link-lux {
      color: var(--ink) !important;
      font-size: 0.9rem;
      font-weight: 500;
      padding: 0.5rem 0.9rem !important;
      position: relative;
      transition: color 0.2s ease;
    }
    .nav-link-lux:hover,
    .nav-link-lux.active {
      color: var(--gold-dark) !important;
    }
    .icon-btn-lux {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      border: 1px solid rgba(18, 17, 16, 0.12);
      background: #fff;
      color: var(--ink);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: all 0.2s ease;
      text-decoration: none;
      position: relative;
      cursor: pointer;
    }
    .icon-btn-lux:hover {
      border-color: var(--gold);
      color: var(--gold-dark);
      background: var(--gold-soft);
    }
    .cart-badge-count {
      position: absolute;
      top: -5px;
      right: -5px;
      min-width: 20px;
      height: 20px;
      padding: 0 5px;
      border-radius: 999px;
      background: var(--gold);
      color: #fff;
      font-size: 0.7rem;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      border: 2px solid #fff;
      transition: transform 0.25s cubic-bezier(0.34, 1.56, 0.64, 1);
    }
    .cart-badge-count.bump {
      transform: scale(1.3);
    }
    .btn-gold-lux {
      background: linear-gradient(135deg, #D4AF37, #C9A227);
      color: #fff;
      border: none;
      font-weight: 600;
      letter-spacing: 0.02em;
      border-radius: 999px;
      transition: all 0.25s ease;
      box-shadow: 0 6px 18px rgba(201, 162, 39, 0.26);
    }
    .btn-gold-lux:hover {
      background: linear-gradient(135deg, #C9A227, #A88418);
      color: #fff;
      transform: translateY(-1px);
      box-shadow: 0 10px 24px rgba(201, 162, 39, 0.34);
    }
    .btn-outline-lux {
      background: transparent;
      color: var(--ink);
      border: 1.5px solid var(--ink);
      font-weight: 600;
      border-radius: 999px;
      transition: all 0.25s ease;
    }
    .btn-outline-lux:hover {
      background: var(--ink);
      color: #fff;
      transform: translateY(-1px);
    }

    /* Search Drawer */
    .search-drawer {
      background: var(--cream);
      border-bottom: 1px solid var(--border-soft);
      display: none;
    }
    .search-drawer.open {
      display: block;
      animation: fadeSlideDown 0.22s ease;
    }
    @keyframes fadeSlideDown {
      from { opacity: 0; transform: translateY(-6px); }
      to { opacity: 1; transform: translateY(0); }
    }

    /* 3. Hero Section */
    .hero-section {
      background: radial-gradient(circle at 85% 20%, #F7EFE2 0%, var(--ivory) 65%);
      position: relative;
      overflow: hidden;
      padding: 2.5rem 0 3.5rem;
    }
    @media (min-width: 992px) {
      .hero-section {
        padding: 4rem 0 4.5rem;
      }
    }
    .hero-kicker {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      background: var(--gold-soft);
      color: var(--gold-dark);
      border: 1px solid rgba(201, 162, 39, 0.35);
      padding: 0.4rem 0.95rem;
      border-radius: 999px;
      font-size: 0.76rem;
      font-weight: 600;
      letter-spacing: 0.08em;
      text-transform: uppercase;
    }
    .hero-title {
      font-size: clamp(2.5rem, 5.5vw, 4.35rem);
      font-weight: 700;
      line-height: 1.08;
      color: var(--ink);
      letter-spacing: -0.01em;
    }
    .hero-title em {
      color: var(--gold-dark);
      font-style: italic;
    }
    .hero-subtext {
      color: var(--ink-muted);
      font-size: 1.05rem;
      line-height: 1.65;
      max-width: 500px;
    }
    .hero-image-card {
      position: relative;
      border-radius: 28px;
      overflow: hidden;
      box-shadow: 0 28px 60px rgba(18, 17, 16, 0.14);
      border: 1px solid rgba(201, 162, 39, 0.3);
      background: var(--sand);
    }
    .hero-image-card img {
      width: 100%;
      height: 430px;
      object-fit: cover;
      object-position: center top;
      display: block;
    }
    @media (min-width: 992px) {
      .hero-image-card img {
        height: 540px;
      }
    }
    .hero-floating-tag {
      position: absolute;
      bottom: 18px;
      left: 18px;
      right: 18px;
      background: rgba(255, 253, 249, 0.92);
      backdrop-filter: blur(10px);
      border: 1px solid rgba(201, 162, 39, 0.3);
      border-radius: 16px;
      padding: 0.85rem 1.1rem;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
    }

    /* 4. Trust Badges */
    .trust-strip {
      background: var(--cream);
      border-top: 1px solid rgba(18, 17, 16, 0.06);
      border-bottom: 1px solid rgba(18, 17, 16, 0.06);
    }
    .trust-item {
      display: flex;
      align-items: center;
      gap: 0.85rem;
      padding: 0.65rem 0.5rem;
    }
    .trust-icon {
      width: 44px;
      height: 44px;
      flex-shrink: 0;
      border-radius: 12px;
      background: var(--gold-soft);
      color: var(--gold-dark);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.1rem;
    }

    /* Section Headings */
    .section-eyebrow {
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.14em;
      text-transform: uppercase;
      color: var(--gold-dark);
      margin-bottom: 0.4rem;
    }
    .section-heading {
      font-size: clamp(1.75rem, 3.2vw, 2.5rem);
      font-weight: 700;
      color: var(--ink);
    }

    /* 5. Shop by Category */
    .cat-card-lux {
      display: block;
      text-decoration: none;
      color: var(--ink);
      background: var(--cream);
      border-radius: 20px;
      overflow: hidden;
      border: 1px solid rgba(18, 17, 16, 0.07);
      transition: all 0.3s ease;
      position: relative;
      cursor: pointer;
    }
    .cat-card-lux:hover,
    .cat-card-lux.active {
      transform: translateY(-6px);
      border-color: var(--gold);
      box-shadow: 0 18px 36px rgba(18, 17, 16, 0.08);
    }
    .cat-img-box {
      height: 210px;
      overflow: hidden;
      background: var(--sand);
      position: relative;
    }
    @media (min-width: 768px) {
      .cat-img-box {
        height: 240px;
      }
    }
    .cat-img-box img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      transition: transform 0.5s ease;
    }
    .cat-card-lux:hover .cat-img-box img {
      transform: scale(1.07);
    }

    /* 6. Featured Products */
    .filter-pill {
      border-radius: 999px;
      padding: 0.42rem 1.05rem;
      font-size: 0.84rem;
      font-weight: 600;
      border: 1px solid rgba(18, 17, 16, 0.14);
      background: #fff;
      color: var(--ink);
      cursor: pointer;
      transition: all 0.2s ease;
    }
    .filter-pill:hover,
    .filter-pill.active {
      background: var(--ink);
      color: #fff;
      border-color: var(--ink);
    }
    .product-card-lux {
      background: var(--cream);
      border-radius: 20px;
      border: 1px solid rgba(18, 17, 16, 0.08);
      overflow: hidden;
      height: 100%;
      display: flex;
      flex-direction: column;
      transition: transform 0.3s ease, box-shadow 0.3s ease, border-color 0.3s ease;
    }
    .product-card-lux:hover {
      transform: translateY(-6px);
      border-color: rgba(201, 162, 39, 0.6);
      box-shadow: 0 20px 42px rgba(18, 17, 16, 0.09);
    }
    .product-media {
      position: relative;
      height: 245px;
      overflow: hidden;
      background: var(--sand);
    }
    .product-media img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      transition: transform 0.55s ease;
    }
    .product-card-lux:hover .product-media img {
      transform: scale(1.07);
    }
    .badge-status-lux {
      position: absolute;
      top: 12px;
      left: 12px;
      padding: 0.3rem 0.72rem;
      border-radius: 999px;
      font-size: 0.7rem;
      font-weight: 700;
      letter-spacing: 0.05em;
      text-transform: uppercase;
    }
    .badge-bestseller {
      background: var(--ink);
      color: #F7E7B4;
    }
    .badge-new {
      background: var(--gold);
      color: #fff;
    }
    .quick-view-fab {
      position: absolute;
      top: 12px;
      right: 12px;
      width: 36px;
      height: 36px;
      border-radius: 50%;
      background: rgba(255, 253, 249, 0.92);
      border: 1px solid rgba(18, 17, 16, 0.1);
      color: var(--ink);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: all 0.2s ease;
      cursor: pointer;
    }
    .quick-view-fab:hover {
      background: var(--gold);
      color: #fff;
      border-color: var(--gold);
    }
    .star-row {
      color: var(--gold);
      font-size: 0.78rem;
    }
    .price-ghc {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-weight: 700;
      font-size: 1.08rem;
      color: var(--ink);
    }

    /* 7. Why Choose Us */
    .why-card {
      background: var(--cream);
      border: 1px solid rgba(201, 162, 39, 0.22);
      border-radius: 22px;
      padding: 2rem 1.75rem;
      height: 100%;
      transition: transform 0.25s ease, box-shadow 0.25s ease;
    }
    .why-card:hover {
      transform: translateY(-4px);
      box-shadow: 0 16px 34px rgba(18, 17, 16, 0.06);
    }
    .why-icon-circle {
      width: 58px;
      height: 58px;
      border-radius: 16px;
      background: linear-gradient(135deg, rgba(201, 162, 39, 0.16), rgba(201, 162, 39, 0.06));
      color: var(--gold-dark);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 1.4rem;
      margin-bottom: 1.25rem;
    }

    /* 8. Special Offer Banner */
    .promo-banner {
      background: linear-gradient(135deg, #161412 0%, #2A2318 55%, #161412 100%);
      color: #FFFDF9;
      border-radius: 28px;
      border: 1px solid rgba(201, 162, 39, 0.45);
      position: relative;
      overflow: hidden;
    }
    .promo-code-pill {
      display: inline-flex;
      align-items: center;
      gap: 0.65rem;
      background: rgba(201, 162, 39, 0.16);
      border: 1.5px dashed var(--gold);
      color: #F7E7B4;
      padding: 0.55rem 1.15rem;
      border-radius: 999px;
      font-weight: 700;
      letter-spacing: 0.1em;
      cursor: pointer;
    }

    /* 9. Testimonials */
    .testimonial-card {
      background: var(--cream);
      border: 1px solid rgba(18, 17, 16, 0.07);
      border-radius: 22px;
      padding: 1.75rem;
      height: 100%;
      box-shadow: 0 10px 26px rgba(18, 17, 16, 0.03);
    }
    .customer-avatar {
      width: 56px;
      height: 56px;
      border-radius: 50%;
      object-fit: cover;
      border: 2px solid var(--gold);
      flex-shrink: 0;
    }

    /* 10. Newsletter */
    .newsletter-box {
      background: var(--sand);
      border-radius: 28px;
      border: 1px solid rgba(201, 162, 39, 0.25);
    }

    /* 11. Footer */
    .luxury-footer {
      background: var(--ink);
      color: #D6CFC3;
      border-top: 2px solid rgba(201, 162, 39, 0.4);
    }
    .luxury-footer a {
      color: #D6CFC3;
      text-decoration: none;
      transition: color 0.2s ease;
    }
    .luxury-footer a:hover {
      color: var(--gold);
    }
    .payment-pill {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      background: rgba(255, 255, 255, 0.08);
      border: 1px solid rgba(255, 255, 255, 0.14);
      color: #FFFDF9;
      border-radius: 8px;
      padding: 0.35rem 0.7rem;
      font-size: 0.75rem;
      font-weight: 600;
    }
    .social-circle {
      width: 38px;
      height: 38px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.08);
      color: #FFFDF9;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      transition: all 0.2s ease;
    }
    .social-circle:hover {
      background: var(--gold);
      color: var(--ink) !important;
      transform: translateY(-2px);
    }

    /* Toast Notification */
    .lux-toast {
      position: fixed;
      bottom: 24px;
      right: 24px;
      z-index: 1080;
      background: var(--ink);
      color: #FFFDF9;
      border: 1px solid var(--gold);
      border-radius: 16px;
      padding: 0.9rem 1.2rem;
      box-shadow: 0 18px 40px rgba(0, 0, 0, 0.24);
      display: none;
      align-items: center;
      gap: 0.85rem;
      max-width: 350px;
    }
    .lux-toast.show {
      display: flex;
      animation: toastIn 0.28s ease;
    }
    @keyframes toastIn {
      from { opacity: 0; transform: translateY(14px); }
      to { opacity: 1; transform: translateY(0); }
    }
  </style>
</head>
<body>

  <!-- 1. Top Announcement Bar -->
  <div class="announcement-bar">
    <i class="fas fa-truck-fast me-1" style="color:var(--gold);"></i>
    Free delivery in Kumasi on orders over <strong>GH₵500</strong>
    <span class="gold-dot">|</span>
    Pay with <strong>Mobile Money</strong> or <strong>Card</strong>
  </div>

  <!-- 2. Navbar -->
  <nav class="navbar navbar-expand-lg luxury-nav sticky-top py-2">
    <div class="container">
      <a class="brand-logo" href="<?= e(url('index.php')) ?>">
        <span class="brand-emblem"><i class="fas fa-crown"></i></span>
        <span>Mama's Jewelry</span>
      </a>

      <!-- Mobile Quick Icons + Toggler -->
      <div class="d-flex align-items-center gap-2 d-lg-none">
        <button type="button" class="icon-btn-lux search-toggle-btn" aria-label="Search">
          <i class="fas fa-search"></i>
        </button>
        <a href="<?= e(url('cart.php')) ?>" class="icon-btn-lux" aria-label="Shopping Bag">
          <i class="fas fa-shopping-bag"></i>
          <span class="cart-badge-count js-cart-count"><?= $cartCount ?></span>
        </a>
        <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-label="Toggle navigation">
          <i class="fas fa-bars fs-5"></i>
        </button>
      </div>

      <div class="collapse navbar-collapse" id="mainNav">
        <ul class="navbar-nav mx-auto mb-2 mb-lg-0">
          <li class="nav-item"><a class="nav-link nav-link-lux active" href="#home">Home</a></li>
          <li class="nav-item"><a class="nav-link nav-link-lux" href="#shop">Shop</a></li>
          <li class="nav-item"><a class="nav-link nav-link-lux" href="#collections">Collections</a></li>
          <li class="nav-item"><a class="nav-link nav-link-lux" href="#about">About</a></li>
          <li class="nav-item"><a class="nav-link nav-link-lux" href="#contact">Contact</a></li>
        </ul>

        <div class="d-flex align-items-center gap-2 pt-2 pt-lg-0">
          <button type="button" class="icon-btn-lux d-none d-lg-inline-flex search-toggle-btn" title="Search Jewelry" aria-label="Search">
            <i class="fas fa-search"></i>
          </button>

          <a href="<?= e(url('cart.php')) ?>" class="icon-btn-lux d-none d-lg-inline-flex" title="View Bag" aria-label="Shopping Bag">
            <i class="fas fa-shopping-bag"></i>
            <span class="cart-badge-count js-cart-count"><?= $cartCount ?></span>
          </a>

          <?php if ($user): ?>
            <a href="<?= e(url('dashboard.php')) ?>" class="btn btn-gold-lux btn-sm px-3 py-2">
              <i class="fas fa-user-crown me-1"></i> Dashboard
            </a>
            <a href="<?= e(url('logout.php')) ?>" class="btn btn-outline-lux btn-sm px-3 py-2">Sign Out</a>
          <?php else: ?>
            <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-lux btn-sm px-3 py-2">
              <i class="far fa-user me-1"></i> Login
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </nav>

  <!-- Expandable Live Search Bar -->
  <div id="searchDrawer" class="search-drawer py-3 <?= $search !== '' ? 'open' : '' ?>">
    <div class="container">
      <div class="row justify-content-center">
        <div class="col-lg-8">
          <div class="input-group">
            <span class="input-group-text bg-white border-end-0" style="border-color:rgba(201,162,39,0.4);">
              <i class="fas fa-search" style="color:var(--gold-dark);"></i>
            </span>
            <input type="text"
                   id="liveSearchInput"
                   class="form-control border-start-0 shadow-none"
                   style="border-color:rgba(201,162,39,0.4);"
                   placeholder="Search gold necklaces, signet rings, 22K bangles, earrings..."
                   value="<?= e($search) ?>">
            <button type="button" id="clearSearchBtn" class="btn btn-outline-secondary">Clear</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <?php if (!empty($flashes)): ?>
    <div class="container mt-3">
      <?php foreach ($flashes as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show py-2 small rounded-3">
          <?= e($f['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <!-- 3. Hero Section -->
  <section id="home" class="hero-section">
    <div class="container">
      <div class="row align-items-center g-4 g-lg-5">
        <div class="col-lg-6 order-2 order-lg-1">
          <div class="hero-kicker mb-3">
            <i class="fas fa-sparkles"></i> Kumasi &bull; Accra &bull; Fine Ashanti Gold
          </div>
          <h1 class="hero-title mb-3">
            Shine Like <em>Royalty.</em>
          </h1>
          <p class="hero-subtext mb-4">
            Handcrafted gold &amp; luxury jewellery made for every queen in Ghana.
          </p>
          <div class="d-flex flex-wrap gap-3 mb-4">
            <a href="#shop" class="btn btn-gold-lux btn-lg px-4 py-3">
              Shop Now <i class="fas fa-arrow-right ms-2"></i>
            </a>
            <a href="#collections" class="btn btn-outline-lux btn-lg px-4 py-3">
              View Collections
            </a>
          </div>
          <div class="d-flex flex-wrap align-items-center gap-4 pt-2 small text-muted">
            <div><strong class="text-dark">22K &amp; 24K</strong> Certified Gold</div>
            <div><strong class="text-dark">2,500+</strong> Happy Queens</div>
            <div><strong class="text-dark">MoMo</strong> Instant Checkout</div>
          </div>
        </div>

        <div class="col-lg-6 order-1 order-lg-2">
          <div class="hero-image-card">
            <img src="<?= e(url('assets/img/hero-queen.jpg')) ?>" alt="Ghanaian woman wearing handcrafted 22K gold jewelry">
            <div class="hero-floating-tag">
              <div>
                <div class="small fw-bold text-uppercase" style="color:var(--gold-dark);letter-spacing:0.08em;">Royal Bridal Edit</div>
                <div class="fw-semibold small text-dark">Ohemaa 24K Gold Collection</div>
              </div>
              <a href="#shop" class="btn btn-gold-lux btn-sm px-3">Explore</a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 4. Trust Badges Row -->
  <section class="trust-strip py-3">
    <div class="container">
      <div class="row row-cols-2 row-cols-lg-4 g-2 g-md-3">
        <div class="col">
          <div class="trust-item">
            <div class="trust-icon"><i class="fas fa-certificate"></i></div>
            <div>
              <div class="fw-bold small">Authentic Gold</div>
              <div class="text-muted" style="font-size:0.75rem;">Hallmarked 14K–24K purity</div>
            </div>
          </div>
        </div>
        <div class="col">
          <div class="trust-item">
            <div class="trust-icon"><i class="fas fa-shield-halved"></i></div>
            <div>
              <div class="fw-bold small">Secure Payment</div>
              <div class="text-muted" style="font-size:0.75rem;">MTN MoMo, Telecel &amp; Cards</div>
            </div>
          </div>
        </div>
        <div class="col">
          <div class="trust-item">
            <div class="trust-icon"><i class="fas fa-shipping-fast"></i></div>
            <div>
              <div class="fw-bold small">Fast Delivery</div>
              <div class="text-muted" style="font-size:0.75rem;">Same-day in Kumasi &amp; Accra</div>
            </div>
          </div>
        </div>
        <div class="col">
          <div class="trust-item">
            <div class="trust-icon"><i class="fas fa-rotate-left"></i></div>
            <div>
              <div class="fw-bold small">Easy Returns</div>
              <div class="text-muted" style="font-size:0.75rem;">7-day hassle-free exchange</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 5. Shop by Category -->
  <section id="collections" class="py-5">
    <div class="container py-lg-2">
      <div class="text-center mb-4 mb-lg-5">
        <div class="section-eyebrow">Curated Collections</div>
        <h2 class="section-heading mb-2">Shop by Category</h2>
        <p class="text-muted small mx-auto" style="max-width:520px;">
          Every piece is crafted to celebrate Ghanaian heritage, modern elegance, and everyday luxury.
        </p>
      </div>

      <div class="row row-cols-2 row-cols-lg-4 g-3 g-lg-4">
        <?php foreach ($featuredCategories as $cat): ?>
          <div class="col">
            <a href="#shop"
               class="cat-card-lux js-category-filter <?= $categorySlug === $cat['slug'] ? 'active' : '' ?>"
               data-category="<?= e($cat['slug']) ?>">
              <div class="cat-img-box">
                <img src="<?= e(url($cat['image'])) ?>" alt="<?= e($cat['label']) ?>">
              </div>
              <div class="p-3 p-md-4 text-center">
                <h5 class="font-serif fw-bold mb-1"><?= e($cat['label']) ?></h5>
                <div class="text-muted small"><?= e($cat['subtitle']) ?></div>
              </div>
            </a>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- 6. Featured Products / Best Sellers -->
  <section id="shop" class="py-5" style="background:var(--cream);border-top:1px solid rgba(18,17,16,0.05);border-bottom:1px solid rgba(18,17,16,0.05);">
    <div class="container py-lg-2">
      <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
        <div>
          <div class="section-eyebrow">Signature Pieces</div>
          <h2 class="section-heading mb-1">Featured Products &amp; Best Sellers</h2>
          <p class="text-muted small mb-0" id="catalogStatusText">
            Showing <span id="visibleCount"><?= count($products) ?></span> luxury pieces
          </p>
        </div>

        <div class="d-flex flex-wrap gap-2">
          <button type="button" class="filter-pill js-filter-pill <?= $categorySlug === '' ? 'active' : '' ?>" data-category="">All</button>
          <button type="button" class="filter-pill js-filter-pill <?= $categorySlug === 'necklaces' ? 'active' : '' ?>" data-category="necklaces">Necklaces</button>
          <button type="button" class="filter-pill js-filter-pill <?= $categorySlug === 'earrings' ? 'active' : '' ?>" data-category="earrings">Earrings</button>
          <button type="button" class="filter-pill js-filter-pill <?= $categorySlug === 'bracelets' ? 'active' : '' ?>" data-category="bracelets">Bracelets</button>
          <button type="button" class="filter-pill js-filter-pill <?= $categorySlug === 'rings' ? 'active' : '' ?>" data-category="rings">Rings</button>
        </div>
      </div>

      <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-4" id="productsGrid">
        <?php foreach ($products as $index => $p): ?>
          <?php
            $qty = (int) $p['quantity'];
            $inStock = $qty > 0;
            $code = $p['product_code'] ?? '';
            $meta = $productMeta[$code] ?? ['badge' => ($index % 2 === 0 ? 'Bestseller' : 'New'), 'rating' => '4.9', 'reviews' => 24];
            $badgeLabel = $meta['badge'];
            $searchBlob = strtolower(trim(
                $p['name'] . ' ' .
                $p['category_name'] . ' ' .
                $p['category_slug'] . ' ' .
                ($p['karat'] ?? '') . ' ' .
                ($p['material'] ?? '') . ' ' .
                ($p['gemstone_type'] ?? '') . ' ' .
                ($p['description'] ?? '')
            ));
          ?>
          <div class="col js-product-item"
               data-category="<?= e($p['category_slug']) ?>"
               data-search="<?= e($searchBlob) ?>">
            <div class="product-card-lux">
              <div class="product-media">
                <?php if (!empty($p['image_path'])): ?>
                  <img src="<?= e(url($p['image_path'])) ?>" alt="<?= e($p['name']) ?>">
                <?php else: ?>
                  <div class="w-100 h-100 d-flex align-items-center justify-content-center" style="color:var(--gold);">
                    <i class="fas fa-gem fa-3x"></i>
                  </div>
                <?php endif; ?>

                <span class="badge-status-lux <?= $badgeLabel === 'Bestseller' ? 'badge-bestseller' : 'badge-new' ?>">
                  <?= e($badgeLabel) ?>
                </span>

                <button type="button"
                        class="quick-view-fab quick-view-btn"
                        data-bs-toggle="modal"
                        data-bs-target="#productModal"
                        data-name="<?= e($p['name']) ?>"
                        data-category="<?= e($p['category_name']) ?>"
                        data-code="<?= e($p['product_code']) ?>"
                        data-price="GH₵<?= number_format((float) $p['price'], 2) ?>"
                        data-karat="<?= e($p['karat']) ?>"
                        data-material="<?= e($p['material']) ?>"
                        data-purity="<?= e($p['gold_purity']) ?>"
                        data-weight="<?= number_format((float) $p['weight_grams'], 2) ?>g"
                        data-gemstone="<?= e($p['gemstone_type'] ? $p['gemstone_type'] . ' (' . $p['gemstone_carat'] . ' ct)' : 'None') ?>"
                        data-style="<?= e($p['design_style']) ?>"
                        data-desc="<?= e($p['description']) ?>"
                        data-img="<?= e(!empty($p['image_path']) ? url($p['image_path']) : '') ?>"
                        data-id="<?= (int) $p['id'] ?>"
                        data-instock="<?= $inStock ? '1' : '0' ?>"
                        title="Quick View">
                  <i class="far fa-eye"></i>
                </button>
              </div>

              <div class="p-3 p-md-4 d-flex flex-column flex-grow-1">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span class="text-uppercase fw-semibold" style="font-size:0.7rem;letter-spacing:0.08em;color:var(--gold-dark);">
                    <?= e($p['category_name']) ?>
                  </span>
                  <div class="star-row" title="<?= e($meta['rating']) ?> out of 5 stars">
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <i class="fas fa-star"></i>
                    <span class="text-muted ms-1" style="font-size:0.72rem;">(<?= (int) $meta['reviews'] ?>)</span>
                  </div>
                </div>

                <h6 class="font-serif fw-bold fs-6 mb-2"><?= e($p['name']) ?></h6>

                <div class="mt-auto pt-2">
                  <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="price-ghc">GH₵<?= number_format((float) $p['price'], 2) ?></span>
                    <?php if (!empty($p['karat'])): ?>
                      <span class="badge rounded-pill" style="background:var(--gold-soft);color:var(--gold-dark);font-weight:600;">
                        <?= e($p['karat']) ?>
                      </span>
                    <?php endif; ?>
                  </div>

                  <?php if ($inStock): ?>
                    <form method="POST" action="<?= e(url('cart.php')) ?>" class="js-add-cart-form">
                      <?= csrfField() ?>
                      <input type="hidden" name="action" value="add">
                      <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                      <button type="submit" class="btn btn-gold-lux w-100 py-2">
                        <i class="fas fa-shopping-bag me-2"></i>Add to Cart
                      </button>
                    </form>
                  <?php else: ?>
                    <button type="button" class="btn btn-secondary w-100 py-2 rounded-pill" disabled>Sold Out</button>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- Empty Search State -->
      <div id="emptySearchState" class="text-center py-5 d-none">
        <i class="fas fa-gem fa-3x mb-3" style="color:var(--gold);"></i>
        <h4 class="font-serif fw-bold">No matching jewellery found</h4>
        <p class="text-muted small mb-3">Try searching for "22K", "Ring", "Necklace", or reset your filters.</p>
        <button type="button" id="resetCatalogBtn" class="btn btn-gold-lux px-4 py-2">Show All Pieces</button>
      </div>
    </div>
  </section>

  <!-- 7. Why Choose Us -->
  <section id="about" class="py-5">
    <div class="container py-lg-2">
      <div class="text-center mb-4 mb-lg-5">
        <div class="section-eyebrow">The Mama's Promise</div>
        <h2 class="section-heading mb-2">Why Choose Us</h2>
        <p class="text-muted small mx-auto" style="max-width:520px;">
          Trusted by brides, professionals, and families across Ghana for heirloom-grade gold and warm service.
        </p>
      </div>

      <div class="row g-4">
        <div class="col-md-4">
          <div class="why-card text-center">
            <div class="why-icon-circle mx-auto"><i class="fas fa-award"></i></div>
            <h5 class="font-serif fw-bold mb-2">Quality Guaranteed</h5>
            <p class="text-muted small mb-0">
              Every piece is hallmarked, weighed, and verified by master Ashanti goldsmiths in Adum, Kumasi.
            </p>
          </div>
        </div>
        <div class="col-md-4">
          <div class="why-card text-center">
            <div class="why-icon-circle mx-auto"><i class="fas fa-mobile-screen-button"></i></div>
            <h5 class="font-serif fw-bold mb-2">Pay with MoMo</h5>
            <p class="text-muted small mb-0">
              Seamless checkout with MTN Mobile Money, Telecel Cash, Visa, and Mastercard—safe and instant.
            </p>
          </div>
        </div>
        <div class="col-md-4">
          <div class="why-card text-center">
            <div class="why-icon-circle mx-auto"><i class="fas fa-truck-fast"></i></div>
            <h5 class="font-serif fw-bold mb-2">Delivery Across Ghana</h5>
            <p class="text-muted small mb-0">
              Insured, discreet doorstep delivery to Kumasi, Accra, Takoradi, Tamale, and all 16 regions.
            </p>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 8. Special Offer Banner -->
  <section class="py-3">
    <div class="container">
      <div class="promo-banner p-4 p-md-5 text-center text-lg-start">
        <div class="row align-items-center g-4">
          <div class="col-lg-8">
            <span class="badge rounded-pill px-3 py-2 mb-3" style="background:rgba(201,162,39,0.2);color:#F7E7B4;letter-spacing:0.08em;">
              LIMITED TIME WELCOME GIFT
            </span>
            <h2 class="font-serif fw-bold display-6 mb-2">
              20% Off Your First Order &ndash; Use Code: <span style="color:var(--gold);">MAMA20</span>
            </h2>
            <p class="mb-0 opacity-75">
              Treat yourself or someone special to authentic Ghanaian gold with complimentary luxury gift packaging.
            </p>
          </div>
          <div class="col-lg-4 text-lg-end d-flex flex-column flex-sm-row flex-lg-column align-items-center align-items-lg-end justify-content-center gap-3">
            <button type="button" class="promo-code-pill" id="copyPromoBtn" data-code="MAMA20">
              <span>MAMA20</span>
              <i class="far fa-copy"></i>
            </button>
            <a href="#shop" class="btn btn-gold-lux px-4 py-2">Claim Offer Now</a>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 9. Customer Testimonials -->
  <section class="py-5">
    <div class="container py-lg-2">
      <div class="text-center mb-4 mb-lg-5">
        <div class="section-eyebrow">Royal Reviews</div>
        <h2 class="section-heading mb-2">Loved Across Ghana</h2>
        <p class="text-muted small mb-0">Real stories from queens wearing Mama's Jewelry</p>
      </div>

      <div class="row g-4">
        <div class="col-md-4">
          <div class="testimonial-card d-flex flex-column">
            <div class="star-row mb-3">
              <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
            </div>
            <p class="text-muted small flex-grow-1 mb-4" style="line-height:1.7;">
              "My Ohemaa bridal necklace arrived in Adum the very same afternoon! The 24K shine is breathtaking and the velvet box felt so royal."
            </p>
            <div class="d-flex align-items-center gap-3">
              <img src="https://images.unsplash.com/photo-1531123897727-8f129e1688ce?auto=format&fit=crop&w=200&q=80"
                   onerror="this.onerror=null;this.src='<?= e(url('uploads/products/jwl-2006.jpg')) ?>';"
                   alt="Akosua Mensah"
                   class="customer-avatar">
              <div>
                <div class="fw-bold small">Akosua Mensah</div>
                <div class="text-muted" style="font-size:0.76rem;"><i class="fas fa-location-dot me-1" style="color:var(--gold-dark);"></i>Kumasi</div>
              </div>
            </div>
          </div>
        </div>

        <div class="col-md-4">
          <div class="testimonial-card d-flex flex-column">
            <div class="star-row mb-3">
              <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
            </div>
            <p class="text-muted small flex-grow-1 mb-4" style="line-height:1.7;">
              "Paying with MTN MoMo was effortless and delivery to East Legon took less than 24 hours. Everyone asks where I got my Sankofa pendant!"
            </p>
            <div class="d-flex align-items-center gap-3">
              <img src="https://images.unsplash.com/photo-1523824921871-d6f1a15151f1?auto=format&fit=crop&w=200&q=80"
                   onerror="this.onerror=null;this.src='<?= e(url('uploads/products/jwl-2003.jpg')) ?>';"
                   alt="Nana Ama Boateng"
                   class="customer-avatar">
              <div>
                <div class="fw-bold small">Nana Ama Boateng</div>
                <div class="text-muted" style="font-size:0.76rem;"><i class="fas fa-location-dot me-1" style="color:var(--gold-dark);"></i>Accra</div>
              </div>
            </div>
          </div>
        </div>

        <div class="col-md-4">
          <div class="testimonial-card d-flex flex-column">
            <div class="star-row mb-3">
              <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
            </div>
            <p class="text-muted small flex-grow-1 mb-4" style="line-height:1.7;">
              "The craftsmanship on my Gye Nyame ring and bangles is unmatched. True Ghanaian luxury with honest pricing and great customer care."
            </p>
            <div class="d-flex align-items-center gap-3">
              <img src="https://images.unsplash.com/photo-1567532939604-b6b5b0db2604?auto=format&fit=crop&w=200&q=80"
                   onerror="this.onerror=null;this.src='<?= e(url('uploads/products/jwl-2004.jpg')) ?>';"
                   alt="Efua Arthur"
                   class="customer-avatar">
              <div>
                <div class="fw-bold small">Efua Arthur</div>
                <div class="text-muted" style="font-size:0.76rem;"><i class="fas fa-location-dot me-1" style="color:var(--gold-dark);"></i>Takoradi</div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- 10. Newsletter -->
  <section class="py-4 pb-5">
    <div class="container">
      <div class="newsletter-box p-4 p-md-5 text-center">
        <div class="section-eyebrow">VIP Gold Club</div>
        <h2 class="section-heading mb-2">Join the Gold Club &ndash; Get 10% off</h2>
        <p class="text-muted small mx-auto mb-4" style="max-width:480px;">
          Be the first to preview new 22K Ashanti arrivals, bridal trunk shows, and private member offers.
        </p>

        <form id="newsletterForm" class="mx-auto" style="max-width:480px;">
          <div class="input-group input-group-lg bg-white rounded-pill p-1 border" style="border-color:rgba(201,162,39,0.4) !important;">
            <input type="email" id="newsletterEmail" class="form-control border-0 bg-transparent shadow-none ps-4 fs-6" placeholder="Enter your email address" required>
            <button type="submit" class="btn btn-gold-lux px-4">Join Now</button>
          </div>
        </form>
        <div id="newsletterMsg" class="small fw-semibold mt-3 d-none" style="color:var(--gold-dark);"></div>
      </div>
    </div>
  </section>

  <!-- 11. Footer -->
  <footer id="contact" class="luxury-footer pt-5 pb-4">
    <div class="container">
      <div class="row g-4 pb-4 border-bottom" style="border-color:rgba(255,255,255,0.1) !important;">
        <div class="col-lg-4">
          <div class="d-flex align-items-center gap-2 mb-3">
            <span class="brand-emblem"><i class="fas fa-crown"></i></span>
            <span class="font-serif fw-bold fs-4 text-white">Mama's Jewelry</span>
          </div>
          <p class="small mb-3" style="line-height:1.7;">
            Ghana's destination for handcrafted 14K, 18K, 22K &amp; 24K gold jewellery, diamond solitaires, and royal bridal sets—made with pride in Kumasi.
          </p>
          <div class="d-flex gap-2">
            <a href="#contact" class="social-circle" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
            <a href="#contact" class="social-circle" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
            <a href="#contact" class="social-circle" aria-label="TikTok"><i class="fab fa-tiktok"></i></a>
            <a href="#contact" class="social-circle" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
          </div>
        </div>

        <div class="col-6 col-lg-2">
          <h6 class="text-white fw-bold mb-3">Quick Links</h6>
          <ul class="list-unstyled small d-flex flex-column gap-2">
            <li><a href="#home">Home</a></li>
            <li><a href="#shop">Shop All</a></li>
            <li><a href="#collections">Collections</a></li>
            <li><a href="#about">About Us</a></li>
            <li><a href="<?= e(url('cart.php')) ?>">Shopping Bag</a></li>
            <li><a href="<?= e(url('login.php')) ?>">Customer Login</a></li>
          </ul>
        </div>

        <div class="col-6 col-lg-3">
          <h6 class="text-white fw-bold mb-3">Contact Us</h6>
          <ul class="list-unstyled small d-flex flex-column gap-2">
            <li><i class="fas fa-location-dot me-2" style="color:var(--gold);"></i>Prempeh II Street, Adum, Kumasi, Ghana</li>
            <li><i class="fas fa-phone me-2" style="color:var(--gold);"></i><?= e(setting('shop_phone', '+233 24 410 0101')) ?></li>
            <li><i class="fas fa-envelope me-2" style="color:var(--gold);"></i><?= e(setting('shop_email', 'owner@mamasjewelry.com.gh')) ?></li>
            <li><i class="fas fa-clock me-2" style="color:var(--gold);"></i>Mon &ndash; Sat: 8:30 AM &ndash; 6:30 PM</li>
          </ul>
        </div>

        <div class="col-lg-3">
          <h6 class="text-white fw-bold mb-3">Accepted Payments</h6>
          <div class="d-flex flex-wrap gap-2">
            <span class="payment-pill"><i class="fas fa-mobile-screen-button text-warning"></i> MTN MoMo</span>
            <span class="payment-pill"><i class="fas fa-wallet text-danger"></i> Telecel Cash</span>
            <span class="payment-pill"><i class="fab fa-cc-visa text-info"></i> Visa</span>
            <span class="payment-pill"><i class="fab fa-cc-mastercard text-warning"></i> Mastercard</span>
          </div>
        </div>
      </div>

      <div class="d-flex flex-column flex-md-row justify-content-between align-items-center pt-4 small gap-2">
        <div>&copy; <?= date('Y') ?> Mama's Jewelry Shop, Kumasi, Ghana. All rights reserved.</div>
        <div>Crafted with <i class="fas fa-heart" style="color:var(--gold);"></i> for every Queen in Ghana.</div>
      </div>
    </div>
  </footer>

  <!-- Product Quick-View Modal -->
  <div class="modal fade" id="productModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <div class="modal-content border-0 shadow-lg overflow-hidden" style="border-radius:22px;background:var(--cream);">
        <div class="row g-0">
          <div class="col-md-6 d-flex align-items-center justify-content-center" style="min-height:320px;background:var(--sand);">
            <img id="qvImg" src="" alt="Jewelry Preview" class="w-100 h-100" style="object-fit:cover;max-height:440px;">
          </div>
          <div class="col-md-6 p-4 d-flex flex-column">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <span id="qvCategory" class="badge rounded-pill" style="background:var(--gold-soft);color:var(--gold-dark);"></span>
              <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <h4 id="qvName" class="font-serif fw-bold mb-1"></h4>
            <div id="qvCode" class="text-muted small mb-2"></div>
            <div id="qvPrice" class="fs-4 fw-bold mb-3" style="color:var(--gold-dark);"></div>
            <p id="qvDesc" class="text-muted small mb-3"></p>

            <ul class="list-group list-group-flush small mb-4 bg-transparent">
              <li class="list-group-item bg-transparent px-0 d-flex justify-content-between"><span class="text-muted">Metal &amp; Karat</span><strong id="qvMetal"></strong></li>
              <li class="list-group-item bg-transparent px-0 d-flex justify-content-between"><span class="text-muted">Hallmark Purity</span><strong id="qvPurity"></strong></li>
              <li class="list-group-item bg-transparent px-0 d-flex justify-content-between"><span class="text-muted">Weight</span><strong id="qvWeight"></strong></li>
              <li class="list-group-item bg-transparent px-0 d-flex justify-content-between"><span class="text-muted">Gemstone</span><strong id="qvGem"></strong></li>
              <li class="list-group-item bg-transparent px-0 d-flex justify-content-between"><span class="text-muted">Design Style</span><strong id="qvStyle"></strong></li>
            </ul>

            <form method="POST" action="<?= e(url('cart.php')) ?>" class="mt-auto js-add-cart-form">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="add">
              <input type="hidden" name="product_id" id="qvProductId" value="">
              <button type="submit" id="qvAddBtn" class="btn btn-gold-lux w-100 py-2">
                <i class="fas fa-shopping-bag me-2"></i>Add to Cart
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Luxury Toast Notification -->
  <div id="luxToast" class="lux-toast" role="status" aria-live="polite">
    <span class="brand-emblem" style="width:30px;height:30px;flex-shrink:0;"><i class="fas fa-check"></i></span>
    <div class="small flex-grow-1" id="luxToastMsg">Added to your bag!</div>
    <a href="<?= e(url('cart.php')) ?>" class="btn btn-gold-lux btn-sm px-3">View Bag</a>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="<?= e(url('assets/js/pwa.js')) ?>"></script>
  <script>
    (function () {
      const nav = document.querySelector('.luxury-nav');
      window.addEventListener('scroll', function () {
        if (window.scrollY > 12) {
          nav.classList.add('scrolled');
        } else {
          nav.classList.remove('scrolled');
        }
      });

      // Search drawer toggle
      const searchDrawer = document.getElementById('searchDrawer');
      const searchInput = document.getElementById('liveSearchInput');
      const clearSearchBtn = document.getElementById('clearSearchBtn');
      const resetCatalogBtn = document.getElementById('resetCatalogBtn');

      document.querySelectorAll('.search-toggle-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
          searchDrawer.classList.toggle('open');
          if (searchDrawer.classList.contains('open')) {
            searchInput.focus();
          }
        });
      });

      // Category & Search filtering
      let activeCategory = <?= json_encode($categorySlug) ?>;
      const productItems = document.querySelectorAll('.js-product-item');
      const visibleCountEl = document.getElementById('visibleCount');
      const emptyStateEl = document.getElementById('emptySearchState');
      const filterPills = document.querySelectorAll('.js-filter-pill');
      const catCards = document.querySelectorAll('.js-category-filter');

      function applyFilters() {
        const query = (searchInput.value || '').trim().toLowerCase();
        let shown = 0;

        productItems.forEach(function (item) {
          const itemCat = item.dataset.category || '';
          const itemSearch = item.dataset.search || '';
          const matchesCat = !activeCategory || itemCat === activeCategory;
          const matchesQuery = !query || itemSearch.indexOf(query) !== -1;

          if (matchesCat && matchesQuery) {
            item.classList.remove('d-none');
            shown++;
          } else {
            item.classList.add('d-none');
          }
        });

        visibleCountEl.textContent = shown;
        if (shown === 0) {
          emptyStateEl.classList.remove('d-none');
        } else {
          emptyStateEl.classList.add('d-none');
        }

        filterPills.forEach(function (pill) {
          pill.classList.toggle('active', (pill.dataset.category || '') === activeCategory);
        });
        catCards.forEach(function (card) {
          card.classList.toggle('active', (card.dataset.category || '') === activeCategory);
        });
      }

      searchInput.addEventListener('input', function () {
        applyFilters();
        if (searchInput.value.trim().length > 0) {
          const shopEl = document.getElementById('shop');
          if (shopEl && window.scrollY < shopEl.offsetTop - 250) {
            shopEl.scrollIntoView({ behavior: 'smooth' });
          }
        }
      });

      clearSearchBtn.addEventListener('click', function () {
        searchInput.value = '';
        applyFilters();
        searchInput.focus();
      });

      if (resetCatalogBtn) {
        resetCatalogBtn.addEventListener('click', function () {
          searchInput.value = '';
          activeCategory = '';
          applyFilters();
        });
      }

      filterPills.forEach(function (pill) {
        pill.addEventListener('click', function () {
          activeCategory = pill.dataset.category || '';
          applyFilters();
        });
      });

      catCards.forEach(function (card) {
        card.addEventListener('click', function () {
          activeCategory = card.dataset.category || '';
          applyFilters();
        });
      });

      applyFilters();

      // Quick View modal population
      document.querySelectorAll('.quick-view-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
          document.getElementById('qvName').textContent = btn.dataset.name || '';
          document.getElementById('qvCategory').textContent = btn.dataset.category || '';
          document.getElementById('qvCode').textContent = 'SKU: ' + (btn.dataset.code || '');
          document.getElementById('qvPrice').textContent = btn.dataset.price || '';
          document.getElementById('qvDesc').textContent = btn.dataset.desc || '';
          document.getElementById('qvMetal').textContent = (btn.dataset.karat || '') + ' ' + (btn.dataset.material || '');
          document.getElementById('qvPurity').textContent = btn.dataset.purity || 'N/A';
          document.getElementById('qvWeight').textContent = btn.dataset.weight || '';
          document.getElementById('qvGem').textContent = btn.dataset.gemstone || 'None';
          document.getElementById('qvStyle').textContent = btn.dataset.style || '';
          document.getElementById('qvProductId').value = btn.dataset.id || '';

          const imgEl = document.getElementById('qvImg');
          if (btn.dataset.img) {
            imgEl.src = btn.dataset.img;
            imgEl.style.display = 'block';
          } else {
            imgEl.style.display = 'none';
          }

          const addBtn = document.getElementById('qvAddBtn');
          const inStock = btn.dataset.instock === '1';
          addBtn.disabled = !inStock;
          addBtn.innerHTML = inStock
            ? '<i class="fas fa-shopping-bag me-2"></i>Add to Cart'
            : 'Sold Out';
        });
      });

      // Toast helper
      let toastTimer = null;
      function showToast(msg) {
        const toast = document.getElementById('luxToast');
        document.getElementById('luxToastMsg').textContent = msg;
        toast.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
          toast.classList.remove('show');
        }, 3800);
      }

      // AJAX Add to Cart
      document.querySelectorAll('.js-add-cart-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
          e.preventDefault();
          const btn = form.querySelector('button[type="submit"]');
          const originalHtml = btn.innerHTML;
          btn.disabled = true;
          btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Adding...';

          const formData = new FormData(form);
          formData.append('ajax', '1');

          fetch(form.action, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
          })
            .then(function (res) { return res.json(); })
            .then(function (data) {
              if (data && data.success) {
                document.querySelectorAll('.js-cart-count').forEach(function (badge) {
                  badge.textContent = data.cartCount;
                  badge.classList.remove('bump');
                  void badge.offsetWidth;
                  badge.classList.add('bump');
                  setTimeout(function () { badge.classList.remove('bump'); }, 300);
                });
                showToast(data.message || 'Added to your bag!');
              } else {
                showToast((data && data.message) || 'Could not add item.');
              }
            })
            .catch(function () {
              form.submit();
            })
            .finally(function () {
              btn.disabled = false;
              btn.innerHTML = originalHtml;
            });
        });
      });

      // Copy promo code
      const copyPromoBtn = document.getElementById('copyPromoBtn');
      if (copyPromoBtn) {
        copyPromoBtn.addEventListener('click', function () {
          const code = copyPromoBtn.dataset.code || 'MAMA20';
          if (navigator.clipboard) {
            navigator.clipboard.writeText(code);
          }
          showToast('Promo code ' + code + ' copied! Use at checkout.');
        });
      }

      // Newsletter submit
      const newsletterForm = document.getElementById('newsletterForm');
      if (newsletterForm) {
        newsletterForm.addEventListener('submit', function (e) {
          e.preventDefault();
          const email = document.getElementById('newsletterEmail').value.trim();
          const msgEl = document.getElementById('newsletterMsg');
          if (email) {
            msgEl.textContent = 'Welcome to the Gold Club, Queen! Your 10% off code is GOLD10.';
            msgEl.classList.remove('d-none');
            newsletterForm.reset();
          }
        });
      }
    })();
  </script>
</body>
</html>
