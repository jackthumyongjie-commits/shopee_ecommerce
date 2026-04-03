<?php
require_once 'config/config.php';

// 只允许管理员访问
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'Admin') {
    header('Location: member_login.php');
    exit;
}

$userId = (int)($_GET['id'] ?? 0);
if ($userId === 0) {
    header('Location: member_management.php');
    exit;
}

$message = '';
$error = '';

// 获取会员信息
$stmt = $pdo->prepare("SELECT u.UserId, u.Email, u.IsActive, p.FirstName, p.LastName, p.PhoneNumber, p.ProfilePhotoUrl
                       FROM Users u
                       LEFT JOIN UserProfile p ON u.UserId = p.UserId
                       WHERE u.UserId = :userId LIMIT 1");
$stmt->execute([':userId' => $userId]);
$member = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$member) {
    header('Location: member_management.php');
    exit;
}

// 处理表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $phoneNumber = trim($_POST['phone'] ?? '');
    $isActive = (int)($_POST['is_active'] ?? 1);

    // 更新 UserProfile
    $profileStmt = $pdo->prepare("SELECT * FROM UserProfile WHERE UserId = :userId LIMIT 1");
    $profileStmt->execute([':userId' => $userId]);
    $profile = $profileStmt->fetch();

    if ($profile) {
        $updateProfile = $pdo->prepare("UPDATE UserProfile SET FirstName = :firstName, LastName = :lastName, PhoneNumber = :phone WHERE UserId = :userId");
        $updateProfile->execute([
            ':firstName' => $firstName,
            ':lastName' => $lastName,
            ':phone' => $phoneNumber,
            ':userId' => $userId,
        ]);
    } else {
        $profileId = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4));
        $insertProfile = $pdo->prepare("INSERT INTO UserProfile (ProfileId, UserId, FirstName, LastName, PhoneNumber, CreateDate) VALUES (?, ?, ?, ?, ?, ?)");
        $insertProfile->execute([
            $profileId,
            $userId,
            $firstName,
            $lastName,
            $phoneNumber,
            date('Y-m-d H:i:s'),
        ]);
    }

    // 更新 Users 表的激活状态
    $updateUser = $pdo->prepare("UPDATE Users SET IsActive = :isActive WHERE UserId = :userId");
    $updateUser->execute([
        ':isActive' => $isActive,
        ':userId' => $userId,
    ]);

    $message = 'Member information updated successfully.';
    
    // 重新加载数据
    $stmt->execute([':userId' => $userId]);
    $member = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Member</title>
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
            max-width: 600px;
            margin: 24px auto;
            padding: 0 20px;
        }

        .card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 4px 6px rgba(15, 23, 42, 0.06);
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

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
        }

        .form-group input[type="text"],
        .form-group input[type="email"],
        .form-group input[type="tel"],
        .form-group select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #ccd0d7;
            border-radius: 8px;
            font-size: 1rem;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 24px;
        }

        .btn {
            padding: 10px 16px;
            border-radius: 8px;
            border: none;
            font-weight: 600;
            cursor: pointer;
            flex: 1;
        }

        .btn-primary {
            background: #2563eb;
            color: #fff;
        }

        .btn-primary:hover {
            background: #1e40af;
        }

        .btn-secondary {
            background: #f3f4f6;
            color: #1f2937;
            border: 1px solid #e5e7eb;
        }

        .btn-secondary:hover {
            background: #e5e7eb;
        }

        .member-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            overflow: hidden;
            background: #e5e7eb;
            margin-bottom: 16px;
        }

        .member-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .info-section {
            margin-bottom: 18px;
            padding-bottom: 18px;
            border-bottom: 1px solid #e5e7eb;
        }

        .info-section:last-child {
            border-bottom: none;
        }

        .info-label {
            font-size: 13px;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 4px;
        }

        .info-value {
            font-weight: 600;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .checkbox-group input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-active {
            background: #dcfce7;
            color: #166534;
        }

        .badge-inactive {
            background: #fee2e2;
            color: #991b1b;
        }
    </style>
</head>
<body>
    <header>
        <h1>Edit Member</h1>
        <a href="member_management.php" class="nav-back"><i class="fas fa-arrow-left"></i> Back to List</a>
    </header>

    <main>
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="member-avatar">
                <img src="<?php echo htmlspecialchars($member['ProfilePhotoUrl'] ?: 'asset/image/default_avatar.png'); ?>" alt="Avatar">
            </div>

            <div class="info-section">
                <div class="info-label">Email</div>
                <div class="info-value"><?php echo htmlspecialchars($member['Email']); ?></div>
            </div>

            <div class="info-section">
                <div class="info-label">Status</div>
                <div class="info-value">
                    <?php if ($member['IsActive']): ?>
                        <span class="badge badge-active">Active</span>
                    <?php else: ?>
                        <span class="badge badge-inactive">Inactive</span>
                    <?php endif; ?>
                </div>
            </div>

            <form method="POST">
                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input type="text" id="first_name" name="first_name" value="<?php echo htmlspecialchars($member['FirstName'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="last_name">Last Name</label>
                    <input type="text" id="last_name" name="last_name" value="<?php echo htmlspecialchars($member['LastName'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="phone">Phone Number</label>
                    <input type="tel" id="phone" name="phone" value="<?php echo htmlspecialchars($member['PhoneNumber'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label class="checkbox-group">
                        <input type="checkbox" name="is_active" value="1" <?php echo $member['IsActive'] ? 'checked' : ''; ?>>
                        <span>Active account</span>
                    </label>
                </div>

                <div class="form-actions">
                    <a href="member_management.php" class="btn btn-secondary">Cancel</a>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </main>
</body>
</html>
