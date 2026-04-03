<?php
require_once 'config/config.php';

$userId = $_SESSION['user_id'] ?? null;
$orderId = $_GET['order_id'] ?? null;

if ($userId === null || !$orderId) {
    header('Location: index.php');
    exit;
}

// Get order details
$orderStmt = $pdo->prepare("
    SELECT o.*, a.RecipientName, a.PhoneNumber, a.FullAddress, u.Email, u.FirstName
    FROM Orders o
    LEFT JOIN Addresses a ON o.AddressId = a.AddressId
    LEFT JOIN Users u ON o.UserId = u.UserId
    WHERE o.OrderId = :order_id AND o.UserId = :user_id
");
$orderStmt->execute([':order_id' => $orderId, ':user_id' => $userId]);
$order = $orderStmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    header('Location: index.php');
    exit;
}

// Get order items
$itemsStmt = $pdo->prepare("
    SELECT oi.*, p.ProductName, pi.ImageUrl
    FROM OrderItems oi
    LEFT JOIN Products p ON oi.ProductId = p.ProductId
    LEFT JOIN ProductImages pi ON p.ProductId = pi.ProductId AND pi.IsPrimary = 1
    WHERE oi.OrderId = :order_id
");
$itemsStmt->execute([':order_id' => $orderId]);
$orderItems = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate delivery estimate
$shippingDays = match($order['ShippingMethod']) {
    'standard' => '3-5',
    'express' => '1-2',
    'overnight' => '1',
    default => '3-5'
};

$estimateDate = match($order['ShippingMethod']) {
    'express' => date('M d, Y', strtotime('+2 days')),
    'overnight' => date('M d, Y', strtotime('+1 day')),
    default => date('M d, Y', strtotime('+5 days'))
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmed | BM Commerce</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&family=Space+Grotesk:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        body { 
            font-family: 'Outfit', sans-serif; 
            background: linear-gradient(135deg, #f8fbf9 0%, #eef8f3 100%); 
            color: #1b2530; 
            min-height: 100vh;
        }
        .confirmation-wrap { max-width: 900px; }
        .success-header {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: #fff;
            padding: 3rem 2rem;
            border-radius: 16px;
            margin-bottom: 2rem;
            text-align: center;
            box-shadow: 0 20px 60px rgba(40, 167, 69, 0.15);
        }
        .success-header h1 {
            font-family: 'Space Grotesk', sans-serif;
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
        }
        .success-icon {
            font-size: 4rem;
            margin-bottom: 1rem;
            animation: bounce 0.6s ease-in-out;
        }
        @keyframes bounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-20px); }
        }
        .order-section {
            background: #fff;
            border: 1px solid #e2ede9;
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }
        .section-title {
            font-weight: 700;
            color: #0b6f56;
            font-size: 1.2rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        .section-title i {
            font-size: 1.5rem;
            color: #0f8f6f;
        }
        .order-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }
        .order-info-item {
            padding: 1rem;
            background: linear-gradient(135deg, #f0faf5 0%, #e8f7f1 100%);
            border-radius: 12px;
            border-left: 4px solid #0f8f6f;
        }
        .order-info-label {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
            font-weight: 600;
        }
        .order-info-value {
            color: #0b6f56;
            font-weight: 700;
            font-size: 1.1rem;
        }
        .delivery-card {
            background: linear-gradient(135deg, #fff5f5 0%, #ffe8e8 100%);
            border: 2px solid #ffb3b3;
            border-radius: 12px;
            padding: 1.5rem;
            margin-top: 1.5rem;
        }
        .delivery-card strong {
            color: #dc3545;
            display: block;
            margin-bottom: 0.5rem;
        }
        .delivery-label {
            color: #666;
            font-size: 0.9rem;
        }
        .order-item {
            display: flex;
            gap: 1rem;
            padding: 1.5rem 0;
            border-bottom: 1px solid #e2ede9;
            align-items: center;
        }
        .order-item:last-child {
            border-bottom: none;
        }
        .item-image {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, #f0faf5 0%, #e8f7f1 100%);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
        }
        .item-image img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            padding: 0.5rem;
        }
        .item-details {
            flex: 1;
        }
        .item-details strong {
            display: block;
            color: #0b6f56;
            margin-bottom: 0.5rem;
            font-size: 1rem;
        }
        .item-price {
            color: #666;
            font-size: 0.9rem;
        }
        .price-summary {
            background: linear-gradient(135deg, #f0faf5 0%, #e8f7f1 100%);
            border-radius: 12px;
            padding: 1.5rem;
            margin-top: 1.5rem;
        }
        .price-row {
            display: flex;
            justify-content: space-between;
            padding: 0.75rem 0;
            border-bottom: 1px solid #dceee6;
        }
        .price-row.total {
            border-bottom: none;
            border-top: 2px solid #0f8f6f;
            padding-top: 1rem;
            font-weight: 700;
            font-size: 1.2rem;
            color: #0b6f56;
        }
        .price-amount {
            font-family: 'Space Grotesk', sans-serif;
            font-weight: 700;
            color: #0b6f56;
        }
        .action-buttons {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }
        .btn-primary-custom {
            background: linear-gradient(135deg, #0f8f6f, #0b6f56);
            color: #fff;
            border: none;
            border-radius: 12px;
            padding: 1rem 1.5rem;
            font-weight: 700;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            flex: 1;
        }
        .btn-primary-custom:hover {
            color: #fff;
            transform: translateY(-3px);
            box-shadow: 0 12px 30px rgba(15, 143, 111, 0.3);
            text-decoration: none;
        }
        .btn-outline-secondary {
            border: 2px solid #d0e4de;
            color: #0b6f56;
            border-radius: 12px;
            padding: 1rem 1.5rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            flex: 1;
        }
        .btn-outline-secondary:hover {
            background: #f0faf5;
            border-color: #0f8f6f;
            color: #0b6f56;
            text-decoration: none;
        }
        @media (max-width: 768px) {
            .order-info-grid {
                grid-template-columns: 1fr;
            }
            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
<?php include 'layout/nav.php'; ?>

<section class="py-5">
    <div class="container confirmation-wrap">
        <div class="success-header">
            <div class="success-icon">✓</div>
            <h1>Order Confirmed!</h1>
            <p>Your order has been <?php echo $order['PaymentMethod'] === 'COD' ? 'successfully placed' : 'successfully paid'; ?>!</p>
        </div>

        <!-- Order Details -->
        <div class="order-section">
            <h2 class="section-title">
                <i class="fas fa-receipt"></i>Order Details
            </h2>

            <div class="order-info-grid">
                <div class="order-info-item">
                    <div class="order-info-label">Order ID</div>
                    <div class="order-info-value"><?php echo htmlspecialchars($order['OrderId']); ?></div>
                </div>
                <div class="order-info-item">
                    <div class="order-info-label">Order Date</div>
                    <div class="order-info-value"><?php echo date('M d, Y', strtotime($order['OrderDate'])); ?></div>
                </div>
                <div class="order-info-item">
                    <div class="order-info-label">Order Status</div>
                    <div class="order-info-value">
                        <span style="background: #0f8f6f; color: #fff; padding: 0.25rem 0.75rem; border-radius: 8px; display: inline-block;">
                            <?php echo htmlspecialchars($order['OrderStatus']); ?>
                        </span>
                    </div>
                </div>
                <div class="order-info-item">
                    <div class="order-info-label">Payment Method</div>
                    <div class="order-info-value"><?php echo $order['PaymentMethod'] === 'COD' ? '货到付款' : '网上支付'; ?></div>
                </div>
            </div>

            <div class="delivery-card">
                <strong>📍 Expected Delivery</strong>
                <div class="delivery-label">
                    Estimated delivery: <strong style="color: #dc3545;"><?php echo $estimateDate; ?></strong> 
                    (<?php echo $shippingDays; ?> business days)
                </div>
            </div>
        </div>

        <!-- Delivery Address -->
        <div class="order-section">
            <h2 class="section-title">
                <i class="fas fa-map-marker-alt"></i>Delivery Address
            </h2>
            <div style="background: linear-gradient(135deg, #f0faf5 0%, #e8f7f1 100%); padding: 1.5rem; border-radius: 12px; border-left: 4px solid #0f8f6f;">
                <strong style="color: #0b6f56; display: block; margin-bottom: 0.5rem;"><?php echo htmlspecialchars($order['RecipientName']); ?></strong>
                <div style="color: #666; margin-bottom: 0.5rem;">
                    <i class="fas fa-phone me-2"></i><?php echo htmlspecialchars($order['PhoneNumber']); ?>
                </div>
                <div style="color: #666;">
                    <i class="fas fa-map me-2"></i><?php echo htmlspecialchars($order['FullAddress']); ?>
                </div>
            </div>
        </div>

        <!-- Order Items -->
        <div class="order-section">
            <h2 class="section-title">
                <i class="fas fa-shopping-bag"></i>Order Items
            </h2>

            <?php foreach ($orderItems as $item): ?>
                <div class="order-item">
                    <div class="item-image">
                        <?php if (!empty($item['ImageUrl'])): ?>
                            <img src="<?php echo htmlspecialchars($item['ImageUrl']); ?>" alt="<?php echo htmlspecialchars($item['ProductName']); ?>">
                        <?php else: ?>
                            <i class="fas fa-box" style="font-size: 2rem; color: #999;"></i>
                        <?php endif; ?>
                    </div>
                    <div class="item-details">
                        <strong><?php echo htmlspecialchars($item['ProductName']); ?></strong>
                        <div class="item-price">
                            RM <?php echo number_format((float)$item['Price'], 2); ?> × <?php echo (int)$item['Quantity']; ?> = 
                            <strong>RM <?php echo number_format(((float)$item['Price'] * (int)$item['Quantity']), 2); ?></strong>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="price-summary">
                <div class="price-row">
                    <span>Subtotal:</span>
                    <span class="price-amount">RM <?php echo number_format((float)$order['TotalAmount'] - (float)$order['ShippingExtra'] - ((float)($order['TotalAmount'] - (float)$order['ShippingExtra']) * 0.06), 2); ?></span>
                </div>
                <div class="price-row">
                    <span>Shipping:</span>
                    <span class="price-amount">RM <?php echo number_format((float)$order['ShippingExtra'], 2); ?></span>
                </div>
                <div class="price-row">
                    <span>Discount:</span>
                    <span class="price-amount">- RM <?php echo number_format((float)$order['DiscountAmount'], 2); ?></span>
                </div>
                <div class="price-row total">
                    <span>Total Amount:</span>
                    <span class="price-amount">RM <?php echo number_format((float)$order['TotalAmount'], 2); ?></span>
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="order-section" style="border: none; box-shadow: none; padding: 0;">
            <div class="action-buttons">
                <a href="index.php" class="btn-outline-secondary">
                    <i class="fas fa-home"></i>Continue Shopping
                </a>
                <a href="userProfile.php" class="btn-primary-custom">
                    <i class="fas fa-user"></i>View My Orders
                </a>
            </div>
        </div>

        <div style="text-align: center; margin-top: 2rem; padding: 1.5rem; background: linear-gradient(135deg, #f0faf5 0%, #e8f7f1 100%); border-radius: 12px;">
            <p style="color: #666; margin-bottom: 0.5rem;">A confirmation email has been sent to <strong><?php echo htmlspecialchars($order['Email']); ?></strong></p>
            <small style="color: #999;">You can track your order status in your profile</small>
        </div>
    </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
