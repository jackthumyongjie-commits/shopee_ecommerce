<?php
require_once 'config/config.php';

function getProductPortalPDO(): PDO
{
    static $pdoPortal = null;
    if ($pdoPortal instanceof PDO) {
        return $pdoPortal;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=product_portal;charset=utf8mb4';
    $pdoPortal = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdoPortal;
}

function e(string $v): string
{
    return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

function uploadProductImage(?array $file): ?string
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed.');
    }

    $size = (int)($file['size'] ?? 0);
    if ($size > 5 * 1024 * 1024) {
        throw new RuntimeException('Image size must be <= 5MB.');
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Invalid uploaded image.');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string)finfo_file($finfo, $tmp) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only JPG, PNG, GIF, WEBP are allowed.');
    }

    $relDir = 'asset/image/productsimage/';
    $absDir = __DIR__ . '/asset/image/productsimage/';

    if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
        throw new RuntimeException('Cannot create image folder.');
    }

    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $absPath = $absDir . $name;
    if (!move_uploaded_file($tmp, $absPath)) {
        throw new RuntimeException('Cannot save uploaded image.');
    }

    return $relDir . $name;
}

function removeLocalProductImage(?string $path): void
{
    if (!$path) {
        return;
    }

    if (strpos($path, 'asset/image/productsimage/') !== 0) {
        return;
    }

    $abs = __DIR__ . '/' . $path;
    if (is_file($abs)) {
        @unlink($abs);
    }
}

$sessionUserId = $_SESSION['user_id'] ?? $_SESSION['admin_id'] ?? null;
$sessionRole = strtolower((string)($_SESSION['role'] ?? ''));
if (!$sessionUserId || $sessionRole !== 'admin') {
    header('Location: member_login.php');
    exit;
}

$pdoPortal = getProductPortalPDO();
$message = '';
$error = '';
$defaultProductImage = 'asset/image/product_image.png';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create') {
            $name = trim((string)($_POST['product_name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $priceRaw = trim((string)($_POST['price'] ?? '0'));
            $stockRaw = trim((string)($_POST['stock'] ?? '0'));

            if ($name === '') {
                throw new RuntimeException('Product name is required.');
            }
            if (!is_numeric($priceRaw) || (float)$priceRaw < 0) {
                throw new RuntimeException('Price must be a valid non-negative number.');
            }
            if (!ctype_digit($stockRaw)) {
                throw new RuntimeException('Stock must be a non-negative integer.');
            }

            $price = number_format((float)$priceRaw, 2, '.', '');
            $stock = (int)$stockRaw;
            $imagePath = uploadProductImage($_FILES['photo'] ?? null);

            $pdoPortal->beginTransaction();

            $ins = $pdoPortal->prepare('INSERT INTO products (product_name, description, price, stock) VALUES (?, ?, ?, ?)');
            $ins->execute([$name, $description, $price, $stock]);
            $productId = (int)$pdoPortal->lastInsertId();

            if ($imagePath !== null) {
                $insPhoto = $pdoPortal->prepare('INSERT INTO product_photos (product_id, photo_path) VALUES (?, ?)');
                $insPhoto->execute([$productId, $imagePath]);
            }

            $pdoPortal->commit();
            $message = 'Product created successfully.';
        }

        if ($action === 'delete') {
            $productId = (int)($_POST['product_id'] ?? 0);
            if ($productId <= 0) {
                throw new RuntimeException('Invalid product id.');
            }

            $q = $pdoPortal->prepare('SELECT photo_path FROM product_photos WHERE product_id = ?');
            $q->execute([$productId]);
            $photoPaths = $q->fetchAll(PDO::FETCH_COLUMN) ?: [];

            $pdoPortal->beginTransaction();
            $del = $pdoPortal->prepare('DELETE FROM products WHERE product_id = ?');
            $del->execute([$productId]);
            $pdoPortal->commit();

            foreach ($photoPaths as $p) {
                removeLocalProductImage((string)$p);
            }

            $message = 'Product deleted successfully.';
        }
    } catch (Throwable $t) {
        if ($pdoPortal->inTransaction()) {
            $pdoPortal->rollBack();
        }
        $error = $t->getMessage();
    }
}

$search = trim((string)($_GET['search'] ?? ''));
$where = '';
$params = [];
if ($search !== '') {
    $where = ' WHERE p.product_name LIKE :q OR p.description LIKE :q';
    $params[':q'] = '%' . $search . '%';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$countStmt = $pdoPortal->prepare('SELECT COUNT(*) FROM products p' . $where);
foreach ($params as $k => $v) {
    $countStmt->bindValue($k, $v);
}
$countStmt->execute();
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$listSql = 'SELECT p.*, pp.photo_path
    FROM products p
    LEFT JOIN (
        SELECT a.product_id, a.photo_path
        FROM product_photos a
        INNER JOIN (
            SELECT product_id, MIN(photo_id) AS first_id
            FROM product_photos
            GROUP BY product_id
        ) b ON b.product_id = a.product_id AND b.first_id = a.photo_id
    ) pp ON pp.product_id = p.product_id'
    . $where .
    ' ORDER BY p.created_at DESC LIMIT :offset, :lim';

$listStmt = $pdoPortal->prepare($listSql);
foreach ($params as $k => $v) {
    $listStmt->bindValue($k, $v);
}
$listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$listStmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$listStmt->execute();
$products = $listStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Management</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, Segoe UI, sans-serif; background: #f4f6fb; color: #1f2937; }
        .wrap { max-width: 1100px; margin: 24px auto; padding: 0 16px; }
        .box { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 16px; box-shadow: 0 12px 24px rgba(15,23,42,.06); }
        h1 { margin: 0 0 12px; }
        .grid { display: grid; grid-template-columns: 320px 1fr; gap: 16px; }
        label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 8px; }
        input, textarea { width: 100%; border: 1px solid #d1d5db; border-radius: 10px; padding: 10px 12px; font: inherit; box-sizing: border-box; }
        textarea { min-height: 90px; resize: vertical; }
        .row { margin-bottom: 10px; }
        .btn { border: none; border-radius: 10px; padding: 10px 12px; background: #2563eb; color: #fff; font-weight: 700; cursor: pointer; }
        .btn-danger { background: #dc2626; }
        .btn-light { background: #f3f4f6; color: #111827; text-decoration: none; display: inline-block; }
        .flash { margin-bottom: 10px; padding: 10px 12px; border-radius: 10px; font-size: 13px; }
        .ok { background: #ecfdf5; color: #166534; border: 1px solid #a7f3d0; }
        .err { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .search { display: flex; gap: 8px; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 12px; overflow: hidden; border: 1px solid #e5e7eb; }
        th, td { padding: 10px; border-bottom: 1px solid #eef2f7; text-align: left; }
        th { background: #f8fafc; font-size: 13px; }
        tr:last-child td { border-bottom: none; }
        .pimg { width: 58px; height: 58px; border-radius: 10px; object-fit: cover; border: 1px solid #e5e7eb; background: #f8fafc; }
        .actions { display: flex; gap: 6px; }
        .pager { margin-top: 12px; display: flex; gap: 6px; flex-wrap: wrap; }
        .pager a, .pager span { padding: 7px 10px; border-radius: 8px; border: 1px solid #d1d5db; text-decoration: none; color: #111827; font-size: 13px; }
        .pager .active { background: #2563eb; color: #fff; border-color: #2563eb; }
        @media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Product Management</h1>
    <div class="grid">
        <section class="box">
            <h3>Add Product</h3>
            <?php if ($message !== ''): ?><div class="flash ok"><?php echo e($message); ?></div><?php endif; ?>
            <?php if ($error !== ''): ?><div class="flash err"><?php echo e($error); ?></div><?php endif; ?>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="action" value="create">
                <div class="row">
                    <label>Product Name</label>
                    <input type="text" name="product_name" maxlength="150" required>
                </div>
                <div class="row">
                    <label>Description</label>
                    <textarea name="description"></textarea>
                </div>
                <div class="row">
                    <label>Price</label>
                    <input type="number" name="price" min="0" step="0.01" required>
                </div>
                <div class="row">
                    <label>Stock</label>
                    <input type="number" name="stock" min="0" step="1" required>
                </div>
                <div class="row">
                    <label>Photo</label>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/gif,image/webp">
                </div>
                <button class="btn" type="submit">Create Product</button>
            </form>
        </section>

        <section class="box">
            <form class="search" method="get">
                <input type="text" name="search" value="<?php echo e($search); ?>" placeholder="Search product...">
                <button class="btn" type="submit">Search</button>
                <?php if ($search !== ''): ?><a class="btn btn-light" href="product_management.php">Clear</a><?php endif; ?>
            </form>
            <table>
                <thead>
                <tr>
                    <th>Image</th>
                    <th>Name</th>
                    <th>Price</th>
                    <th>Stock</th>
                    <th>Action</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$products): ?>
                    <tr><td colspan="5">No products found.</td></tr>
                <?php else: ?>
                    <?php foreach ($products as $p): ?>
                        <?php $img = (string)($p['photo_path'] ?? ''); if ($img === '') { $img = $defaultProductImage; } ?>
                        <tr>
                            <td><img class="pimg" src="<?php echo e($img); ?>" alt="Product"></td>
                            <td>
                                <strong><?php echo e((string)$p['product_name']); ?></strong><br>
                                <small><?php echo e((string)($p['description'] ?? '')); ?></small>
                            </td>
                            <td>RM <?php echo number_format((float)$p['price'], 2); ?></td>
                            <td><?php echo (int)$p['stock']; ?></td>
                            <td>
                                <div class="actions">
                                    <form method="post" onsubmit="return confirm('Delete this product?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="product_id" value="<?php echo (int)$p['product_id']; ?>">
                                        <button class="btn btn-danger" type="submit">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>

            <?php if ($totalPages > 1): ?>
                <div class="pager">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <?php if ($i === $page): ?>
                            <span class="active"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="product_management.php?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
</body>
</html>
