<?php

include_once '../config/config.php';
include_once '../config/auth.php';

function generateAdminOrderUrl(array $params = []): string
{
    $filtered = [];
    foreach ($params as $key => $value) {
        if ($value === '' || $value === null) {
            continue;
        }
        $filtered[$key] = $value;
    }

    $query = http_build_query($filtered);
    return 'order_management.php' . ($query !== '' ? '?' . $query : '');
}

function ensureOrdersTableExists(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS Orders (
            OrderId CHAR(36) PRIMARY KEY,
            UserId CHAR(36),
            AddressId CHAR(36),
            TotalAmount DECIMAL(10, 2) NOT NULL,
            OrderStatus VARCHAR(50) DEFAULT 'Pending',
            PaymentMethod VARCHAR(50) DEFAULT 'COD',
            ShippingMethod VARCHAR(50) DEFAULT 'standard',
            ShippingExtra DECIMAL(10, 2) DEFAULT 0,
            DiscountAmount DECIMAL(10, 2) DEFAULT 0,
            OrderDate DATETIME DEFAULT CURRENT_TIMESTAMP,
            ShippingAddress TEXT,
            INDEX idx_Orders_UserId (UserId),
            INDEX idx_Orders_OrderStatus (OrderStatus),
            INDEX idx_Orders_PaymentMethod (PaymentMethod)
        )"
    );

    $checked = true;
}

function ensureOrdersCompatibility(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    $columnsToAdd = [
        'Orders' => [
            "PaymentMethod VARCHAR(50) DEFAULT 'COD' AFTER OrderStatus",
            "ShippingMethod VARCHAR(50) DEFAULT 'standard' AFTER PaymentMethod",
            'ShippingExtra DECIMAL(10, 2) DEFAULT 0 AFTER ShippingMethod',
            'DiscountAmount DECIMAL(10, 2) DEFAULT 0 AFTER ShippingExtra',
            'OrderDate DATETIME DEFAULT CURRENT_TIMESTAMP AFTER DiscountAmount',
            'ShippingAddress TEXT AFTER OrderDate',
        ],
        'OrderItems' => [
            'UnitPrice DECIMAL(10, 2) NOT NULL DEFAULT 0 AFTER Quantity',
        ],
    ];

    foreach ($columnsToAdd as $tableName => $definitions) {
        foreach ($definitions as $definition) {
            $columnName = trim(strtok($definition, ' '));
            $columnStmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = :table_name
                   AND COLUMN_NAME = :column_name"
            );
            $columnStmt->execute([
                ':table_name' => $tableName,
                ':column_name' => $columnName,
            ]);

            if ((int) $columnStmt->fetchColumn() === 0) {
                $pdo->exec('ALTER TABLE ' . $tableName . ' ADD COLUMN ' . $definition);
            }
        }
    }

    $checked = true;
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

ensureOrdersTableExists($pdo);
ensureOrdersCompatibility($pdo);

$errors = [];
$successMessage = '';

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$paymentFilter = trim($_GET['payment'] ?? '');
$perPage = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
if (!in_array($perPage, [5, 10, 20], true)) {
    $perPage = 10;
}

$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) {
    $page = 1;
}

$stateParams = [
    'search' => $search,
    'status' => $statusFilter,
    'payment' => $paymentFilter,
    'per_page' => $perPage,
    'page' => $page,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $errors[] = 'Invalid request token. Please refresh the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $orderId = trim($_POST['order_id'] ?? '');

        if ($orderId === '') {
            $errors[] = 'Missing order ID.';
        } else {
            try {
                if ($action === 'update_status') {
                    $newStatus = trim($_POST['order_status'] ?? '');
                    $allowedStatuses = ['Pending', 'Processing', 'Shipped', 'Completed', 'Cancelled'];

                    if (!in_array($newStatus, $allowedStatuses, true)) {
                        $errors[] = 'Invalid order status.';
                    } else {
                        $stmt = $pdo->prepare('UPDATE Orders SET OrderStatus = :status WHERE OrderId = :order_id');
                        $stmt->execute([
                            ':status' => $newStatus,
                            ':order_id' => $orderId,
                        ]);
                        $successMessage = 'Order status updated successfully.';
                    }
                }

                if ($action === 'mark_cancelled') {
                    $stmt = $pdo->prepare('UPDATE Orders SET OrderStatus = :status WHERE OrderId = :order_id');
                    $stmt->execute([
                        ':status' => 'Cancelled',
                        ':order_id' => $orderId,
                    ]);
                    $successMessage = 'Order marked as cancelled.';
                }
            } catch (Exception $e) {
                $errors[] = 'Unable to update order: ' . $e->getMessage();
            }
        }
    }
}

$whereClause = ' WHERE 1=1';
$searchParams = [];

if ($search !== '') {
    $whereClause .= ' AND (o.OrderId LIKE :search_text OR u.Email LIKE :search_text OR a.RecipientName LIKE :search_text OR o.PaymentMethod LIKE :search_text OR o.OrderStatus LIKE :search_text)';
    $searchParams[':search_text'] = '%' . $search . '%';
}

if ($statusFilter !== '') {
    $whereClause .= ' AND o.OrderStatus = :order_status';
    $searchParams[':order_status'] = $statusFilter;
}

if ($paymentFilter !== '') {
    $whereClause .= ' AND o.PaymentMethod = :payment_method';
    $searchParams[':payment_method'] = $paymentFilter;
}

$countSql = 'SELECT COUNT(*)
             FROM Orders o
             LEFT JOIN Users u ON o.UserId = u.UserId
             LEFT JOIN Addresses a ON o.AddressId = a.AddressId'
             . $whereClause;
$countStmt = $pdo->prepare($countSql);
foreach ($searchParams as $key => $value) {
    $countStmt->bindValue($key, $value, PDO::PARAM_STR);
}
$countStmt->execute();
$totalItems = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalItems / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
    $stateParams['page'] = $page;
}

$offset = ($page - 1) * $perPage;

$orderSql = 'SELECT o.OrderId, o.TotalAmount, o.OrderStatus, o.PaymentMethod, o.ShippingMethod, o.ShippingExtra, o.DiscountAmount, o.OrderDate, o.ShippingAddress,
                    u.Email AS CustomerEmail,
                    a.RecipientName, a.PhoneNumber, a.FullAddress,
                    COUNT(oi.OrderItemId) AS ItemCount
             FROM Orders o
             LEFT JOIN Users u ON o.UserId = u.UserId
             LEFT JOIN Addresses a ON o.AddressId = a.AddressId
             LEFT JOIN OrderItems oi ON o.OrderId = oi.OrderId'
             . $whereClause
             . ' GROUP BY o.OrderId, o.TotalAmount, o.OrderStatus, o.PaymentMethod, o.ShippingMethod, o.ShippingExtra, o.DiscountAmount, o.OrderDate, o.ShippingAddress, u.Email, a.RecipientName, a.PhoneNumber, a.FullAddress
               ORDER BY o.OrderDate DESC
               LIMIT :limit OFFSET :offset';
$orderStmt = $pdo->prepare($orderSql);
foreach ($searchParams as $key => $value) {
    $orderStmt->bindValue($key, $value, PDO::PARAM_STR);
}
$orderStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$orderStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$orderStmt->execute();
$orders = $orderStmt->fetchAll(PDO::FETCH_ASSOC);

$detailOrderId = trim($_GET['detail'] ?? '');
$orderDetails = null;
$orderItems = [];

if ($detailOrderId !== '') {
    $detailStmt = $pdo->prepare(
        'SELECT o.*, u.Email AS CustomerEmail, u.UserId AS CustomerId, a.RecipientName, a.PhoneNumber, a.FullAddress
         FROM Orders o
         LEFT JOIN Users u ON o.UserId = u.UserId
         LEFT JOIN Addresses a ON o.AddressId = a.AddressId
         WHERE o.OrderId = :order_id LIMIT 1'
    );
    $detailStmt->execute([':order_id' => $detailOrderId]);
    $orderDetails = $detailStmt->fetch(PDO::FETCH_ASSOC);

    if ($orderDetails) {
        $itemsStmt = $pdo->prepare(
            'SELECT oi.OrderItemId, oi.ProductId, oi.Quantity, oi.UnitPrice,
                    p.ProductName,
                    (SELECT pi.ImageUrl FROM ProductImages pi WHERE pi.ProductId = p.ProductId ORDER BY pi.IsPrimary DESC LIMIT 1) AS ImageUrl
             FROM OrderItems oi
             LEFT JOIN Products p ON oi.ProductId = p.ProductId
             WHERE oi.OrderId = :order_id'
        );
        $itemsStmt->execute([':order_id' => $detailOrderId]);
        $orderItems = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

$statusOptions = ['Pending', 'Processing', 'Shipped', 'Completed', 'Cancelled'];
$paymentOptions = ['COD', 'Online'];
$summarySql = 'SELECT
    COUNT(*) AS total_orders,
    COALESCE(SUM(TotalAmount), 0) AS total_revenue,
    SUM(CASE WHEN OrderStatus = "Pending" THEN 1 ELSE 0 END) AS pending_count,
    SUM(CASE WHEN OrderStatus = "Processing" THEN 1 ELSE 0 END) AS processing_count,
    SUM(CASE WHEN OrderStatus = "Shipped" THEN 1 ELSE 0 END) AS shipped_count
    FROM Orders';
$summaryStmt = $pdo->query($summarySql);
$orderSummary = $summaryStmt ? $summaryStmt->fetch(PDO::FETCH_ASSOC) : [
    'total_orders' => 0,
    'total_revenue' => 0,
    'pending_count' => 0,
    'processing_count' => 0,
    'shipped_count' => 0,
];

function orderStatusBadgeClass(string $status): string
{
    return match ($status) {
        'Pending' => 'text-bg-warning',
        'Processing' => 'text-bg-primary',
        'Shipped' => 'text-bg-info',
        'Completed' => 'text-bg-success',
        'Cancelled' => 'text-bg-danger',
        default => 'text-bg-secondary',
    };
}

function paymentBadgeClass(string $method): string
{
    return $method === 'COD' ? 'text-bg-secondary' : 'text-bg-dark';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Management | BM Commerce</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../admin/admin_theme.css">
    <style>
        .order-filter-shell {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            align-items: end;
        }

        .order-card {
            border: 1px solid var(--admin-border);
            border-radius: 20px;
            background: var(--admin-surface-strong);
            box-shadow: var(--admin-shadow);
        }

        .order-table thead th {
            white-space: nowrap;
        }

        .order-table tbody td {
            vertical-align: middle;
        }

        .mini-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.28rem 0.62rem;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 700;
        }

        .order-detail-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1rem;
        }

        .detail-box {
            background: #f8fbf9;
            border: 1px solid rgba(15, 143, 111, 0.12);
            border-radius: 16px;
            padding: 1rem;
        }

        .detail-label {
            color: var(--admin-muted);
            font-size: 0.82rem;
            font-weight: 700;
            margin-bottom: 0.35rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        .detail-value {
            font-weight: 700;
            color: var(--admin-ink);
            word-break: break-word;
        }

        .order-item-card {
            display: flex;
            gap: 0.9rem;
            align-items: center;
            padding: 0.85rem;
            border: 1px solid #e3ede7;
            border-radius: 16px;
            background: #fff;
        }

        .order-item-image {
            width: 72px;
            height: 72px;
            border-radius: 14px;
            object-fit: cover;
            background: #edf7f3;
            flex-shrink: 0;
        }

        .order-item-meta {
            flex: 1;
            min-width: 0;
        }

        @media (max-width: 991.98px) {
            .order-detail-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="container-fluid admin-shell">
    <div class="row g-0">
        <?php include '../layout/admin_nav.php'; ?>

        <main class="col-md-9 ms-sm-auto col-lg-10 admin-main">
            <section class="admin-hero mb-4">
                <span class="eyebrow"><i class="bi bi-receipt"></i> Order Control Center</span>
                <h1>Order Management</h1>
                <p>Track orders, review purchased items, and update fulfillment status from one place.</p>
            </section>

            <div class="admin-toolbar mb-4">
                <div class="metrics">
                    <div class="admin-metric">
                        <div class="label">Total Orders</div>
                        <span class="value"><?php echo number_format((int) ($orderSummary['total_orders'] ?? 0)); ?></span>
                    </div>
                    <div class="admin-metric">
                        <div class="label">Revenue</div>
                        <span class="value">RM <?php echo number_format((float) ($orderSummary['total_revenue'] ?? 0), 2); ?></span>
                    </div>
                    <div class="admin-metric">
                        <div class="label">Pending</div>
                        <span class="value"><?php echo number_format((int) ($orderSummary['pending_count'] ?? 0)); ?></span>
                    </div>
                    <div class="admin-metric">
                        <div class="label">Processing</div>
                        <span class="value"><?php echo number_format((int) ($orderSummary['processing_count'] ?? 0)); ?></span>
                    </div>
                </div>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <?php foreach ($errors as $error): ?>
                        <div><?php echo htmlspecialchars($error); ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($successMessage !== ''): ?>
                <div class="alert alert-success">
                    <?php echo htmlspecialchars($successMessage); ?>
                </div>
            <?php endif; ?>

            <div class="card admin-card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="mb-1">Orders</h5>
                        <div class="text-muted small">Browse and manage every purchase from customers.</div>
                    </div>
                    <span class="admin-badge-soft"><i class="bi bi-funnel"></i><?php echo $totalItems; ?> result(s)</span>
                </div>
                <div class="card-body border-bottom">
                    <form id="orderSearchForm" method="get" action="order_management.php" class="order-filter-shell">
                        <input type="hidden" name="page" value="1">
                        <div class="flex-grow-1">
                            <label class="form-label" for="search">Search</label>
                            <input type="text" class="form-control" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Order ID, customer email, recipient name">
                        </div>
                        <div>
                            <label class="form-label" for="status">Status</label>
                            <select class="form-select" id="status" name="status">
                                <option value="">All</option>
                                <?php foreach ($statusOptions as $status): ?>
                                    <option value="<?php echo htmlspecialchars($status); ?>" <?php echo $statusFilter === $status ? 'selected' : ''; ?>><?php echo htmlspecialchars($status); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="payment">Payment</label>
                            <select class="form-select" id="payment" name="payment">
                                <option value="">All</option>
                                <?php foreach ($paymentOptions as $method): ?>
                                    <option value="<?php echo htmlspecialchars($method); ?>" <?php echo $paymentFilter === $method ? 'selected' : ''; ?>><?php echo htmlspecialchars($method); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="per_page">Per Page</label>
                            <select class="form-select" id="per_page" name="per_page">
                                <option value="5" <?php echo $perPage === 5 ? 'selected' : ''; ?>>5</option>
                                <option value="10" <?php echo $perPage === 10 ? 'selected' : ''; ?>>10</option>
                                <option value="20" <?php echo $perPage === 20 ? 'selected' : ''; ?>>20</option>
                            </select>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary admin-btn-primary">Apply</button>
                            <a href="order_management.php" class="btn btn-outline-secondary">Reset</a>
                        </div>
                    </form>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 order-table">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Items</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Payment</th>
                                <th>Date</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($orders)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5 text-muted">No orders found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($orders as $order): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-bold"><?php echo htmlspecialchars($order['OrderId']); ?></div>
                                            <div class="text-muted small"><?php echo htmlspecialchars($order['ShippingMethod']); ?> shipping</div>
                                        </td>
                                        <td>
                                            <div class="fw-semibold"><?php echo htmlspecialchars($order['CustomerEmail'] ?? 'Not set'); ?></div>
                                            <div class="text-muted small"><?php echo htmlspecialchars($order['RecipientName'] ?? 'No recipient'); ?></div>
                                        </td>
                                        <td>
                                            <span class="mini-pill bg-light text-dark border"><i class="bi bi-box"></i><?php echo number_format((int) ($order['ItemCount'] ?? 0)); ?></span>
                                        </td>
                                        <td>
                                            <div class="fw-bold">RM <?php echo number_format((float) $order['TotalAmount'], 2); ?></div>
                                            <?php if ((float) ($order['DiscountAmount'] ?? 0) > 0): ?>
                                                <div class="text-success small">Discount applied</div>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge <?php echo orderStatusBadgeClass((string) $order['OrderStatus']); ?>"><?php echo htmlspecialchars($order['OrderStatus']); ?></span></td>
                                        <td><span class="badge <?php echo paymentBadgeClass((string) $order['PaymentMethod']); ?>"><?php echo htmlspecialchars($order['PaymentMethod']); ?></span></td>
                                        <td><?php echo htmlspecialchars((string) $order['OrderDate']); ?></td>
                                        <td>
                                            <div class="d-flex justify-content-end gap-2 flex-wrap">
                                                <a class="btn btn-sm btn-outline-primary" href="<?php echo htmlspecialchars(generateAdminOrderUrl(array_merge($stateParams, ['detail' => $order['OrderId']]))); ?>">View</a>
                                                <form method="post" action="<?php echo htmlspecialchars(generateAdminOrderUrl($stateParams)); ?>" class="d-flex gap-2">
                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order['OrderId']); ?>">
                                                    <select class="form-select form-select-sm" name="order_status" style="min-width: 140px;">
                                                        <?php foreach ($statusOptions as $status): ?>
                                                            <option value="<?php echo htmlspecialchars($status); ?>" <?php echo $order['OrderStatus'] === $status ? 'selected' : ''; ?>><?php echo htmlspecialchars($status); ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="submit" class="btn btn-sm btn-outline-success">Save</button>
                                                </form>
                                                <?php if ($order['OrderStatus'] !== 'Cancelled'): ?>
                                                    <form method="post" action="<?php echo htmlspecialchars(generateAdminOrderUrl($stateParams)); ?>" onsubmit="return confirm('Mark this order as cancelled?');">
                                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                                        <input type="hidden" name="action" value="mark_cancelled">
                                                        <input type="hidden" name="order_id" value="<?php echo htmlspecialchars($order['OrderId']); ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($totalItems > 0): ?>
                    <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <small class="text-muted">
                            Showing <?php echo $offset + 1; ?> to <?php echo min($offset + count($orders), $totalItems); ?> of <?php echo $totalItems; ?> entries
                        </small>
                        <nav aria-label="Order list pagination">
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="<?php echo htmlspecialchars(generateAdminOrderUrl(array_merge($stateParams, ['page' => $page - 1]))); ?>">Previous</a>
                                </li>
                                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                    <li class="page-item <?php echo $p === $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="<?php echo htmlspecialchars(generateAdminOrderUrl(array_merge($stateParams, ['page' => $p]))); ?>"><?php echo $p; ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="<?php echo htmlspecialchars(generateAdminOrderUrl(array_merge($stateParams, ['page' => $page + 1]))); ?>">Next</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($orderDetails): ?>
                <div class="card admin-card mt-4">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h5 class="mb-1">Order Details</h5>
                            <div class="text-muted small">Order <?php echo htmlspecialchars($orderDetails['OrderId']); ?></div>
                        </div>
                        <a href="order_management.php" class="btn btn-sm btn-outline-secondary">Close</a>
                    </div>
                    <div class="card-body">
                        <div class="order-detail-grid mb-4">
                            <div class="detail-box">
                                <div class="detail-label">Customer</div>
                                <div class="detail-value"><?php echo htmlspecialchars($orderDetails['CustomerEmail'] ?? 'Not set'); ?></div>
                            </div>
                            <div class="detail-box">
                                <div class="detail-label">Order Date</div>
                                <div class="detail-value"><?php echo htmlspecialchars((string) $orderDetails['OrderDate']); ?></div>
                            </div>
                            <div class="detail-box">
                                <div class="detail-label">Status</div>
                                <div class="detail-value"><span class="badge <?php echo orderStatusBadgeClass((string) $orderDetails['OrderStatus']); ?>"><?php echo htmlspecialchars($orderDetails['OrderStatus']); ?></span></div>
                            </div>
                            <div class="detail-box">
                                <div class="detail-label">Payment</div>
                                <div class="detail-value"><?php echo htmlspecialchars($orderDetails['PaymentMethod']); ?></div>
                            </div>
                            <div class="detail-box">
                                <div class="detail-label">Shipping</div>
                                <div class="detail-value"><?php echo htmlspecialchars($orderDetails['ShippingMethod']); ?> shipping</div>
                            </div>
                            <div class="detail-box">
                                <div class="detail-label">Total</div>
                                <div class="detail-value">RM <?php echo number_format((float) $orderDetails['TotalAmount'], 2); ?></div>
                            </div>
                        </div>

                        <div class="mb-4">
                            <h6 class="mb-3">Delivery Address</h6>
                            <div class="detail-box">
                                <div class="fw-semibold mb-1"><?php echo htmlspecialchars($orderDetails['RecipientName'] ?? 'Not set'); ?></div>
                                <div class="text-muted small mb-1"><?php echo htmlspecialchars($orderDetails['PhoneNumber'] ?? 'Not set'); ?></div>
                                <div><?php echo nl2br(htmlspecialchars($orderDetails['FullAddress'] ?? $orderDetails['ShippingAddress'] ?? 'Not set')); ?></div>
                            </div>
                        </div>

                        <h6 class="mb-3">Purchased Items</h6>
                        <div class="d-grid gap-3">
                            <?php foreach ($orderItems as $item): ?>
                                <div class="order-item-card">
                                    <?php if (!empty($item['ImageUrl'])): ?>
                                        <img src="<?php echo htmlspecialchars('../' . ltrim((string) $item['ImageUrl'], '/')); ?>" class="order-item-image" alt="<?php echo htmlspecialchars($item['ProductName'] ?? 'Product'); ?>">
                                    <?php else: ?>
                                        <div class="order-item-image d-flex align-items-center justify-content-center">
                                            <i class="bi bi-box-seam text-muted fs-4"></i>
                                        </div>
                                    <?php endif; ?>
                                    <div class="order-item-meta">
                                        <div class="fw-semibold"><?php echo htmlspecialchars($item['ProductName'] ?? 'Unknown product'); ?></div>
                                        <div class="text-muted small">Qty: <?php echo (int) $item['Quantity']; ?></div>
                                        <div class="text-muted small">Unit Price: RM <?php echo number_format((float) $item['UnitPrice'], 2); ?></div>
                                    </div>
                                    <div class="fw-bold text-end">
                                        RM <?php echo number_format((float) $item['UnitPrice'] * (int) $item['Quantity'], 2); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    const form = document.getElementById('orderSearchForm');
    const searchInput = document.getElementById('search');
    const statusSelect = document.getElementById('status');
    const paymentSelect = document.getElementById('payment');
    const perPageSelect = document.getElementById('per_page');

    if (!form || !searchInput || !statusSelect || !paymentSelect || !perPageSelect) {
        return;
    }

    let searchTimer = null;

    searchInput.addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
            form.submit();
        }, 350);
    });

    statusSelect.addEventListener('change', function () {
        form.submit();
    });

    paymentSelect.addEventListener('change', function () {
        form.submit();
    });

    perPageSelect.addEventListener('change', function () {
        form.submit();
    });
})();
</script>
</body>
</html>
