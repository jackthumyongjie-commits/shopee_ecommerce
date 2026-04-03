<?php
require_once 'config/config.php';

$userId = $_SESSION['user_id'] ?? null;
$alerts = [];
$selectedCartIds = $_SESSION['selected_cart_ids'] ?? [];

if (!is_array($selectedCartIds)) {
    $selectedCartIds = [];
}

// Redirect if not logged in
if ($userId === null) {
    header('Location: member_login.php?redirect=' . urlencode('checkout.php'));
    exit;
}

// Get parameters from URL
$addressId = $_GET['address'] ?? null;
$shippingMethod = $_GET['shipping'] ?? null;
$shippingExtra = (float)($_GET['shipping_extra'] ?? 0);
$discount = (float)($_GET['discount'] ?? 0);
$totalAmount = (float)($_GET['total'] ?? 0);

// Validate parameters
if (!$addressId || !$shippingMethod || !$totalAmount) {
    header('Location: checkout.php');
    exit;
}

$loadSelectedCartItems = function () use ($pdo, $userId, $selectedCartIds) {
    if (empty($selectedCartIds)) {
        return [];
    }

    $cartSql = "
        SELECT CartId, ProductId, Quantity, (SELECT Price FROM Products WHERE ProductId = c.ProductId) AS Price
        FROM Carts c
        WHERE UserId = :user_id";
    $cartParams = [':user_id' => $userId];
    $placeholders = [];

    foreach ($selectedCartIds as $index => $cartId) {
        $placeholder = ':cart_id_' . $index;
        $placeholders[] = $placeholder;
        $cartParams[$placeholder] = $cartId;
    }

    $cartSql .= ' AND CartId IN (' . implode(', ', $placeholders) . ')';
    $cartStmt = $pdo->prepare($cartSql);
    $cartStmt->execute($cartParams);

    return $cartStmt->fetchAll(PDO::FETCH_ASSOC);
};

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'process_cod' || $action === 'process_online') {
        try {
            $cartItems = $loadSelectedCartItems();

            if (empty($cartItems)) {
                unset($_SESSION['selected_cart_ids']);
                header('Location: cart.php');
                exit;
            }

            $orderId = 'ORD-' . strtoupper(uniqid());
            $orderStatus = $action === 'process_cod' ? 'Pending' : 'Processing';
            $paymentMode = $action === 'process_cod' ? 'COD' : 'Online';

            if ($action === 'process_online') {
                $cardName = trim($_POST['card_name'] ?? '');
                $cardNumber = preg_replace('/\s+/', '', $_POST['card_number'] ?? '');
                $cardExpire = $_POST['card_expire'] ?? '';
                $cardCVV = $_POST['card_cvv'] ?? '';

                if (empty($cardName) || empty($cardNumber) || empty($cardExpire) || empty($cardCVV)) {
                    $alerts[] = ['type' => 'danger', 'text' => 'Please fill in all payment details'];
                } elseif (strlen($cardNumber) < 13 || strlen($cardNumber) > 19) {
                    $alerts[] = ['type' => 'danger', 'text' => 'Invalid card number'];
                } elseif (strlen($cardCVV) < 3 || strlen($cardCVV) > 4) {
                    $alerts[] = ['type' => 'danger', 'text' => 'Invalid CVV'];
                }

                if (!empty($alerts)) {
                    return;
                }
            }

            $orderStmt = $pdo->prepare("\n                INSERT INTO Orders (OrderId, UserId, AddressId, TotalAmount, OrderStatus, OrderDate, ShippingMethod, PaymentMethod, ShippingExtra, DiscountAmount)\n                VALUES (:order_id, :user_id, :address_id, :total_amount, :status, NOW(), :shipping, :payment, :extra, :discount)\n            ");
            $orderStmt->execute([
                ':order_id' => $orderId,
                ':user_id' => $userId,
                ':address_id' => $addressId,
                ':total_amount' => $totalAmount,
                ':status' => $orderStatus,
                ':shipping' => $shippingMethod,
                ':payment' => $paymentMode,
                ':extra' => $shippingExtra,
                ':discount' => $discount,
            ]);

            $orderItemStmt = $pdo->prepare("\n                INSERT INTO OrderItems (OrderItemId, OrderId, ProductId, Quantity, Price)\n                VALUES (:item_id, :order_id, :product_id, :quantity, :price)\n            ");
            $removeCartStmt = $pdo->prepare("DELETE FROM Carts WHERE CartId = :cart_id AND UserId = :user_id");

            foreach ($cartItems as $item) {
                $itemId = 'ITEM-' . strtoupper(uniqid());
                $orderItemStmt->execute([
                    ':item_id' => $itemId,
                    ':order_id' => $orderId,
                    ':product_id' => $item['ProductId'],
                    ':quantity' => $item['Quantity'],
                    ':price' => $item['Price'],
                ]);

                $removeCartStmt->execute([
                    ':cart_id' => $item['CartId'],
                    ':user_id' => $userId,
                ]);
            }

            unset($_SESSION['cart_items']);
            unset($_SESSION['selected_cart_ids']);

            $_SESSION['order_id'] = $orderId;
            $_SESSION['payment_method'] = $paymentMode;
            header('Location: order_confirmation.php?order_id=' . urlencode($orderId));
            exit;
        } catch (Exception $e) {
            $alerts[] = ['type' => 'danger', 'text' => 'Failed to process order: ' . $e->getMessage()];
        }
    }
}
?>
                    INSERT INTO Orders (OrderId, UserId, AddressId, TotalAmount, OrderStatus, OrderDate, ShippingMethod, PaymentMethod, ShippingExtra, DiscountAmount)
                    VALUES (:order_id, :user_id, :address_id, :total_amount, :status, NOW(), :shipping, :payment, :extra, :discount)
                ");
                
                $orderStmt->execute([
                    ':order_id' => $orderId,
                    ':user_id' => $userId,
                    ':address_id' => $addressId,
                    ':total_amount' => $totalAmount,
                    ':status' => 'Processing',
                    ':shipping' => $shippingMethod,
                    ':payment' => 'Online',
                    ':extra' => $shippingExtra,
                    ':discount' => $discount
                ]);

                // Get cart items
                $cartStmt = $pdo->prepare("
                    SELECT CartId, ProductId, Quantity, (SELECT Price FROM Products WHERE ProductId = c.ProductId) AS Price
                    FROM Carts
                    WHERE UserId = :user_id
                ");
                $cartStmt->execute([':user_id' => $userId]);
                $cartItems = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

                $orderItemStmt = $pdo->prepare("
                    INSERT INTO OrderItems (OrderItemId, OrderId, ProductId, Quantity, Price)
                    VALUES (:item_id, :order_id, :product_id, :quantity, :price)
                ");
                        if (empty($selectedCartIds)) {
                            header('Location: cart.php');
                            exit;
                        }

                        $cartSql = "
                            SELECT CartId, ProductId, Quantity, (SELECT Price FROM Products WHERE ProductId = c.ProductId) AS Price
                            FROM Carts c
                            WHERE UserId = :user_id";
                        $cartParams = [':user_id' => $userId];
                        $cartPlaceholders = [];

                        foreach ($selectedCartIds as $index => $cartId) {
                            $placeholder = ':cart_id_' . $index;
                            $cartPlaceholders[] = $placeholder;
                            $cartParams[$placeholder] = $cartId;
                        }

                        $cartSql .= ' AND CartId IN (' . implode(', ', $cartPlaceholders) . ')';
                        $cartStmt = $pdo->prepare($cartSql);
                        $cartStmt->execute($cartParams);
                        ':order_id' => $orderId,
                        ':product_id' => $item['ProductId'],
                        ':quantity' => $item['Quantity'],
                        ':price' => $item['Price']
                    ]);

                    $removeCartStmt->execute([':cart_id' => $item['CartId']]);
                }
                        $removeCartStmt = $pdo->prepare("DELETE FROM Carts WHERE CartId = :cart_id AND UserId = :user_id");
                unset($_SESSION['cart_items']);
                $_SESSION['order_id'] = $orderId;
                $_SESSION['payment_method'] = 'Online';
                
                header('Location: order_confirmation.php?order_id=' . urlencode($orderId));
                exit;

            } catch (Exception $e) {
                $alerts[] = ['type' => 'danger', 'text' => 'Payment processing failed: ' . $e->getMessage()];
            }
        }
                            $removeCartStmt->execute([
                                ':cart_id' => $item['CartId'],
                                ':user_id' => $userId,
                            ]);
}
?>
<!DOCTYPE html>
<html lang="en">
                        unset($_SESSION['selected_cart_ids']);
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment | BM Commerce</title>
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
        .payment-wrap { max-width: 900px; }
        .payment-header {
            background: linear-gradient(135deg, #0f8f6f 0%, #0b6f56 100%);
            color: #fff;
            padding: 2.5rem 2rem;
            border-radius: 16px;
            margin-bottom: 2rem;
            text-align: center;
            box-shadow: 0 20px 60px rgba(15, 143, 111, 0.15);
        }
        .payment-header h1 {
            font-family: 'Space Grotesk', sans-serif;
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
        }
        .payment-section {
            background: #fff;
            border: 1px solid #e2ede9;
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }
        .payment-method-title {
            font-weight: 700;
            color: #0b6f56;
            font-size: 1.3rem;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
        .payment-method-title i {
                            if (empty($selectedCartIds)) {
                                header('Location: cart.php');
                                exit;
                            }

                            $cartSql = "
                                SELECT CartId, ProductId, Quantity, (SELECT Price FROM Products WHERE ProductId = c.ProductId) AS Price
                                FROM Carts c
                                WHERE UserId = :user_id";
                            $cartParams = [':user_id' => $userId];
                            $cartPlaceholders = [];

                            foreach ($selectedCartIds as $index => $cartId) {
                                $placeholder = ':cart_id_' . $index;
                                $cartPlaceholders[] = $placeholder;
                                $cartParams[$placeholder] = $cartId;
                            }

                            $cartSql .= ' AND CartId IN (' . implode(', ', $cartPlaceholders) . ')';
                            $cartStmt = $pdo->prepare($cartSql);
                            $cartStmt->execute($cartParams);
            margin-bottom: 0.5rem;
        }
        .form-control {
            border-radius: 10px;
            border: 2px solid #e2ede9;
            padding: 0.75rem 1rem;
            transition: all 0.3s;
                            $removeCartStmt = $pdo->prepare("DELETE FROM Carts WHERE CartId = :cart_id AND UserId = :user_id");
        .form-control:focus {
            border-color: #0f8f6f;
            box-shadow: 0 0 0 3px rgba(15, 143, 111, 0.1);
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        .form-row.full {
                                $removeCartStmt->execute([
                                    ':cart_id' => $item['CartId'],
                                    ':user_id' => $userId,
                                ]);
        }
        .btn-submit {
            background: linear-gradient(135deg, #0f8f6f, #0b6f56);
                            unset($_SESSION['selected_cart_ids']);
            color: #fff;
            border: none;
            border-radius: 12px;
            padding: 1rem 1.5rem;
            font-weight: 700;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.3s;
            width: 100%;
            margin-top: 1rem;
        }
        .btn-submit:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 30px rgba(15, 143, 111, 0.3);
        }
        .btn-submit:active {
            transform: translateY(-1px);
        }
        .cod-info {
            background: linear-gradient(135deg, #f0faf5 0%, #e8f7f1 100%);
            border: 2px solid #0f8f6f;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
        }
        .cod-info strong {
            color: #0b6f56;
            display: block;
            margin-bottom: 0.5rem;
        }
        .cod-info .badge {
            background: #0f8f6f;
            color: #fff;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            display: inline-block;
            margin-top: 0.5rem;
        }
        .order-total {
            background: linear-gradient(135deg, #f0faf5 0%, #e8f7f1 100%);
            border: 2px solid #0f8f6f;
            border-radius: 12px;
            padding: 1.5rem;
            text-align: center;
            margin-bottom: 1.5rem;
        }
        .order-total-label {
            color: #666;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
        }
        .order-total-amount {
            font-family: 'Space Grotesk', sans-serif;
            font-size: 2rem;
            font-weight: 800;
            color: #0b6f56;
        }
        .card-input-group {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 1rem;
        }
        .security-badge {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            color: #28a745;
            font-weight: 600;
            margin-top: 1rem;
        }
        .back-button {
            color: #0f8f6f;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: all 0.3s;
            margin-bottom: 1rem;
        }
        .back-button:hover {
            color: #0b6f56;
            transform: translateX(-5px);
        }
        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
            .card-input-group {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<?php include 'layout/nav.php'; ?>

<section class="py-5">
    <div class="container payment-wrap">
        <a href="checkout.php" class="back-button">
            <i class="fas fa-arrow-left"></i>Back to Checkout
        </a>

        <div class="payment-header">
            <h1><i class="fas fa-lock me-2"></i>Secure Payment</h1>
            <p>Your payment information is protected with SSL encryption</p>
        </div>

        <?php if (!empty($alerts)): ?>
            <div class="mb-4">
                <?php foreach ($alerts as $alert): ?>
                    <div class="alert alert-<?php echo htmlspecialchars($alert['type']); ?> alert-dismissible fade show">
                        <?php echo htmlspecialchars($alert['text']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="order-total">
            <div class="order-total-label">Order Total</div>
            <div class="order-total-amount">RM <?php echo number_format($totalAmount, 2); ?></div>
        </div>

        <?php if ($paymentMethod === 'cod'): ?>
            <!-- Cash on Delivery Section -->
            <div class="payment-section">
                <h2 class="payment-method-title">
                    <i class="fas fa-truck"></i>Cash on Delivery (货到付款)
                </h2>

                <div class="cod-info">
                    <strong>✓ Order Confirmed</strong>
                    <p style="margin: 0.75rem 0 0 0;">
                        Your order will be delivered to your address. You can pay the delivery person when the package arrives.
                    </p>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-top: 1rem;">
                        <div>
                            <small style="color: #666;">Delivery Method:</small><br>
                            <strong style="color: #0b6f56;"><?php echo ucfirst($shippingMethod); ?> Shipping</strong>
                        </div>
                        <div>
                            <small style="color: #666;">Payment Status:</small><br>
                            <span class="badge">Pending</span>
                        </div>
                    </div>
                </div>

                <form method="POST" action="">
                    <input type="hidden" name="action" value="process_cod">
                    <button type="submit" class="btn-submit">
                        <i class="fas fa-check me-2"></i>Confirm Order
                    </button>
                </form>
            </div>

        <?php else: ?>
            <!-- Online Payment Section -->
            <div class="payment-section">
                <h2 class="payment-method-title">
                    <i class="fas fa-credit-card"></i>Online Payment (网上支付)
                </h2>

                <form method="POST" action="">
                    <input type="hidden" name="action" value="process_online">

                    <div class="form-row full">
                        <div>
                            <label for="cardName" class="form-label">Cardholder Name</label>
                            <input type="text" class="form-control" id="cardName" name="card_name" placeholder="John Doe" required>
                        </div>
                    </div>

                    <div class="form-row full">
                        <div>
                            <label for="cardNumber" class="form-label">Card Number</label>
                            <input type="text" class="form-control" id="cardNumber" name="card_number" placeholder="1234 5678 9012 3456" 
                                   inputmode="numeric" maxlength="19" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div>
                            <label for="cardExpire" class="form-label">Expiry Date (MM/YY)</label>
                            <input type="text" class="form-control" id="cardExpire" name="card_expire" placeholder="12/25" 
                                   inputmode="numeric" maxlength="5" required>
                        </div>
                        <div>
                            <label for="cardCVV" class="form-label">CVV</label>
                            <input type="text" class="form-control" id="cardCVV" name="card_cvv" placeholder="123" 
                                   inputmode="numeric" maxlength="4" required>
                        </div>
                    </div>

                    <div class="security-badge">
                        <i class="fas fa-shield-alt"></i>Secure SSL Encrypted Payment
                    </div>

                    <button type="submit" class="btn-submit">
                        <i class="fas fa-lock me-2"></i>Pay RM <?php echo number_format($totalAmount, 2); ?>
                    </button>
                </form>

                <small style="display: block; margin-top: 1rem; color: #999;">
                    For testing: Use any 16-digit number, any future date, and any 3-digit CVV.
                </small>
            </div>
        <?php endif; ?>

    </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Format card number with spaces
document.getElementById('cardNumber')?.addEventListener('input', function(e) {
    let value = e.target.value.replace(/\s+/g, '').replace(/[^\d]/g, '');
    let formatted = value.replace(/(\d{4})(?=\d)/g, '$1 ');
    e.target.value = formatted;
});

// Format expiry date
document.getElementById('cardExpire')?.addEventListener('input', function(e) {
    let value = e.target.value.replace(/\D/g, '');
    if (value.length >= 2) {
        value = value.substring(0, 2) + '/' + value.substring(2, 4);
    }
    e.target.value = value;
});

// Format CVV (numbers only)
document.getElementById('cardCVV')?.addEventListener('input', function(e) {
    e.target.value = e.target.value.replace(/\D/g, '');
});
</script>

</body>
</html>
