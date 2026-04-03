<?php
require_once 'config/config.php';

// 管理员凭证
$email = 'ahyeon@gmail.com';
$password = 'ahy5432';

// 生成密码哈希
$passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

echo "Email: " . htmlspecialchars($email) . "<br>";
echo "Password: " . htmlspecialchars($password) . "<br>";
echo "Password Hash: " . htmlspecialchars($passwordHash) . "<br><br>";

try {
    // 首先检查是否已存在该邮箱
    $checkStmt = $pdo->prepare("SELECT UserId FROM Users WHERE Email = :email LIMIT 1");
    $checkStmt->execute([':email' => $email]);
    $existingUser = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if ($existingUser) {
        // 更新现有账户
        echo "用户已存在，更新密码...<br>";
        $updateStmt = $pdo->prepare("UPDATE Users SET PasswordHash = :hash WHERE Email = :email");
        $updateStmt->execute([
            ':hash' => $passwordHash,
            ':email' => $email
        ]);
        echo "✅ 密码已更新！<br>";
    } else {
        // 获取 Admin 角色 ID
        $roleStmt = $pdo->prepare("SELECT RoleId FROM Roles WHERE RoleName = 'Admin' LIMIT 1");
        $roleStmt->execute();
        $roleResult = $roleStmt->fetch(PDO::FETCH_ASSOC);

        if (!$roleResult) {
            echo "❌ 错误：找不到 Admin 角色！<br>";
            exit;
        }

        // 插入新管理员账户
        echo "创建新管理员账户...<br>";
        $insertStmt = $pdo->prepare("
            INSERT INTO Users (UserId, RoleId, Email, PasswordHash, IsActive, CreatedDate)
            VALUES (UUID(), :role_id, :email, :hash, TRUE, NOW())
        ");
        $insertStmt->execute([
            ':role_id' => $roleResult['RoleId'],
            ':email' => $email,
            ':hash' => $passwordHash
        ]);
        echo "✅ 管理员账户创建成功！<br>";
    }

    echo "<br>";
    echo "现在您可以使用以下凭证登录：<br>";
    echo "📧 Email: " . htmlspecialchars($email) . "<br>";
    echo "🔐 Password: " . htmlspecialchars($password) . "<br>";
    echo "<br>";
    echo "👉 <a href='admin/login.php'>返回管理员登录页面</a>";

} catch (Exception $e) {
    echo "❌ 错误：" . htmlspecialchars($e->getMessage()) . "<br>";
}
?>
