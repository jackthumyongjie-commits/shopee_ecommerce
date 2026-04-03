<?php
require_once 'config/config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: member_login.php');
    exit;
}

$userEmail = $_SESSION['user_email'] ?? '';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $strongPasswordPattern = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}$/';

    if ($newPassword !== $confirmPassword) {
        $error = 'New passwords do not match.';
    } elseif (!preg_match($strongPasswordPattern, $newPassword)) {
        $error = 'Password must be at least 8 characters and include uppercase letters, lowercase letters, numbers, and symbols.';
    } else {
        $stmt = $pdo->prepare('SELECT PasswordHash FROM Users WHERE UserId = :userId LIMIT 1');
        $stmt->execute([':userId' => $_SESSION['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($currentPassword, $user['PasswordHash'])) {
            $error = 'Current password is incorrect.';
        } else {
            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $update = $pdo->prepare('UPDATE Users SET PasswordHash = :hash WHERE UserId = :userId');
            $update->execute([':hash' => $newHash, ':userId' => $_SESSION['user_id']]);

            $message = 'Password updated successfully.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BM Commerce || Change Password</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; background: #f1f4f8; }
        .page { display: flex; min-height: 100vh; align-items: center; justify-content: center; padding: 24px; }
        .card { width: 100%; max-width: 420px; background: #fff; border-radius: 14px; box-shadow: 0 12px 28px rgba(0,0,0,0.08); padding: 32px; }
        h2 { margin-top: 0; margin-bottom: 18px; font-size: 1.6rem; }
        label { display: block; margin-bottom: 6px; font-weight: 600; }
        input[type="password"] {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #ccd0d7;
            border-radius: 8px;
            box-sizing: border-box;
            font-size: 1rem;
        }
        button {
            width: 100%;
            padding: 12px 14px;
            border: none;
            border-radius: 8px;
            background: #2563eb;
            color: #fff;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            margin-top: 14px;
        }
        button:hover { background: #1e40af; }
        .actions { margin-top: 18px; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
        .actions a { color: #2563eb; text-decoration: none; font-size: 0.95rem; }
        .actions a:hover { text-decoration: underline; }
        .message { padding: 12px 14px; border-radius: 10px; margin-bottom: 18px; }
        .message.success { background: #ecfdf5; color: #166534; border: 1px solid #a7f3d0; }
        .message.error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    </style>
</head>
<body>
    <div class="page">
        <div class="card">
            <h2>Change Password</h2>
            <p style="margin: 0 0 16px; color: #4b5563; font-size: 0.95rem;">Logged in as <strong><?= htmlspecialchars($userEmail) ?></strong></p>

            <?php if ($message): ?>
                <div class="message success"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="message error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form method="post">
                <div style="margin-bottom: 14px;">
                    <label for="current_password">Current password</label>
                    <input type="password" id="current_password" name="current_password" required>
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="new_password">New password</label>
                    <input type="password" id="new_password" name="new_password" required minlength="8" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}">
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="confirm_password">Confirm new password</label>
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="8" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}">
                </div>

                <button type="submit">Update password</button>
            </form>

            <div class="actions">
                <a href="index.php">Back to profile</a>
                <a href="logout.php">Logout</a>
            </div>
        </div>
    </div>
</body>
</html>
