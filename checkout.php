<?php
require_once 'config/config.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = $_SESSION['user_id'] ?? null;
$alerts = [];
$selectedCartIds = $_SESSION['selected_cart_ids'] ?? [];

if (!is_array($selectedCartIds)) {
    $selectedCartIds = [];
}

if ($userId === null) {
    header('Location: member_login.php?redirect=' . urlencode('checkout.php'));
    exit;
}

if (empty($selectedCartIds)) {
    header('Location: cart.php');
    exit;
}

$addresses = [];
try {
    $addrStmt = $pdo->prepare(
        'SELECT AddressId, RecipientName, PhoneNumber, Email, FullAddress, IsDefault
         FROM Addresses
         WHERE UserId = :user_id
         ORDER BY IsDefault DESC, AddressId ASC'
    );
    $addrStmt->execute([':user_id' => $userId]);
    $addresses = $addrStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $alerts[] = ['type' => 'danger', 'text' => 'Failed to load addresses: ' . $e->getMessage()];
}

$cartItems = [];
$cartTotal = 0.0;
$totalItems = 0;

try {
    $cartSql = '
        SELECT
            c.CartId,
            c.ProductId,
            c.Quantity,
            p.ProductName,
            p.Price,
            p.StockQuantity,
            (SELECT pi.ImageUrl
             FROM ProductImages pi
             WHERE pi.ProductId = p.ProductId
             ORDER BY pi.IsPrimary DESC
             LIMIT 1) AS ProductImageUrl
        FROM Carts c
        JOIN Products p ON c.ProductId = p.ProductId
        WHERE c.UserId = :user_id';

    $cartParams = [':user_id' => $userId];
    $cartPlaceholders = [];

    foreach ($selectedCartIds as $index => $cartId) {
        $placeholder = ':cart_id_' . $index;
        $cartPlaceholders[] = $placeholder;
        $cartParams[$placeholder] = $cartId;
    }

    $cartSql .= ' AND c.CartId IN (' . implode(', ', $cartPlaceholders) . ')';
    $cartSql .= ' ORDER BY c.AddedDate DESC';

    $cartStmt = $pdo->prepare($cartSql);
    $cartStmt->execute($cartParams);
    $cartItems = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($cartItems as $item) {
        $quantity = (int) $item['Quantity'];
        $price = (float) $item['Price'];
        $totalItems += $quantity;
        $cartTotal += ($price * $quantity);
    }
} catch (Exception $e) {
    $alerts[] = ['type' => 'danger', 'text' => 'Failed to load cart: ' . $e->getMessage()];
}

if (empty($cartItems)) {
    unset($_SESSION['selected_cart_ids']);
    header('Location: cart.php');
    exit;
}

$subtotal = $cartTotal;
$shippingFee = $subtotal >= 50 ? 0 : 8;
$taxRate = 0.06;
$tax = round($subtotal * $taxRate, 2);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid token']);
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'validate_coupon') {
        $coupon = trim((string) ($_POST['coupon'] ?? ''));

        if ($coupon === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Coupon code is required']);
            exit;
        }

        if ($coupon === 'WELCOME10') {
            $discountAmount = round($subtotal * 0.10, 2);
            echo json_encode([
                'success' => true,
                'discount' => $discountAmount,
                'message' => '10% discount applied!'
            ]);
            exit;
        }

        if ($coupon === 'SAVE20') {
            $discountAmount = 20;
            echo json_encode([
                'success' => true,
                'discount' => $discountAmount,
                'message' => 'RM 20 discount applied!'
            ]);
            exit;
        }

        http_response_code(400);
        echo json_encode(['error' => 'Invalid coupon code']);
        exit;
    }
}

$totalAmount = $subtotal + $shippingFee + $tax;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout | BM Commerce</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        :root {
            --bg: #f3f7f5;
            --bg-soft: #eaf3ef;
            --surface: rgba(255, 255, 255, 0.88);
            --border: rgba(19, 49, 40, 0.10);
            --border-strong: rgba(15, 143, 111, 0.18);
            --text: #132d26;
            --muted: #60736c;
            --accent: #0f8f6f;
            --accent-dark: #0b6f56;
            --shadow: 0 22px 60px rgba(9, 45, 36, 0.10);
            --shadow-soft: 0 10px 28px rgba(9, 45, 36, 0.08);
            --radius-xl: 28px;
        }

        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }

        body {
            margin: 0;
            font-family: 'Outfit', sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top right, rgba(15, 143, 111, 0.13), transparent 26%),
                radial-gradient(circle at left center, rgba(13, 110, 253, 0.08), transparent 28%),
                linear-gradient(180deg, #f7fbf9 0%, #eef5f2 100%);
            min-height: 100vh;
            overflow-x: hidden;
        }

        body::before,
        body::after {
            content: '';
            position: fixed;
            border-radius: 50%;
            pointer-events: none;
            filter: blur(12px);
            opacity: 0.7;
            z-index: 0;
        }

        body::before {
            width: 360px;
            height: 360px;
            top: -140px;
            right: -110px;
            background: radial-gradient(circle, rgba(15, 143, 111, 0.18) 0%, rgba(15, 143, 111, 0) 70%);
        }

        body::after {
            width: 280px;
            height: 280px;
            bottom: 90px;
            left: -120px;
            background: radial-gradient(circle, rgba(13, 110, 253, 0.10) 0%, rgba(13, 110, 253, 0) 72%);
        }

        .checkout-page { position: relative; z-index: 1; }
        .checkout-shell { max-width: 1200px; }

        .checkout-hero {
            background: linear-gradient(135deg, rgba(15, 143, 111, 0.98) 0%, rgba(11, 111, 86, 0.98) 100%);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: #fff;
            border-radius: var(--radius-xl);
            padding: 2.2rem 2.2rem 1.8rem;
            box-shadow: 0 26px 60px rgba(15, 143, 111, 0.22);
            position: relative;
            overflow: hidden;
        }

        .checkout-hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background:
                radial-gradient(circle at 15% 20%, rgba(255, 255, 255, 0.18), transparent 28%),
                radial-gradient(circle at 82% 8%, rgba(255, 255, 255, 0.12), transparent 26%);
            pointer-events: none;
        }

        .checkout-hero > * { position: relative; z-index: 1; }

        .checkout-kicker {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.42rem 0.85rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.15);
            font-size: 0.88rem;
            font-weight: 700;
        }

        .checkout-hero h1 {
            font-family: 'Space Grotesk', sans-serif;
            font-size: clamp(2rem, 4vw, 3.1rem);
            line-height: 1.02;
            letter-spacing: -0.04em;
            margin: 1rem 0 0.6rem;
            font-weight: 700;
        }

        .checkout-hero p {
            margin: 0;
            color: rgba(255, 255, 255, 0.92);
            font-size: 1.03rem;
            max-width: 52rem;
        }

        .hero-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.9rem;
            margin-top: 1.4rem;
        }

        .hero-stat {
            display: flex;
            align-items: center;
            gap: 0.9rem;
            padding: 0.9rem 1rem;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.10);
            border: 1px solid rgba(255, 255, 255, 0.14);
            backdrop-filter: blur(10px);
        }

        .hero-stat-icon {
            width: 42px;
            height: 42px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.16);
            color: #fff;
            flex-shrink: 0;
        }

        .hero-stat strong, .hero-stat span { display: block; }
        .hero-stat strong { font-size: 0.98rem; line-height: 1.15; }
        .hero-stat span { font-size: 0.86rem; opacity: 0.86; }

        .checkout-progress {
            margin: 1.8rem 0 2rem;
            padding: 1.1rem 1.25rem;
            background: rgba(255, 255, 255, 0.72);
            border: 1px solid var(--border);
            border-radius: 24px;
            box-shadow: var(--shadow-soft);
            backdrop-filter: blur(10px);
        }

        .progress-rail {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.75rem;
            position: relative;
        }

        .progress-rail::before {
            content: '';
            position: absolute;
            top: 22px;
            left: 7.5%;
            right: 7.5%;
            height: 2px;
            background: linear-gradient(90deg, rgba(15, 143, 111, 0.25), rgba(15, 143, 111, 0.08));
        }

        .progress-step { text-align: center; position: relative; z-index: 1; }
        .progress-step .dot {
            width: 44px;
            height: 44px;
            margin: 0 auto 0.55rem;
            border-radius: 50%;
            display: grid;
            place-items: center;
            font-weight: 800;
            background: #f4fbf7;
            border: 1px solid #d8e9e3;
            color: var(--accent-dark);
            box-shadow: 0 8px 18px rgba(9, 45, 36, 0.06);
        }

        .progress-step.active .dot {
            background: linear-gradient(135deg, var(--accent), var(--accent-dark));
            color: #fff;
            border-color: transparent;
            box-shadow: 0 12px 26px rgba(15, 143, 111, 0.28);
        }

        .progress-step .label { font-size: 0.84rem; font-weight: 700; color: var(--muted); }
        .progress-step.active .label { color: var(--accent-dark); }

        .checkout-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(320px, 0.65fr);
            gap: 1.35rem;
            align-items: start;
        }

        .checkout-card,
        .summary-card {
            background: var(--surface);
            backdrop-filter: blur(12px);
            border: 1px solid var(--border);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow);
        }

        .checkout-card { padding: 1.4rem; margin-bottom: 1.15rem; }

        .checkout-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .section-title {
            margin: 0;
            display: inline-flex;
            align-items: center;
            gap: 0.8rem;
            font-size: 1.15rem;
            font-weight: 800;
            color: var(--accent-dark);
            letter-spacing: -0.02em;
        }

        .section-title i {
            width: 38px;
            height: 38px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            color: var(--accent);
            background: #eef8f3;
            border: 1px solid #d9ece4;
            flex-shrink: 0;
        }

        .section-note { font-size: 0.88rem; color: var(--muted); margin: 0; }
        .address-grid, .shipping-list, .payment-list, .summary-list { display: grid; gap: 0.9rem; }

        .address-option,
        .shipping-option,
        .payment-option {
            display: flex;
            gap: 1rem;
            align-items: flex-start;
            width: 100%;
            padding: 1rem 1.05rem;
            border: 1px solid #dbe9e3;
            border-radius: 20px;
            background: #fff;
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease, background 0.2s ease;
        }

        .address-option:hover,
        .shipping-option:hover,
        .payment-option:hover {
            transform: translateY(-2px);
            border-color: rgba(15, 143, 111, 0.28);
            box-shadow: 0 12px 28px rgba(9, 45, 36, 0.08);
        }

        .address-option.selected,
        .shipping-option.selected,
        .payment-option.selected {
            background: linear-gradient(135deg, #f3fbf7 0%, #eaf8f2 100%);
            border-color: var(--border-strong);
            box-shadow: 0 16px 30px rgba(15, 143, 111, 0.12);
        }

        .option-radio {
            margin-top: 0.25rem;
            width: 20px;
            height: 20px;
            flex-shrink: 0;
            accent-color: var(--accent);
        }

        .address-icon,
        .shipping-icon,
        .payment-icon {
            width: 48px;
            height: 48px;
            border-radius: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #f0faf5 0%, #e6f6ef 100%);
            color: var(--accent-dark);
            flex-shrink: 0;
            font-size: 1.2rem;
        }

        .option-body { flex: 1; min-width: 0; }
        .option-body strong {
            display: block;
            color: var(--text);
            font-size: 1rem;
            margin-bottom: 0.2rem;
        }

        .option-body .meta,
        .option-body .subtext { color: var(--muted); font-size: 0.9rem; line-height: 1.45; }

        .address-tag,
        .shipping-tag,
        .inline-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.3rem 0.65rem;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 800;
            letter-spacing: 0.02em;
            background: #eff8f4;
            color: var(--accent-dark);
            white-space: nowrap;
        }

        .shipping-tag.free { background: rgba(25, 135, 84, 0.10); color: #1d8a53; }

        .coupon-row { display: flex; gap: 0.75rem; align-items: stretch; }

        .coupon-input {
            flex: 1;
            border-radius: 16px;
            border: 1.5px solid #d8e6df;
            padding: 0.95rem 1rem;
            font-size: 0.98rem;
            background: #fff;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .coupon-input:focus {
            outline: none;
            border-color: rgba(15, 143, 111, 0.45);
            box-shadow: 0 0 0 0.22rem rgba(15, 143, 111, 0.12);
        }

        .coupon-btn,
        .primary-btn,
        .secondary-btn {
            border: 0;
            border-radius: 16px;
            font-weight: 800;
            transition: transform 0.2s ease, box-shadow 0.2s ease, opacity 0.2s ease;
        }

        .coupon-btn,
        .primary-btn {
            background: linear-gradient(135deg, var(--accent), var(--accent-dark));
            color: #fff;
            box-shadow: 0 14px 30px rgba(15, 143, 111, 0.24);
        }

        .coupon-btn { padding: 0.95rem 1.2rem; min-width: 118px; }
        .primary-btn {
            width: 100%;
            padding: 1rem 1.15rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.65rem;
        }

        .secondary-btn {
            width: 100%;
            padding: 0.95rem 1.15rem;
            background: #f5faf7;
            color: var(--accent-dark);
            border: 1px solid #d9e9e2;
        }

        .coupon-btn:hover,
        .primary-btn:hover,
        .secondary-btn:hover,
        .back-link:hover { transform: translateY(-2px); }
        .secondary-btn:hover { box-shadow: 0 10px 22px rgba(9, 45, 36, 0.06); }

        .coupon-hint { margin-top: 0.8rem; font-size: 0.88rem; color: var(--muted); }
        .alert-sm { font-size: 0.92rem; padding: 0.7rem 0.95rem; border-radius: 14px; }

        .product-list { display: grid; gap: 0.9rem; }
        .product-row {
            display: grid;
            grid-template-columns: 92px minmax(0, 1fr) auto;
            gap: 1rem;
            align-items: center;
            padding: 0.95rem;
            border: 1px solid #e1ece7;
            border-radius: 18px;
            background: linear-gradient(180deg, #ffffff 0%, #fbfdfc 100%);
        }

        .product-image {
            width: 92px;
            height: 92px;
            border-radius: 18px;
            background: linear-gradient(145deg, #f6fbf8 0%, #eaf5f0 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            border: 1px solid #e4eee9;
        }

        .product-image img {
            width: 100%; height: 100%; object-fit: contain; padding: 0.8rem;
        }

        .product-name { margin: 0 0 0.35rem; font-size: 1rem; font-weight: 800; color: var(--text); }
        .product-meta { color: var(--muted); font-size: 0.9rem; }
        .product-subtotal { font-family: 'Space Grotesk', sans-serif; font-weight: 700; color: var(--accent-dark); white-space: nowrap; }

        .summary-card {
            padding: 1.35rem;
            position: sticky;
            top: 20px;
        }

        .summary-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e2ece6;
            margin-bottom: 1rem;
        }

        .summary-top h2 {
            font-family: 'Space Grotesk', sans-serif;
            margin: 0;
            font-size: 1.3rem;
            font-weight: 700;
            letter-spacing: -0.03em;
        }

        .summary-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.35rem 0.7rem;
            border-radius: 999px;
            background: #e7f6ef;
            color: var(--accent-dark);
            font-size: 0.78rem;
            font-weight: 800;
            white-space: nowrap;
        }

        .summary-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.86rem 0;
            border-bottom: 1px dashed #dde7e2;
            color: var(--text);
            font-size: 0.95rem;
        }

        .summary-row:last-child { border-bottom: 0; }
        .summary-row.discount { color: #198754; }
        .summary-row.total {
            border-top: 2px solid rgba(15, 143, 111, 0.32);
            margin-top: 0.35rem;
            padding-top: 1rem;
            font-size: 1.2rem;
            font-weight: 800;
        }

        .amount {
            font-family: 'Space Grotesk', sans-serif;
            font-weight: 700;
            color: var(--accent-dark);
            white-space: nowrap;
        }

        .summary-row.discount .amount { color: #198754; }

        .summary-cta { display: grid; gap: 0.75rem; margin-top: 1.15rem; }
        .summary-footnote { margin-top: 1rem; color: var(--muted); font-size: 0.88rem; line-height: 1.55; }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            color: var(--accent-dark);
            font-weight: 700;
            padding: 0.45rem 0.8rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.55);
            border: 1px solid rgba(255, 255, 255, 0.42);
            box-shadow: 0 8px 18px rgba(9, 45, 36, 0.04);
        }

        .empty-state {
            padding: 2rem;
            text-align: center;
            border: 1px dashed #cfe1d8;
            border-radius: 20px;
            background: #fbfdfc;
            color: var(--muted);
        }

        .empty-state i {
            font-size: 2.5rem;
            color: #c5d8d0;
            margin-bottom: 1rem;
        }

        @media (max-width: 1199.98px) {
            .checkout-grid { grid-template-columns: 1fr; }
            .summary-card { position: relative; top: 0; }
        }

        @media (max-width: 991.98px) {
            .hero-stats { grid-template-columns: 1fr; }
            .progress-rail::before { left: 12%; right: 12%; }
        }

        @media (max-width: 767.98px) {
            .checkout-hero { padding: 1.55rem 1.2rem 1.25rem; }
            .checkout-progress { padding: 0.95rem 0.9rem; }
            .progress-step .dot { width: 40px; height: 40px; }
            .checkout-card, .summary-card { border-radius: 22px; }
            .product-row { grid-template-columns: 1fr; }
            .product-subtotal { justify-self: start; }
            .coupon-row { flex-direction: column; }
            .coupon-btn { width: 100%; }
        }

        @media (max-width: 575.98px) {
            .checkout-shell { padding-left: 0.25rem; padding-right: 0.25rem; }
            .checkout-card, .summary-card { padding: 1rem; }
            .checkout-hero h1 { font-size: 1.7rem; }
        }
    </style>
</head>
<body>
<?php include 'layout/nav.php'; ?>

<main class="checkout-page py-4 py-lg-5">
    <div class="container checkout-shell">
        <a href="cart.php" class="back-link mb-3">
            <i class="fas fa-arrow-left"></i>
            Back to Cart
        </a>

        <section class="checkout-hero">
            <div class="checkout-kicker">
                <i class="fas fa-lock"></i>
                Secure checkout
            </div>
            <h1>Finish your order with a cleaner, calmer flow</h1>
            <p>Review delivery, shipping, coupon and payment in one place before you confirm the final payment page.</p>

            <div class="hero-stats">
                <div class="hero-stat">
                    <div class="hero-stat-icon"><i class="fas fa-box"></i></div>
                    <div>
                        <strong><?php echo (int) $totalItems; ?> item(s)</strong>
                        <span>Ready for checkout</span>
                    </div>
                </div>
                <div class="hero-stat">
                    <div class="hero-stat-icon"><i class="fas fa-location-dot"></i></div>
                    <div>
                        <strong><?php echo count($addresses); ?> saved address(es)</strong>
                        <span>Pick your delivery spot</span>
                    </div>
                </div>
                <div class="hero-stat">
                    <div class="hero-stat-icon"><i class="fas fa-shield-halved"></i></div>
                    <div>
                        <strong>Encrypted flow</strong>
                        <span>Coupon and payment secured</span>
                    </div>
                </div>
            </div>
        </section>

        <section class="checkout-progress">
            <div class="progress-rail">
                <div class="progress-step active"><div class="dot">1</div><div class="label">Delivery</div></div>
                <div class="progress-step active"><div class="dot">2</div><div class="label">Shipping</div></div>
                <div class="progress-step active"><div class="dot">3</div><div class="label">Promo</div></div>
                <div class="progress-step active"><div class="dot">4</div><div class="label">Payment</div></div>
            </div>
        </section>

        <?php if (!empty($alerts)): ?>
            <div class="mb-4">
                <?php foreach ($alerts as $alert): ?>
                    <div class="alert alert-<?php echo htmlspecialchars($alert['type']); ?> alert-dismissible fade show alert-sm" role="alert">
                        <?php echo htmlspecialchars($alert['text']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="checkout-grid">
            <div>
                <section class="checkout-card">
                    <div class="checkout-card-head">
                        <h2 class="section-title"><i class="fas fa-map-marker-alt"></i>Delivery Address</h2>
                        <p class="section-note">Choose where this order should be sent.</p>
                    </div>

                    <?php if (!empty($addresses)): ?>
                        <div class="address-grid">
                            <?php foreach ($addresses as $addr): ?>
                                <label class="address-option <?php echo !empty($addr['IsDefault']) ? 'selected' : ''; ?>">
                                    <input type="radio" name="address" value="<?php echo htmlspecialchars($addr['AddressId']); ?>" <?php echo !empty($addr['IsDefault']) ? 'checked' : ''; ?> class="option-radio" required>
                                    <div class="address-icon"><i class="fas fa-house"></i></div>
                                    <div class="option-body">
                                        <strong><?php echo htmlspecialchars($addr['RecipientName']); ?></strong>
                                        <div class="meta mb-1"><i class="fas fa-phone me-1"></i><?php echo htmlspecialchars($addr['PhoneNumber']); ?></div>
                                        <?php if (!empty($addr['Email'])): ?>
                                            <div class="meta mb-1"><i class="fas fa-envelope me-1"></i><?php echo htmlspecialchars($addr['Email']); ?></div>
                                        <?php endif; ?>
                                        <div class="subtext"><?php echo htmlspecialchars($addr['FullAddress']); ?></div>
                                    </div>
                                    <?php if (!empty($addr['IsDefault'])): ?>
                                        <span class="address-tag"><i class="fas fa-check"></i>Default</span>
                                    <?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-location-dot"></i>
                            <h3 class="h5 mb-2 text-dark">No delivery address yet</h3>
                            <p class="mb-3">Add an address before you continue to payment.</p>
                            <a href="address.php" class="btn primary-btn" style="max-width: 220px; margin: 0 auto;">
                                <i class="fas fa-plus"></i>Add Address
                            </a>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="checkout-card">
                    <div class="checkout-card-head">
                        <h2 class="section-title"><i class="fas fa-truck-fast"></i>Shipping Method</h2>
                        <p class="section-note">Choose the speed you want.</p>
                    </div>

                    <div class="shipping-list">
                        <label class="shipping-option selected">
                            <input type="radio" name="shipping_time" value="standard" checked class="option-radio">
                            <div class="shipping-icon"><i class="fas fa-box-open"></i></div>
                            <div class="option-body">
                                <strong>Standard Shipping</strong>
                                <div class="subtext">Arrives in 3-5 business days</div>
                            </div>
                            <span class="shipping-tag free">FREE</span>
                        </label>

                        <label class="shipping-option">
                            <input type="radio" name="shipping_time" value="express" class="option-radio">
                            <div class="shipping-icon"><i class="fas fa-bolt"></i></div>
                            <div class="option-body">
                                <strong>Express Shipping</strong>
                                <div class="subtext">Arrives in 1-2 business days</div>
                            </div>
                            <span class="shipping-tag">+RM 15</span>
                        </label>

                        <label class="shipping-option">
                            <input type="radio" name="shipping_time" value="overnight" class="option-radio">
                            <div class="shipping-icon"><i class="fas fa-rocket"></i></div>
                            <div class="option-body">
                                <strong>Overnight Shipping</strong>
                                <div class="subtext">Next working day delivery</div>
                            </div>
                            <span class="shipping-tag">+RM 30</span>
                        </label>
                    </div>
                </section>

                <section class="checkout-card">
                    <div class="checkout-card-head">
                        <h2 class="section-title"><i class="fas fa-ticket"></i>Promo Code</h2>
                        <p class="section-note">Test WELCOME10 or SAVE20.</p>
                    </div>

                    <div class="coupon-row">
                        <input type="text" id="couponInput" class="coupon-input" placeholder="Enter promo code">
                        <button type="button" class="coupon-btn" onclick="applyCoupon()"><i class="fas fa-check me-1"></i>Apply</button>
                    </div>

                    <div class="coupon-hint">
                        <i class="fas fa-lightbulb me-1"></i>
                        Try <strong>WELCOME10</strong> for 10% off or <strong>SAVE20</strong> for RM 20 off.
                    </div>

                    <div id="couponMessage" class="mt-3"></div>
                </section>

                <section class="checkout-card">
                    <div class="checkout-card-head">
                        <h2 class="section-title"><i class="fas fa-wallet"></i>Payment Method</h2>
                        <p class="section-note">Pick how you want to pay.</p>
                    </div>

                    <div class="payment-list">
                        <label class="payment-option selected">
                            <input type="radio" name="payment_method" value="cod" checked class="option-radio">
                            <div class="payment-icon"><i class="fas fa-truck"></i></div>
                            <div class="option-body">
                                <strong>Cash on Delivery</strong>
                                <div class="subtext">Pay when your order arrives. No extra fee.</div>
                            </div>
                            <span class="inline-pill">Most flexible</span>
                        </label>

                        <label class="payment-option">
                            <input type="radio" name="payment_method" value="online" class="option-radio">
                            <div class="payment-icon"><i class="fas fa-credit-card"></i></div>
                            <div class="option-body">
                                <strong>Online Payment</strong>
                                <div class="subtext">Credit card, debit card or e-wallet.</div>
                            </div>
                            <span class="inline-pill">Secure</span>
                        </label>
                    </div>
                </section>

                <section class="checkout-card mb-0">
                    <div class="checkout-card-head">
                        <h2 class="section-title"><i class="fas fa-bag-shopping"></i>Order Items</h2>
                        <p class="section-note">Review the products in this order.</p>
                    </div>

                    <div class="product-list">
                        <?php foreach ($cartItems as $item): ?>
                            <div class="product-row">
                                <div class="product-image">
                                    <?php if (!empty($item['ProductImageUrl'])): ?>
                                        <img src="<?php echo htmlspecialchars($item['ProductImageUrl']); ?>" alt="<?php echo htmlspecialchars($item['ProductName']); ?>">
                                    <?php else: ?>
                                        <i class="fas fa-box" style="font-size: 2rem; color: #9eb3ab;"></i>
                                    <?php endif; ?>
                                </div>

                                <div>
                                    <h3 class="product-name"><?php echo htmlspecialchars($item['ProductName']); ?></h3>
                                    <div class="product-meta">RM <?php echo number_format((float) $item['Price'], 2); ?> × <?php echo (int) $item['Quantity']; ?> item(s)</div>
                                    <?php if ((int) $item['StockQuantity'] <= 5): ?>
                                        <div class="inline-pill mt-2"><i class="fas fa-triangle-exclamation"></i>Low stock</div>
                                    <?php endif; ?>
                                </div>

                                <div class="product-subtotal">RM <?php echo number_format((float) $item['Price'] * (int) $item['Quantity'], 2); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>

            <aside class="summary-card">
                <div class="summary-top">
                    <div>
                        <h2>Order Summary</h2>
                        <div class="section-note mt-1">Totals update as you change shipping or promo code.</div>
                    </div>
                    <div class="summary-badge"><i class="fas fa-circle-check"></i>Live</div>
                </div>

                <div class="summary-list">
                    <div class="summary-row">
                        <span>Subtotal</span>
                        <span class="amount" id="subtotalDisplay">RM <?php echo number_format($subtotal, 2); ?></span>
                    </div>
                    <div class="summary-row">
                        <span>Shipping</span>
                        <span class="amount" id="shippingDisplay">RM <?php echo number_format($shippingFee, 2); ?></span>
                    </div>
                    <div class="summary-row">
                        <span>Tax (6%)</span>
                        <span class="amount" id="taxDisplay">RM <?php echo number_format($tax, 2); ?></span>
                    </div>
                    <div class="summary-row discount">
                        <span>Discount</span>
                        <span class="amount" id="discountDisplay">- RM 0.00</span>
                    </div>
                    <div class="summary-row total">
                        <span>Total</span>
                        <span class="amount" id="totalDisplay">RM <?php echo number_format($totalAmount, 2); ?></span>
                    </div>
                </div>

                <div class="summary-cta">
                    <button class="primary-btn" type="button" id="paymentBtn" onclick="proceedToPayment()">
                        <i class="fas fa-lock"></i>Proceed to Payment
                    </button>
                    <a href="cart.php" class="secondary-btn text-center text-decoration-none">
                        <i class="fas fa-rotate-left me-1"></i>Back to Cart
                    </a>
                </div>

                <div class="summary-footnote">
                    By continuing, you agree to review the selected address, shipping option and payment method before the final payment page opens.
                </div>
            </aside>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const subtotal = <?php echo json_encode($subtotal); ?>;
const baseShipping = <?php echo json_encode($shippingFee); ?>;
const taxAmount = <?php echo json_encode($tax); ?>;
const csrfToken = <?php echo json_encode($_SESSION['csrf_token']); ?>;

let discountAmount = 0;
let shippingExtra = 0;

function applyCoupon() {
    const couponCode = document.getElementById('couponInput').value.trim();
    const messageEl = document.getElementById('couponMessage');

    if (!couponCode) {
        messageEl.innerHTML = '<div class="alert alert-warning alert-sm mb-0">Please enter a coupon code.</div>';
        return;
    }

    fetch('checkout.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=validate_coupon&coupon=' + encodeURIComponent(couponCode) + '&csrf_token=' + encodeURIComponent(csrfToken)
    })
    .then((response) => response.json().then((data) => ({ ok: response.ok, data })))
    .then(({ ok, data }) => {
        if (ok && data.success) {
            discountAmount = Number(data.discount) || 0;
            messageEl.innerHTML = '<div class="alert alert-success alert-sm mb-0">' + data.message + '</div>';
        } else {
            discountAmount = 0;
            messageEl.innerHTML = '<div class="alert alert-danger alert-sm mb-0">' + (data.error || 'Unable to validate coupon.') + '</div>';
        }
        updateTotal();
    })
    .catch((error) => {
        discountAmount = 0;
        messageEl.innerHTML = '<div class="alert alert-danger alert-sm mb-0">Error: ' + error.message + '</div>';
        updateTotal();
    });
}

function updateTotal() {
    const shipping = baseShipping + shippingExtra;
    const total = subtotal + shipping + taxAmount - discountAmount;

    document.getElementById('shippingDisplay').textContent = 'RM ' + shipping.toFixed(2);
    document.getElementById('discountDisplay').textContent = '- RM ' + discountAmount.toFixed(2);
    document.getElementById('totalDisplay').textContent = 'RM ' + total.toFixed(2);
}

document.querySelectorAll('input[name="shipping_time"]').forEach((radio) => {
    radio.addEventListener('change', function () {
        shippingExtra = this.value === 'express' ? 15 : (this.value === 'overnight' ? 30 : 0);
        document.querySelectorAll('.shipping-option').forEach((card) => card.classList.remove('selected'));
        this.closest('.shipping-option').classList.add('selected');
        updateTotal();
    });
});

document.querySelectorAll('input[name="payment_method"]').forEach((radio) => {
    radio.addEventListener('change', function () {
        document.querySelectorAll('.payment-option').forEach((card) => card.classList.remove('selected'));
        this.closest('.payment-option').classList.add('selected');
    });
});

document.querySelectorAll('input[name="address"]').forEach((radio) => {
    radio.addEventListener('change', function () {
        document.querySelectorAll('.address-option').forEach((card) => card.classList.remove('selected'));
        this.closest('.address-option').classList.add('selected');
    });
});

function proceedToPayment() {
    const selectedAddress = document.querySelector('input[name="address"]:checked');
    const selectedShipping = document.querySelector('input[name="shipping_time"]:checked');
    const selectedPayment = document.querySelector('input[name="payment_method"]:checked');

    if (!selectedAddress) { alert('Please select a delivery address'); return; }
    if (!selectedShipping) { alert('Please select a shipping option'); return; }
    if (!selectedPayment) { alert('Please select a payment method'); return; }

    const totalAmount = document.getElementById('totalDisplay').textContent.replace('RM ', '').trim();
    const params = new URLSearchParams();

    params.append('address', selectedAddress.value);
    params.append('shipping', selectedShipping.value);
    params.append('shipping_extra', String(shippingExtra));
    params.append('discount', String(discountAmount));
    params.append('total', totalAmount);
    params.append('payment_method', selectedPayment.value);
    params.append('csrf_token', csrfToken);

    window.location.href = 'payment.php?' + params.toString();
}
</script>
</body>
</html>