<?php

include_once '../config/config.php';
include_once '../config/auth.php';

$currentPath = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
?>
<link rel="stylesheet" href="admin_theme.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<nav class="col-md-3 col-lg-2 d-md-block sidebar collapse p-0">
    <div class="brand-block">
        <div class="d-flex align-items-center gap-3">
            <div class="brand-badge"><i class="bi bi-bag-check text-white"></i></div>
            <div>
                <h4 class="brand-title">BM Commerce</h4>
                <p class="brand-subtitle">Admin Panel</p>
            </div>
        </div>
    </div>

    <div class="nav flex-column">
        <a href="admin_dashboard.php" class="<?php echo $currentPath === 'admin_dashboard.php' ? 'active' : ''; ?>"><i class="bi bi-speedometer2"></i> Dashboard</a>
        <a href="category.php" class="<?php echo $currentPath === 'category.php' ? 'active' : ''; ?>"><i class="bi bi-tags"></i> Category Management</a>
        <a href="product_management.php" class="<?php echo $currentPath === 'product_management.php' ? 'active' : ''; ?>"><i class="bi bi-box-seam"></i> Product Management</a>
        <a href="member_management.php" class="<?php echo $currentPath === 'member_management.php' ? 'active' : ''; ?>"><i class="bi bi-people"></i> Member Management</a>
        <a href="order_management.php" class="<?php echo $currentPath === 'order_management.php' ? 'active' : ''; ?>"><i class="bi bi-receipt"></i> Order Management</a>
        <hr class="mx-3 my-2 border-light opacity-10">
        <a href="admin_logout.php" class="text-danger"><i class="bi bi-box-arrow-right"></i> Logout</a>
    </div>
</nav>