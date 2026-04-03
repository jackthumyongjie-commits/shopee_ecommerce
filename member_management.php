<?php
require_once 'config/config.php';

// 只允许管理员访问
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    header('Location: member_login.php');
    exit;
}

$message = '';
$error = '';

// 搜索和过滤
$searchTerm = trim($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

// 获取会员总数和列表
$query = "SELECT u.UserId, u.Email, u.CreatedDate, r.RoleName, p.FirstName, p.LastName, p.PhoneNumber, p.ProfilePhotoUrl
          FROM Users u
          LEFT JOIN Roles r ON u.RoleId = r.RoleId
          LEFT JOIN UserProfile p ON u.UserId = p.UserId
          WHERE r.RoleName = 'Member'";

$countQuery = "SELECT COUNT(*) as total FROM Users u
               LEFT JOIN Roles r ON u.RoleId = r.RoleId
               WHERE r.RoleName = 'Member'";

if ($searchTerm !== '') {
    $query .= " AND (u.Email LIKE :search OR p.FirstName LIKE :search OR p.LastName LIKE :search OR p.PhoneNumber LIKE :search)";
    $countQuery .= " AND (u.Email LIKE :search OR p.FirstName LIKE :search OR p.LastName LIKE :search OR p.PhoneNumber LIKE :search)";
}

$query .= " ORDER BY u.CreatedDate DESC LIMIT :offset, :perPage";

// 获取总数
$stmtCount = $pdo->prepare($countQuery);
if ($searchTerm !== '') {
    $stmtCount->bindValue(':search', "%$searchTerm%");
}
$stmtCount->execute();
$totalRows = $stmtCount->fetch(PDO::FETCH_ASSOC)['total'];
$totalPages = ceil($totalRows / $perPage);

// 获取会员列表
$stmt = $pdo->prepare($query);
if ($searchTerm !== '') {
    $stmt->bindValue(':search', "%$searchTerm%");
}
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->bindValue(':perPage', $perPage, PDO::PARAM_INT);
$stmt->execute();
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 删除会员
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $userId = (int)$_POST['user_id'];
    $deleteUser = $pdo->prepare('DELETE FROM Users WHERE UserId = :userId');
    $result = $deleteUser->execute([':userId' => $userId]);
    
    if ($result) {
        $message = 'Member deleted successfully.';
        header('Refresh: 2; url=member_management.php');
    } else {
        $error = 'Failed to delete member.';
    }
}

// 更改激活状态
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_status') {
    $userId = (int)$_POST['user_id'];
    $newStatus = (int)$_POST['status'];
    
    $updateStatus = $pdo->prepare('UPDATE Users SET IsActive = :status WHERE UserId = :userId');
    $result = $updateStatus->execute([':status' => $newStatus, ':userId' => $userId]);
    
    if ($result) {
        $message = 'Member status updated successfully.';
    } else {
        $error = 'Failed to update member status.';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Member Management</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: #f5f5f8;
            color: #1f2937;
        }

        header {
            background: #fff;
            border-bottom: 1px solid #e2e8f0;
            padding: 18px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        header h1 {
            margin: 0;
            font-size: 1.7rem;
        }

        .nav-back {
            text-decoration: none;
            color: #2563eb;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .nav-back:hover {
            text-decoration: underline;
        }

        main {
            max-width: 1200px;
            margin: 24px auto;
            padding: 0 20px;
        }

        .search-bar {
            display: flex;
            gap: 12px;
            margin-bottom: 24px;
        }

        .search-bar input {
            flex: 1;
            padding: 10px 14px;
            border: 1px solid #ccd0d7;
            border-radius: 10px;
            font-size: 1rem;
        }

        .search-bar button {
            padding: 10px 16px;
            background: #2563eb;
            color: #fff;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
        }

        .search-bar button:hover {
            background: #1e40af;
        }

        .alert {
            padding: 12px 14px;
            border-radius: 10px;
            margin-bottom: 18px;
        }

        .alert-success {
            background: #ecfdf5;
            color: #166534;
            border: 1px solid #a7f3d0;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(15, 23, 42, 0.06);
        }

        thead {
            background: rgba(37, 99, 235, 0.1);
        }

        th, td {
            padding: 14px 16px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }

        th {
            font-weight: 600;
            color: #1f2937;
        }

        tr:last-child td {
            border-bottom: none;
        }

        .member-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            overflow: hidden;
            background: #e5e7eb;
            display: inline-block;
            margin-right: 8px;
        }

        .member-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .member-info {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .btn {
            padding: 8px 12px;
            border-radius: 8px;
            border: 1px solid transparent;
            font-weight: 600;
            cursor: pointer;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .btn-primary {
            background: #2563eb;
            color: #fff;
        }

        .btn-primary:hover {
            background: #1e40af;
        }

        .btn-danger {
            background: #ef4444;
            color: #fff;
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        .btn-secondary {
            background: rgba(243, 244, 246, 0.95);
            color: #1f2937;
            border-color: rgba(203, 213, 225, 0.9);
        }

        .btn-secondary:hover {
            background: rgba(229, 231, 235, 0.95);
        }

        .actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin-top: 24px;
        }

        .pagination a, .pagination span {
            padding: 8px 12px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            text-decoration: none;
            color: #1f2937;
            font-weight: 600;
        }

        .pagination a:hover {
            background: #f3f4f6;
        }

        .pagination .active {
            background: #2563eb;
            color: #fff;
            border-color: #2563eb;
        }

        .stats {
            display: flex;
            gap: 18px;
            margin-bottom: 24px;
            flex-wrap: wrap;
        }

        .stat-card {
            flex: 1 1 200px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px;
            box-shadow: 0 4px 6px rgba(15, 23, 42, 0.06);
        }

        .stat-card h2 {
            margin: 0 0 6px;
            font-size: 1.1rem;
        }

        .stat-card p {
            margin: 0;
            color: #4b5563;
            font-size: 2rem;
            font-weight: 700;
            color: #2563eb;
        }

        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 999;
            align-items: center;
            justify-content: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-box {
            background: #fff;
            border-radius: 14px;
            padding: 24px;
            max-width: 400px;
            width: 90%;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
        }

        .modal-box h3 {
            margin-top: 0;
            margin-bottom: 16px;
        }

        .modal-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-top: 18px;
        }

        .modal-actions button {
            padding: 10px 16px;
            border-radius: 8px;
            border: none;
            font-weight: 600;
            cursor: pointer;
        }

        .modal-actions .cancel {
            background: #f3f4f6;
            color: #1f2937;
        }

        .modal-actions .confirm {
            background: #ef4444;
            color: #fff;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #6b7280;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 12px;
            opacity: 0.3;
        }
    </style>
</head>
<body>
    <header>
        <h1>Member Management</h1>
        <a href="index.php" class="nav-back"><i class="fas fa-arrow-left"></i> Back to Home</a>
    </header>

    <main>
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="stats">
            <div class="stat-card">
                <h2>Total Members</h2>
                <p><?php echo $totalRows; ?></p>
            </div>
        </div>

        <div class="search-bar">
            <form method="get" style="display: flex; gap: 12px; width: 100%;">
                <input type="text" name="search" placeholder="Search by name, email, or phone..." value="<?php echo htmlspecialchars($searchTerm); ?>">
                <button type="submit"><i class="fas fa-search"></i> Search</button>
                <?php if ($searchTerm !== ''): ?>
                    <a href="member_management.php" class="btn btn-secondary"><i class="fas fa-times"></i> Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (count($members) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Member Since</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($members as $member): ?>
                        <tr>
                            <td>
                                <div class="member-info">
                                    <div class="member-avatar">
                                        <img src="<?php echo htmlspecialchars($member['ProfilePhotoUrl'] ?: 'asset/image/default_avatar.png'); ?>" alt="Avatar">
                                    </div>
                                    <div>
                                        <strong><?php echo htmlspecialchars(trim($member['FirstName'] . ' ' . $member['LastName']) ?: 'No name'); ?></strong><br>
                                        <span style="font-size: 12px; color: #6b7280;"><?php echo htmlspecialchars($member['RoleName']); ?></span>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($member['Email']); ?></td>
                            <td><?php echo htmlspecialchars($member['PhoneNumber'] ?: 'N/A'); ?></td>
                            <td><?php echo date('M d, Y', strtotime($member['CreatedDate'])); ?></td>
                            <td>
                                <div class="actions">
                                    <a href="member_edit.php?id=<?php echo $member['UserId']; ?>" class="btn btn-primary"><i class="fas fa-edit"></i> Edit</a>
                                    <button class="btn btn-danger" onclick="confirmDelete(<?php echo $member['UserId']; ?>, '<?php echo htmlspecialchars($member['Email']); ?>')"><i class="fas fa-trash"></i> Delete</button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="member_management.php?page=1<?php echo $searchTerm ? '&search=' . urlencode($searchTerm) : ''; ?>"><i class="fas fa-step-backward"></i> First</a>
                        <a href="member_management.php?page=<?php echo $page - 1; ?><?php echo $searchTerm ? '&search=' . urlencode($searchTerm) : ''; ?>"><i class="fas fa-chevron-left"></i> Previous</a>
                    <?php endif; ?>

                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                        <?php if ($i === $page): ?>
                            <span class="active"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="member_management.php?page=<?php echo $i; ?><?php echo $searchTerm ? '&search=' . urlencode($searchTerm) : ''; ?>"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="member_management.php?page=<?php echo $page + 1; ?><?php echo $searchTerm ? '&search=' . urlencode($searchTerm) : ''; ?>">Next <i class="fas fa-chevron-right"></i></a>
                        <a href="member_management.php?page=<?php echo $totalPages; ?><?php echo $searchTerm ? '&search=' . urlencode($searchTerm) : ''; ?>">Last <i class="fas fa-step-forward"></i></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-users"></i>
                <h3>No members found</h3>
                <p><?php echo $searchTerm ? 'Try a different search term.' : 'No members yet.'; ?></p>
            </div>
        <?php endif; ?>
    </main>

    <!-- 删除确认对话框 -->
    <div class="modal" id="deleteModal">
        <div class="modal-box">
            <h3><i class="fas fa-exclamation-circle" style="color: #ef4444;"></i> Confirm Delete</h3>
            <p>Are you sure you want to delete this member? This action cannot be undone.</p>
            <p><strong id="deleteEmail"></strong></p>
            <div class="modal-actions">
                <button class="cancel" onclick="closeDeleteModal()">Cancel</button>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="user_id" id="deleteUserId">
                    <button type="submit" class="confirm">Delete</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function confirmDelete(userId, email) {
            document.getElementById('deleteUserId').value = userId;
            document.getElementById('deleteEmail').textContent = email;
            document.getElementById('deleteModal').classList.add('active');
        }

        function closeDeleteModal() {
            document.getElementById('deleteModal').classList.remove('active');
        }

        document.getElementById('deleteModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeDeleteModal();
            }
        });
    </script>
</body>
</html>
