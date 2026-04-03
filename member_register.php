<?php 

include_once 'config/config.php';

$message = ['type' => '', 'text' => ''];

if($_SERVER['REQUEST_METHOD'] === 'POST'){
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['pass'] ?? '';
    $confirmPassword = $_POST['confirm_pass'] ?? '';
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    // 验证输入
    $strongPasswordPattern = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}$/';

    if(empty($email) || empty($password) || empty($confirmPassword) || empty($firstName) || empty($lastName) || empty($phone)) {
        $message = ['type' => 'danger', 'text' => 'Please fill in all required fields.'];
    } elseif($password !== $confirmPassword) {
        $message = ['type' => 'danger', 'text' => 'Passwords do not match.'];
    } elseif(!preg_match($strongPasswordPattern, $password)) {
        $message = ['type' => 'danger', 'text' => 'Password must be at least 8 characters and include uppercase letters, lowercase letters, numbers, and symbols.'];
    } else {
        $targetDir = "uploads/avatars/";
        $defaultAvatar = "asset/image/default_avatar.png";
        $profilePhotoUrl = $defaultAvatar;

        if(isset($_FILES['avatar']) && $_FILES['avatar']['error']=== UPLOAD_ERR_OK){
            $fileTmpPath = $_FILES['avatar']['tmp_name'];
            $fileName = $_FILES['avatar']['name'];
            $fileSize = $_FILES['avatar']['size'];
            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

            $allowedExt = ['jpg','jpeg','png','gif'];
            if(!in_array($fileExtension, $allowedExt)) {
                $message = ['type' => 'danger', 'text' => 'Invalid file type. Only JPG, PNG, and GIF are allowed.'];
            } elseif($fileSize > 5 * 1024 * 1024) { // 5MB limit
                $message = ['type' => 'danger', 'text' => 'File size must be less than 5MB.'];
            } else {
                $newFileName = vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex(random_bytes(16)),4)) . '.' . $fileExtension;
                $destPath = $targetDir . $newFileName;

                if(!move_uploaded_file($fileTmpPath, $destPath)) {
                    $message = ['type' => 'danger', 'text' => 'Failed to upload avatar.'];
                } else {
                    $profilePhotoUrl = $destPath;
                }
            }
        }

        // 如果没有上传错误，继续注册
        if($message['type'] !== 'danger') {
            try {
                // 检查邮箱是否已存在
                $checkEmail = $pdo->prepare("SELECT UserId FROM Users WHERE Email = :email LIMIT 1");
                $checkEmail->execute([':email' => $email]);
                if($checkEmail->fetch()) {
                    $message = ['type' => 'danger', 'text' => 'Email already registered.'];
                } else {
                    $pdo->beginTransaction();

                    $userId = vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex(random_bytes(16)),4));
                    $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

                    $roleStmt = $pdo->prepare("SELECT RoleId FROM Roles WHERE RoleName = 'Member' LIMIT 1");
                    $roleStmt->execute();
                    $role = $roleStmt->fetchColumn();

                    $insUser = $pdo->prepare("INSERT INTO Users (UserId, RoleId, Email, PasswordHash, CreatedDate) VALUES (?, ?, ?, ?, ?)");
                    $insUser->execute([$userId, $role, $email, $passwordHash, date('Y-m-d H:i:s')]);

                    $profileId = vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split(bin2hex(random_bytes(16)),4));
                    $insProfile = $pdo->prepare("INSERT INTO UserProfile (ProfileId, UserId, FirstName, LastName, PhoneNumber, ProfilePhotoUrl, CreateDate) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $insProfile->execute([$profileId, $userId, $firstName, $lastName, $phone, $profilePhotoUrl, date('Y-m-d H:i:s')]);

                    $pdo->commit();
                    $_SESSION['registration_success'] = true;
                    $_SESSION['success_email'] = $email;
                    header('Location: member_register.php?success=1');
                    exit;
                }
            } catch(Exception $e) {
                $pdo->rollBack();
                $message = ['type' => 'danger', 'text' => 'An error occurred during registration. Please try again.'];
            }
        }
    }
}

// 检查是否从成功注册重定向
$showSuccessModal = isset($_GET['success']) && $_SESSION['registration_success'] ?? false;

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | BM Commerce</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&family=Space+Grotesk:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        body {
            font-family: 'Outfit', sans-serif;
            background:
                radial-gradient(circle at 8% 30%, rgba(15,143,111,.15), transparent 42%),
                radial-gradient(circle at 92% 70%, rgba(39,124,198,.12), transparent 36%),
                linear-gradient(135deg, #f0faf5, #e6f4ff);
            color: #1b2530;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .page-header {
            background: linear-gradient(135deg, #0f8f6f 0%, #0b6f56 100%);
            color: #fff;
            padding: 3rem 0 2rem;
            margin-bottom: 3rem;
        }

        .page-header h1 {
            font-family: 'Space Grotesk', sans-serif;
            font-size: clamp(1.8rem, 4vw, 2.6rem);
            font-weight: 800;
            letter-spacing: -.02em;
            margin-bottom: 0.5rem;
        }

        .page-header p {
            opacity: 0.9;
            max-width: 50ch;
            line-height: 1.6;
        }

        .register-container {
            max-width: 600px;
            margin: 0 auto;
            padding: 0 1rem 3rem;
            flex: 1;
        }

        .register-card {
            background: #fff;
            border: 1px solid #e2ede9;
            border-radius: 18px;
            padding: 2.5rem;
            box-shadow: 0 12px 32px rgba(10, 36, 60, 0.06);
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            display: block;
            font-weight: 600;
            font-size: 14px;
            margin-bottom: 0.6rem;
            color: #1b2530;
            letter-spacing: 0.01em;
        }

        .form-control {
            border: 1px solid #d7ebe4;
            border-radius: 12px;
            padding: 12px 14px;
            font-size: 15px;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .form-control:focus {
            border-color: #0f8f6f;
            box-shadow: 0 0 0 4px rgba(15, 143, 111, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }

        @media (max-width: 600px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }

        .avatar-upload-section {
            padding: 1.5rem;
            background: #f8fbf9;
            border: 2px dashed #d7ebe4;
            border-radius: 12px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .avatar-upload-section:hover {
            background: #eff8f4;
            border-color: #0f8f6f;
        }

        .avatar-upload-section input[type="file"] {
            display: none;
        }

        .avatar-preview {
            width: 120px;
            height: 120px;
            border-radius: 12px;
            object-fit: cover;
            margin: 0 auto 1rem;
            border: 3px solid #0f8f6f;
        }

        .avatar-placeholder {
            font-size: 3rem;
            opacity: 0.3;
            margin-bottom: 0.5rem;
        }

        .password-strength {
            margin-top: 0.5rem;
            display: flex;
            gap: 0.3rem;
            height: 6px;
        }

        .strength-bar {
            flex: 1;
            height: 100%;
            border-radius: 3px;
            background: #e2ede9;
            transition: background 0.3s ease;
        }

        .strength-bar.active {
            background: #e74c3c;
        }

        .strength-bar.active.medium {
            background: #f39c12;
        }

        .strength-bar.active.strong {
            background: #27ae60;
        }

        .strength-text {
            font-size: 12px;
            margin-top: 0.4rem;
            color: #6b7c8d;
        }

        .password-rule-note {
            margin-top: 0.45rem;
            font-size: 12.5px;
            color: #c62828;
            font-weight: 600;
        }

        .btn-register {
            background: linear-gradient(135deg, #0f8f6f, #0b6f56);
            border: none;
            border-radius: 12px;
            color: #fff;
            font-weight: 700;
            padding: 14px 28px;
            font-size: 15px;
            width: 100%;
            transition: transform .15s ease, box-shadow .15s ease;
        }

        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(11, 111, 86, .30);
            color: #fff;
        }

        .btn-register:disabled {
            background: #ccc;
            cursor: not-allowed;
            box-shadow: none;
            transform: none;
        }

        .login-link {
            text-align: center;
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid #e2ede9;
        }

        .login-link p { 
            margin: 0;
            font-size: 14px;
            color: #6b7c8d;
        }

        .login-link a {
            color: #0f8f6f;
            text-decoration: none;
            font-weight: 600;
            transition: color 0.2s ease;
        }

        .login-link a:hover {
            color: #0b6f56;
            text-decoration: underline;
        }

        .alert {
            border: none;
            border-left: 4px solid;
            border-radius: 8px;
            animation: slideIn 0.3s ease;
        }

        .alert-danger {
            background: #fdf4f1;
            border-color: #e74c3c;
            color: #c0392b;
        }

        .alert-success {
            background: #f0f9f5;
            border-color: #27ae60;
            color: #1e8449;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        footer {
            background: #1b2530;
            color: rgba(255, 255, 255, .7);
            font-size: 14px;
            margin-top: auto;
        }

        footer a {
            color: rgba(255, 255, 255, .6);
            text-decoration: none;
        }

        footer a:hover {
            color: #fff;
        }
    </style>
</head>
<body>
<?php include 'layout/nav.php'; ?>

<!-- Header Section -->
<div class="page-header">
    <div class="container">
        <h1>Create Your Account</h1>
        <p>Join our community and start shopping amazing products today.</p>
    </div>
</div>

<!-- Main Register Form -->
<div class="register-container">
    <?php if (!empty($message['text'])): ?>
        <div class="alert alert-<?php echo $message['type']; ?> alert-dismissible fade show" role="alert">
            <i class="fas fa-<?php echo $message['type'] === 'danger' ? 'exclamation-circle' : 'check-circle'; ?> me-2"></i>
            <?php echo htmlspecialchars($message['text']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="register-card">
        <form id="registerForm" action="member_register.php" method="post" enctype="multipart/form-data" novalidate>
            <!-- Account Information -->
            <fieldset class="mb-4">
                <legend style="font-size: 1.1rem; font-weight: 700; margin-bottom: 1.5rem; border: none; padding: 0; color: #0f8f6f;">
                    <i class="fas fa-lock me-2"></i>Account Information
                </legend>

                <div class="form-group">
                    <label for="email" class="form-label">Email Address <span style="color: #e74c3c;">*</span></label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="you@example.com" required>
                    <small class="text-muted">We'll never share your email with anyone.</small>
                </div>

                <div class="form-group">
                    <label for="pass" class="form-label">Password <span style="color: #e74c3c;">*</span></label>
                    <input type="password" id="pass" name="pass" class="form-control" placeholder="Enter a strong password" required minlength="8" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}">
                    <div class="password-strength">
                        <div class="strength-bar"></div>
                        <div class="strength-bar"></div>
                        <div class="strength-bar"></div>
                    </div>
                    <div class="strength-text">Min 8 chars with uppercase, lowercase, number and symbol</div>
                    <div class="password-rule-note">Password must be at least 8 characters and include uppercase letters, lowercase letters, numbers, and symbols.</div>
                </div>

                <div class="form-group">
                    <label for="confirm_pass" class="form-label">Confirm Password <span style="color: #e74c3c;">*</span></label>
                    <input type="password" id="confirm_pass" name="confirm_pass" class="form-control" placeholder="Confirm your password" required minlength="8" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}">
                </div>
            </fieldset>

            <!-- Personal Information -->
            <fieldset class="mb-4">
                <legend style="font-size: 1.1rem; font-weight: 700; margin-bottom: 1.5rem; border: none; padding: 0; color: #0f8f6f;">
                    <i class="fas fa-user me-2"></i>Personal Information
                </legend>

                <div class="form-row">
                    <div class="form-group">
                        <label for="first_name" class="form-label">First Name <span style="color: #e74c3c;">*</span></label>
                        <input type="text" id="first_name" name="first_name" class="form-control" placeholder="John" required>
                    </div>
                    <div class="form-group">
                        <label for="last_name" class="form-label">Last Name <span style="color: #e74c3c;">*</span></label>
                        <input type="text" id="last_name" name="last_name" class="form-control" placeholder="Doe" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="phone" class="form-label">Phone Number <span style="color: #e74c3c;">*</span></label>
                    <input type="tel" id="phone" name="phone" class="form-control" placeholder="+60 123 456 7890" required>
                </div>
            </fieldset>

            <!-- Avatar Upload -->
            <fieldset class="mb-4">
                <legend style="font-size: 1.1rem; font-weight: 700; margin-bottom: 1.5rem; border: none; padding: 0; color: #0f8f6f;">
                    <i class="fas fa-image me-2"></i>Profile Photo (Optional)
                </legend>

                <div id="avatarPreviewContainer">
                    <div class="avatar-upload-section" onclick="document.getElementById('avatar').click();">
                        <div class="avatar-placeholder">📸</div>
                        <p style="margin: 0; font-weight: 600; color: #0f8f6f;">Click to upload avatar</p>
                        <small style="color: #6b7c8d;">JPG, PNG, or GIF (Max 5MB)</small>
                    </div>
                </div>
                <input type="file" id="avatar" name="avatar" accept="image/*">
            </fieldset>

            <!-- Submit -->
            <button type="submit" class="btn-register">
                <i class="fas fa-user-plus me-2"></i>Create Account
            </button>

            <!-- Login Link -->
            <div class="login-link">
                <p>Already have an account? <a href="member_login.php">Sign in here</a></p>
            </div>
        </form>
    </div>
</div>

<!-- Footer -->
<footer class="mt-5 py-5 border-top">
    <div class="container py-3">
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="fw-700 fs-5 mb-2">🛍️ ShopHub</div>
                <p class="small text-muted">Your one-stop shop for quality products.</p>
            </div>
            <div class="col-md-3">
                <h6 class="fw-600 mb-3">Shop</h6>
                <ul class="list-unstyled small">
                    <li><a href="index.php">All Products</a></li>
                    <li><a href="index.php#categories">Categories</a></li>
                </ul>
            </div>
            <div class="col-md-3">
                <h6 class="fw-600 mb-3">Account</h6>
                <ul class="list-unstyled small">
                    <li><a href="member_login.php">Login</a></li>
                    <li><a href="member_register.php">Register</a></li>
                </ul>
            </div>
            <div class="col-md-3">
                <h6 class="fw-600 mb-3">Support</h6>
                <ul class="list-unstyled small">
                    <li><a href="#">Contact Us</a></li>
                    <li><a href="#">Help Center</a></li>
                </ul>
            </div>
        </div>
        <hr class="border-secondary opacity-25">
        <div class="row align-items-center mt-4">
            <div class="col-md-6">
                <p class="small text-muted mb-0">&copy; 2024 ShopHub. All rights reserved.</p>
            </div>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Avatar preview
document.getElementById('avatar').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(event) {
            let container = document.getElementById('avatarPreviewContainer');
            container.innerHTML = `
                <img src="${event.target.result}" class="avatar-preview" alt="Preview">
                <div style="text-align: center; margin-top: 1rem;">
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="document.getElementById('avatar').value=''; location.reload();">
                        <i class="fas fa-trash me-1"></i>Remove
                    </button>
                </div>
            `;
        };
        reader.readAsDataURL(file);
    }
});

// Password strength indicator
document.getElementById('pass').addEventListener('input', function() {
    const password = this.value;
    const bars = document.querySelectorAll('.strength-bar');
    const strengthText = document.querySelector('.strength-text');
    
    let strength = 0;
    
    if (password.length >= 8) strength++;
    if (password.match(/[a-z]/) && password.match(/[A-Z]/)) strength++;
    if (password.match(/[0-9]/)) strength++;
    if (password.match(/[\W_]/)) strength++;
    
    bars.forEach(bar => bar.classList.remove('active', 'medium', 'strong'));
    
    if (strength === 0) {
        strengthText.textContent = 'Very weak';
    } else if (strength <= 2) {
        strengthText.textContent = 'Weak';
        bars[0].classList.add('active');
    } else if (strength === 3) {
        strengthText.textContent = 'Medium';
        bars[0].classList.add('active', 'medium');
        bars[1].classList.add('active', 'medium');
    } else {
        strengthText.textContent = 'Strong';
        bars[0].classList.add('active', 'strong');
        bars[1].classList.add('active', 'strong');
        bars[2].classList.add('active', 'strong');
    }
});

// Form validation
document.getElementById('registerForm').addEventListener('submit', function(e) {
    const password = document.getElementById('pass').value;
    const confirmPassword = document.getElementById('confirm_pass').value;
    const strongPattern = /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}$/;
    
    if (password !== confirmPassword) {
        e.preventDefault();
        alert('Passwords do not match!');
    } else if (!strongPattern.test(password)) {
        e.preventDefault();
        alert('Password must be at least 8 characters and include uppercase letters, lowercase letters, numbers, and symbols.');
    }
});
</script>
</body>
</html>