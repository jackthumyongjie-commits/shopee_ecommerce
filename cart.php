<?php
require_once 'config/config.php';

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = $_SESSION['user_id'] ?? null;
$alerts = [];
$selectedCartIds = [];

if (isset($_SESSION['cart_flash']) && is_array($_SESSION['cart_flash'])) {
    $alerts[] = $_SESSION['cart_flash'];
    unset($_SESSION['cart_flash']);
}

// Redirect to login if not logged in
if ($userId === null) {
    header('Location: member_login.php');
    exit;
}

// Handle cart actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $alerts[] = ['type' => 'danger', 'text' => 'Invalid request. Please refresh and try again.'];
    } elseif ($action === 'update_quantity') {
        $cartId = $_POST['cart_id'] ?? '';
        $quantityInput = (int)($_POST['quantity'] ?? 1);
        $quantity = max(1, $quantityInput);

        try {
            $cartCheckStmt = $pdo->prepare("SELECT c.CartId, c.ProductId, p.StockQuantity FROM Carts c JOIN Products p ON c.ProductId = p.ProductId WHERE c.CartId = :cart_id AND c.UserId = :user_id LIMIT 1");
            $cartCheckStmt->execute([
                ':cart_id' => $cartId,
                ':user_id' => $userId,
            ]);
            $cartItem = $cartCheckStmt->fetch(PDO::FETCH_ASSOC);

            if (!$cartItem) {
                $alerts[] = ['type' => 'danger', 'text' => 'Cart item not found.'];
            } elseif ($quantity > (int)$cartItem['StockQuantity']) {
                $alerts[] = ['type' => 'warning', 'text' => 'Not enough stock. Available quantity: ' . (int)$cartItem['StockQuantity'] . '.'];
            } else {
                $updateStmt = $pdo->prepare("UPDATE Carts SET Quantity = :quantity WHERE CartId = :cart_id");
                $updateStmt->execute([
                    ':quantity' => $quantity,
                    ':cart_id' => $cartId,
                ]);
                $alerts[] = ['type' => 'success', 'text' => 'Cart updated successfully.'];
            }
        } catch (Exception $e) {
            $alerts[] = ['type' => 'danger', 'text' => 'Failed to update cart: ' . $e->getMessage()];
        }
    } elseif ($action === 'remove_item') {
        $cartId = $_POST['cart_id'] ?? '';

        try {
            $deleteStmt = $pdo->prepare("DELETE FROM Carts WHERE CartId = :cart_id AND UserId = :user_id");
            $deleteStmt->execute([
                ':cart_id' => $cartId,
                ':user_id' => $userId,
            ]);
            $alerts[] = ['type' => 'success', 'text' => 'Item removed from cart.'];
        } catch (Exception $e) {
            $alerts[] = ['type' => 'danger', 'text' => 'Failed to remove item: ' . $e->getMessage()];
        }
    } elseif ($action === 'clear_cart') {
        try {
            $clearStmt = $pdo->prepare("DELETE FROM Carts WHERE UserId = :user_id");
            $clearStmt->execute([':user_id' => $userId]);
            $alerts[] = ['type' => 'success', 'text' => 'Cart cleared.'];
        } catch (Exception $e) {
            $alerts[] = ['type' => 'danger', 'text' => 'Failed to clear cart: ' . $e->getMessage()];
        }
    } elseif ($action === 'proceed_to_checkout') {
        $selectedCartIds = $_POST['selected_cart_ids'] ?? [];
        if (!is_array($selectedCartIds)) {
            $selectedCartIds = [];
        }

        $selectedCartIds = array_values(array_filter(array_map('strval', $selectedCartIds)));

        if (empty($selectedCartIds)) {
            $alerts[] = ['type' => 'warning', 'text' => 'Please select at least one product before checkout.'];
        } else {
            $_SESSION['selected_cart_ids'] = $selectedCartIds;
            header('Location: checkout.php');
            exit;
        }
    }
}

// Get cart items
try {
    $cartStmt = $pdo->prepare("
        SELECT 
            c.CartId,
            c.ProductId,
            c.Quantity,
            p.ProductName,
            p.Price,
            p.StockQuantity,
            (SELECT pi.ImageUrl FROM ProductImages pi WHERE pi.ProductId = p.ProductId ORDER BY pi.IsPrimary DESC LIMIT 1) AS ProductImageUrl
        FROM Carts c
        JOIN Products p ON c.ProductId = p.ProductId
        WHERE c.UserId = :user_id
        ORDER BY c.AddedDate DESC
    ");
    $cartStmt->execute([':user_id' => $userId]);
    $cartItems = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($cartItems as $item) {
        $selectedCartIds[] = $item['CartId'];
    }

    // Calculate totals
    $cartTotal = 0;
    $totalItems = 0;
    foreach ($cartItems as $item) {
        $totalItems += (int)$item['Quantity'];
        $cartTotal += ((float)$item['Price'] * (int)$item['Quantity']);
    }
} catch (Exception $e) {
    $alerts[] = ['type' => 'danger', 'text' => 'Failed to load cart: ' . $e->getMessage()];
    $cartItems = [];
    $cartTotal = 0;
    $totalItems = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart | BM Commerce</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&family=Space+Grotesk:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        body { font-family: 'Outfit', sans-serif; background: #f8fbf9; color: #1b2530; }

        .page-title {
            font-family: 'Space Grotesk', sans-serif;
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            color: #0f8f6f;
            text-decoration: none;
            font-weight: 600;
            margin-bottom: 1.5rem;
            transition: gap 0.2s ease;
        }

        .back-button:hover {
            gap: 0.75rem;
            color: #0b6f56;
        }

        .cart-item {
            background: #fff;
            border: 1px solid #e2ede9;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            display: flex;
            gap: 1.5rem;
            align-items: flex-start;
        }

        .cart-item.selectable {
            position: relative;
            padding-left: 1.1rem;
        }

        .cart-select-wrap {
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding-top: 0.35rem;
            min-width: 26px;
        }

        .cart-select-wrap input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: #0f8f6f;
            cursor: pointer;
        }

        .cart-item-image {
            width: 120px;
            height: 120px;
            background: linear-gradient(135deg, #eef8f4, #e8f3ff);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 2rem;
            overflow: hidden;
        }

        .cart-item-image img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            padding: 0.5rem;
        }

        .cart-item-details {
            flex: 1;
        }

        .cart-item-name {
            font-weight: 700;
            font-size: 1.1rem;
            margin-bottom: 0.5rem;
        }

        .cart-item-price {
            font-family: 'Space Grotesk', sans-serif;
            font-weight: 700;
            font-size: 1.2rem;
            color: #0b6f56;
            margin-bottom: 1rem;
        }

        .quantity-control {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }

        .quantity-control input {
            width: 70px;
            text-align: center;
        }

        .cart-item-actions {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }

        .btn-small {
            font-size: 0.85rem;
            padding: 0.4rem 0.8rem;
        }

        .price-summary-card {
            background: linear-gradient(140deg, #ffffff 0%, #f5fbf8 100%);
            border: 1px solid #dceee6;
            border-radius: 18px;
            padding: 2rem;
            position: sticky;
            top: 20px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 0;
        }

        .summary-row.total {
            border-top: 2px solid #e2ede9;
            padding-top: 1rem;
            margin-top: 1rem;
            font-weight: 700;
            font-size: 1.2rem;
        }

        .summary-amount {
            font-family: 'Space Grotesk', sans-serif;
            font-weight: 700;
            color: #0b6f56;
        }

        .selected-summary-box {
            background: #f7fcfa;
            border: 1px solid #dceee6;
            border-radius: 14px;
            padding: 1rem 1.1rem;
            margin-bottom: 1rem;
        }

        .selected-summary-line {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            font-size: 0.92rem;
            padding: 0.25rem 0;
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, #0f8f6f, #0b6f56);
            border: none;
            border-radius: 12px;
            color: #fff;
            font-weight: 700;
            padding: 14px 28px;
            font-size: 15px;
            transition: transform .15s ease, box-shadow .15s ease;
            width: 100%;
        }

        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(11, 111, 86, .30);
            color: #fff;
        }

        .empty-cart-message {
            text-align: center;
            padding: 3rem 1rem;
        }

        .empty-cart-icon {
            font-size: 4rem;
            opacity: 0.3;
            margin-bottom: 1rem;
        }

        footer { background: #1b2530; color: rgba(255, 255, 255, .7); font-size: 14px; }
    </style>
</head>
<body>
<?php include 'layout/nav.php'; ?>

<section class="py-5">
    <div class="container py-3">
        <a href="index.php" class="back-button">
            <i class="fas fa-arrow-left"></i> Continue Shopping
        </a>

        <h1 class="page-title mb-4">🛒 Your Shopping Cart</h1>

        <?php if (!empty($alerts)): ?>
            <div class="mb-4">
                <?php foreach ($alerts as $alert): ?>
                    <div class="alert alert-<?php echo htmlspecialchars($alert['type']); ?> alert-dismissible fade show" role="alert">
                        <?php echo htmlspecialchars($alert['text']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($cartItems)): ?>
            <div class="empty-cart-message">
                <div class="empty-cart-icon">🛍️</div>
                <h3>Your cart is empty</h3>
                <p class="text-muted mb-3">Looks like you haven't added any items yet. Let's find something amazing!</p>
                <a href="index.php" class="btn btn-primary-custom" style="max-width: 300px; margin: 0 auto;">
                    Start Shopping
                </a>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <div class="col-lg-8">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <h5 class="mb-0">Items in Cart (<?php echo $totalItems; ?>)</h5>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="toggleAllBtn">Select All</button>
                    </div>

                    <?php foreach ($cartItems as $item): ?>
                        <div class="cart-item selectable" data-cart-id="<?php echo htmlspecialchars($item['CartId']); ?>" data-price="<?php echo htmlspecialchars($item['Price']); ?>" data-quantity="<?php echo htmlspecialchars($item['Quantity']); ?>">
                            <div class="cart-select-wrap">
                                <input type="checkbox" class="cart-select-checkbox" name="selected_cart_ids[]" value="<?php echo htmlspecialchars($item['CartId']); ?>">
                            </div>
                            <div class="cart-item-image">
                                <?php if (!empty($item['ProductImageUrl'])): ?>
                                    <img src="<?php echo htmlspecialchars($item['ProductImageUrl']); ?>" alt="<?php echo htmlspecialchars($item['ProductName']); ?>">
                                <?php else: ?>
                                    📦
                                <?php endif; ?>
                            </div>

                            <div class="cart-item-details">
                                <div class="cart-item-name">
                                    <a href="product_detail.php?id=<?php echo urlencode($item['ProductId']); ?>" style="color: inherit; text-decoration: none;">
                                        <?php echo htmlspecialchars($item['ProductName']); ?>
                                    </a>
                                </div>
                                <div class="cart-item-price">RM <?php echo number_format((float)$item['Price'], 2); ?> each</div>

                                <form method="post" action="cart.php" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="action" value="update_quantity">
                                    <input type="hidden" name="cart_id" value="<?php echo htmlspecialchars($item['CartId']); ?>">

                                    <div class="quantity-control">
                                        <label for="qty-<?php echo htmlspecialchars($item['CartId']); ?>" class="form-label mb-0">Quantity:</label>
                                        <input type="number" id="qty-<?php echo htmlspecialchars($item['CartId']); ?>" name="quantity" class="form-control form-control-sm" min="1" max="<?php echo (int)$item['StockQuantity']; ?>" value="<?php echo (int)$item['Quantity']; ?>" onchange="this.form.submit()">
                                        <small class="text-muted">(Stock: <?php echo (int)$item['StockQuantity']; ?>)</small>
                                    </div>
                                </form>

                                <div class="cart-item-actions">
                                    <form method="post" action="cart.php" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action" value="remove_item">
                                        <input type="hidden" name="cart_id" value="<?php echo htmlspecialchars($item['CartId']); ?>">
                                        <button class="btn btn-danger btn-small" type="submit">
                                            <i class="fas fa-trash me-1"></i>Remove
                                        </button>
                                    </form>
                                    <a href="product_detail.php?id=<?php echo urlencode($item['ProductId']); ?>" class="btn btn-outline-secondary btn-small">
                                        <i class="fas fa-eye me-1"></i>View
                                    </a>
                                </div>
                            </div>

                            <div style="text-align: right;">
                                <div class="fw-700 fs-5" style="color: #0b6f56;">
                                    RM <?php echo number_format(((float)$item['Price'] * (int)$item['Quantity']), 2); ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="col-lg-4">
                    <div class="price-summary-card">
                        <h5 class="mb-3">Order Summary</h5>

                        <div class="selected-summary-box">
                            <div class="selected-summary-line"><span>Selected items:</span><strong id="selectedCount">0</strong></div>
                            <div class="selected-summary-line"><span>Selected subtotal:</span><strong id="selectedSubtotal">RM 0.00</strong></div>
                        </div>

                        <div class="summary-row">
                            <span>Subtotal:</span>
                            <span class="summary-amount">RM <?php echo number_format($cartTotal, 2); ?></span>
                        </div>

                        <div class="summary-row">
                            <span>Shipping:</span>
                            <span class="summary-amount" style="color: #28a745;">FREE</span>
                        </div>

                        <div class="summary-row">
                            <span>Tax (0%):</span>
                            <span class="summary-amount">RM 0.00</span>
                        </div>

                        <div class="summary-row total">
                            <span>Total:</span>
                            <span class="summary-amount" style="font-size: 1.4rem;" id="cartTotalDisplay">RM <?php echo number_format($cartTotal, 2); ?></span>
                        </div>

                        <form method="post" action="cart.php" id="checkoutSelectionForm" class="mt-3 mb-2">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action" value="proceed_to_checkout">
                            <div id="selectedCartIdsContainer"></div>
                            <button type="submit" class="btn btn-primary-custom">
                                <i class="fas fa-credit-card me-2"></i>Proceed to Checkout
                            </button>
                        </form>

                        <form method="post" action="cart.php" class="mt-2">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="action" value="clear_cart">
                            <button class="btn btn-outline-danger w-100" type="submit">
                                <i class="fas fa-trash me-2"></i>Clear Cart
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ════════════════════ FOOTER ════════════════════ -->
<footer class="mt-5 py-5 border-top">
    <div class="container py-3">
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="fw-700 fs-5 mb-2">🛍️ ShopHub</div>
                <p class="small text-muted">Your one-stop shop for quality products at unbeatable prices.</p>
            </div>
            <div class="col-md-3">
                <h6 class="fw-600 mb-3">Shop</h6>
                <ul class="list-unstyled small">
                    <li><a href="index.php">All Products</a></li>
                    <li><a href="index.php#categories">Categories</a></li>
                    <li><a href="index.php?stock=in_stock">In Stock</a></li>
                </ul>
            </div>
            <div class="col-md-3">
                <h6 class="fw-600 mb-3">Account</h6>
                <ul class="list-unstyled small">
                    <li><a href="member_login.php">Login</a></li>
                    <li><a href="member_register.php">Register</a></li>
                    <li><a href="cart.php">My Cart</a></li>
                </ul>
            </div>
            <div class="col-md-3">
                <h6 class="fw-600 mb-3">Support</h6>
                <ul class="list-unstyled small">
                    <li><a href="#">Contact Us</a></li>
                    <li><a href="#">Shipping Info</a></li>
                    <li><a href="#">Returns</a></li>
                </ul>
            </div>
        </div>
        <hr class="border-secondary opacity-25">
        <div class="row align-items-center mt-4">
            <div class="col-md-6">
                <p class="small text-muted mb-0">&copy; 2024 ShopHub. All rights reserved.</p>
            </div>
            <div class="col-md-6 text-md-end">
                <p class="small text-muted mb-0">Made with <i class="fas fa-heart" style="color: #e74c3c;"></i> for shoppers everywhere.</p>
            </div>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const checkboxes = Array.from(document.querySelectorAll('.cart-select-checkbox'));
    const selectedCountEl = document.getElementById('selectedCount');
    const selectedSubtotalEl = document.getElementById('selectedSubtotal');
    const totalDisplayEl = document.getElementById('cartTotalDisplay');
    const toggleAllBtn = document.getElementById('toggleAllBtn');
    const checkoutForm = document.getElementById('checkoutSelectionForm');
    const selectedCartIdsContainer = document.getElementById('selectedCartIdsContainer');

    function updateSelectionSummary() {
        let selectedCount = 0;
        let selectedSubtotal = 0;

        checkboxes.forEach(function (checkbox) {
            const row = checkbox.closest('.cart-item');
            if (!row) {
                return;
            }

            const price = parseFloat(row.getAttribute('data-price') || '0');
            const quantity = parseInt(row.getAttribute('data-quantity') || '0', 10);

            if (checkbox.checked) {
                selectedCount += 1;
                selectedSubtotal += price * quantity;
            }
        });

        if (selectedCountEl) {
            selectedCountEl.textContent = String(selectedCount);
        }
        if (selectedSubtotalEl) {
            selectedSubtotalEl.textContent = 'RM ' + selectedSubtotal.toFixed(2);
        }
        if (totalDisplayEl) {
            totalDisplayEl.textContent = 'RM ' + selectedSubtotal.toFixed(2);
        }

        if (toggleAllBtn) {
            const allChecked = checkboxes.length > 0 && checkboxes.every(function (checkbox) { return checkbox.checked; });
            toggleAllBtn.textContent = allChecked ? 'Unselect All' : 'Select All';
        }

        if (selectedCartIdsContainer) {
            selectedCartIdsContainer.innerHTML = '';
            checkboxes.filter(function (checkbox) { return checkbox.checked; }).forEach(function (checkbox) {
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'selected_cart_ids[]';
                hiddenInput.value = checkbox.value;
                selectedCartIdsContainer.appendChild(hiddenInput);
            });
        }
    }

    checkboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', updateSelectionSummary);
    });

    if (toggleAllBtn) {
        toggleAllBtn.addEventListener('click', function () {
            const allChecked = checkboxes.length > 0 && checkboxes.every(function (checkbox) { return checkbox.checked; });
            checkboxes.forEach(function (checkbox) {
                checkbox.checked = !allChecked;
            });
            updateSelectionSummary();
        });
    }

    if (checkoutForm) {
        checkoutForm.addEventListener('submit', function (event) {
            if (!checkboxes.some(function (checkbox) { return checkbox.checked; })) {
                event.preventDefault();
                alert('Please select at least one product before checkout.');
            }
        });
    }

    updateSelectionSummary();
});
</script>
</body>
</html>
