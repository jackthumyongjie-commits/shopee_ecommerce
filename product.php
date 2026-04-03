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

function e(string $value): string
{
  return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$pdoPortal = getProductPortalPDO();
$defaultProductImage = 'asset/image/product_image.png';

$search = trim((string)($_GET['search'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;
$offset = ($page - 1) * $perPage;

$whereSql = '';
$params = [];
if ($search !== '') {
  $whereSql = ' WHERE p.product_name LIKE :search OR p.description LIKE :search ';
  $params[':search'] = '%' . $search . '%';
}

$countStmt = $pdoPortal->prepare('SELECT COUNT(*) FROM products p' . $whereSql);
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
  . $whereSql .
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
  <title>Products</title>
  <style>
    :root {
      --bg: #f4efe6;
      --bg-soft: #efe5d6;
      --card: #fffdf8;
      --text: #251c14;
      --muted: #776657;
      --line: #e8d6be;
      --accent: #d46a1f;
      --accent-strong: #ad4d0f;
      --shadow: 0 14px 24px rgba(37, 28, 20, 0.1);
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      font-family: system-ui, -apple-system, Segoe UI, sans-serif;
      color: var(--text);
      background:
        radial-gradient(circle at 8% 15%, rgba(212, 106, 31, 0.15), transparent 30%),
        radial-gradient(circle at 92% 85%, rgba(173, 77, 15, 0.13), transparent 28%),
        linear-gradient(140deg, var(--bg) 0%, var(--bg-soft) 58%, #f7f2ea 100%);
      min-height: 100vh;
    }

    .wrapper {
      width: min(1180px, 100%);
      margin: 0 auto;
      padding: 28px 16px 38px;
    }

    .head {
      display: flex;
      justify-content: space-between;
      gap: 10px;
      align-items: center;
      flex-wrap: wrap;
      margin-bottom: 14px;
    }

    h1 {
      margin: 0;
      font-size: 32px;
      letter-spacing: -0.02em;
    }

    .sub {
      margin: 4px 0 0;
      color: var(--muted);
      font-size: 14px;
    }

    .top-link {
      text-decoration: none;
      color: #fff;
      background: linear-gradient(135deg, var(--accent), var(--accent-strong));
      padding: 10px 14px;
      border-radius: 10px;
      font-weight: 700;
      font-size: 13px;
    }

    .search-bar {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
      margin-bottom: 18px;
    }

    .search-bar input {
      flex: 1;
      min-width: 220px;
      border: 1px solid var(--line);
      border-radius: 10px;
      padding: 11px 13px;
      font: inherit;
    }

    .btn {
      border: 0;
      border-radius: 10px;
      padding: 11px 14px;
      font-weight: 700;
      font-size: 13px;
      cursor: pointer;
      background: linear-gradient(135deg, var(--accent), var(--accent-strong));
      color: #fff;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
    }

    .btn.alt {
      background: #fff;
      color: var(--text);
      border: 1px solid var(--line);
    }

    .grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 14px;
    }

    .card {
      background: var(--card);
      border: 1px solid rgba(119, 102, 87, 0.2);
      border-radius: 14px;
      overflow: hidden;
      box-shadow: var(--shadow);
      display: flex;
      flex-direction: column;
    }

    .thumb {
      width: 100%;
      aspect-ratio: 1 / 1;
      object-fit: cover;
      background: #f8f1e6;
      border-bottom: 1px solid var(--line);
    }

    .card-body {
      padding: 12px;
      display: grid;
      gap: 8px;
    }

    .name {
      margin: 0;
      font-size: 16px;
      line-height: 1.3;
    }

    .desc {
      margin: 0;
      color: var(--muted);
      font-size: 13px;
      line-height: 1.5;
      min-height: 38px;
    }

    .meta {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 8px;
    }

    .price {
      font-weight: 800;
      color: #8d3908;
    }

    .stock {
      font-size: 12px;
      color: var(--muted);
    }

    .empty {
      background: var(--card);
      border: 1px solid rgba(119, 102, 87, 0.2);
      border-radius: 14px;
      padding: 22px;
      color: var(--muted);
    }

    .pager {
      margin-top: 18px;
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }

    .pager a,
    .pager span {
      text-decoration: none;
      padding: 8px 11px;
      border-radius: 9px;
      border: 1px solid var(--line);
      color: var(--text);
      font-size: 13px;
      font-weight: 700;
      background: #fff;
    }

    .pager .active {
      color: #fff;
      border-color: transparent;
      background: linear-gradient(135deg, var(--accent), var(--accent-strong));
    }

    @media (max-width: 1024px) {
      .grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }

    @media (max-width: 760px) {
      .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
      h1 { font-size: 28px; }
    }

    @media (max-width: 520px) {
      .grid { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>
  <main class="wrapper">
    <section class="head">
      <div>
        <h1>Products</h1>
        <p class="sub">Browse all available items.</p>
      </div>
      <a class="top-link" href="index.php">Back Home</a>
    </section>

    <form class="search-bar" method="get" action="product.php">
      <input type="text" name="search" value="<?php echo e($search); ?>" placeholder="Search product name or description">
      <button class="btn" type="submit">Search</button>
      <?php if ($search !== ''): ?>
        <a class="btn alt" href="product.php">Clear</a>
      <?php endif; ?>
    </form>

    <?php if (!$products): ?>
      <div class="empty">No product found.</div>
    <?php else: ?>
      <section class="grid">
        <?php foreach ($products as $product): ?>
          <?php
            $photo = (string)($product['photo_path'] ?? '');
            if ($photo === '') {
              $photo = $defaultProductImage;
            }
          ?>
          <article class="card">
            <img class="thumb" src="<?php echo e($photo); ?>" alt="<?php echo e((string)$product['product_name']); ?>">
            <div class="card-body">
              <h2 class="name"><?php echo e((string)$product['product_name']); ?></h2>
              <p class="desc"><?php echo e((string)($product['description'] ?? '')); ?></p>
              <div class="meta">
                <span class="price">RM <?php echo number_format((float)$product['price'], 2); ?></span>
                <span class="stock">Stock: <?php echo (int)$product['stock']; ?></span>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </section>

      <?php if ($totalPages > 1): ?>
        <div class="pager">
          <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <?php if ($i === $page): ?>
              <span class="active"><?php echo $i; ?></span>
            <?php else: ?>
              <a href="product.php?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
            <?php endif; ?>
          <?php endfor; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </main>
</body>
</html>