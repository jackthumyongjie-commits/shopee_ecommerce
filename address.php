<?php
require_once 'config/config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: member_login.php');
    exit;
}

$userEmail = $_SESSION['user_email'] ?? '';

// Load stored address from session (simple persistence for demo)
$address = $_SESSION['user_address'] ?? [
    'line1' => '',
    'line2' => '',
    'city' => '',
    'state' => '',
    'postal' => '',
    'country' => '',
    'email' => '',
];

$message = '';
$error = '';
$addressEmail = $address['email'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $address = [
        'line1' => trim($_POST['line1'] ?? ''),
        'line2' => trim($_POST['line2'] ?? ''),
        'city' => trim($_POST['city'] ?? ''),
        'state' => trim($_POST['state'] ?? ''),
        'postal' => trim($_POST['postal'] ?? ''),
        'country' => trim($_POST['country'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
    ];

    if ($address['line1'] === '' || $address['city'] === '' || $address['country'] === '' || $address['email'] === '') {
        $error = 'Please fill in address line 1, city, country, and email.';
    } elseif (!filter_var($address['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $_SESSION['user_address'] = $address;
        $message = 'Address saved successfully.';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BM Commerce || Address</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; background: #f1f4f8; }
        .page { display: flex; min-height: 100vh; align-items: center; justify-content: center; padding: 24px; }
        .card { width: 100%; max-width: 520px; background: #fff; border-radius: 14px; box-shadow: 0 12px 28px rgba(0,0,0,0.08); padding: 32px; }
        h2 { margin-top: 0; margin-bottom: 10px; font-size: 1.6rem; }
        label { display: block; margin-bottom: 6px; font-weight: 600; }
        input[type="text"], select { width: 100%; padding: 10px 12px; border: 1px solid #ccd0d7; border-radius: 8px; box-sizing: border-box; font-size: 1rem; background: rgba(255,255,255,0.98); }
        button { width: 100%; padding: 12px 14px; border: none; border-radius: 8px; background: #2563eb; color: #fff; font-size: 1rem; font-weight: 600; cursor: pointer; margin-top: 14px; }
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
            <h2>Address</h2>
            <p style="margin: 0 0 16px; color: #4b5563;">Manage your shipping/billing address.</p>

            <?php if ($message): ?>
                <div class="message success"><?php echo htmlspecialchars($message); ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="message error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form method="post">
                <div style="margin-bottom: 14px;">
                    <label for="line1">Address line 1</label>
                    <input type="text" id="line1" name="line1" value="<?= htmlspecialchars($address['line1']) ?>" required>
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="line2">Address line 2 (optional)</label>
                    <input type="text" id="line2" name="line2" value="<?= htmlspecialchars($address['line2']) ?>">
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" value="<?= htmlspecialchars($addressEmail) ?>" placeholder="you@example.com" required>
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="city">City</label>
                    <input type="text" id="city" name="city" value="<?= htmlspecialchars($address['city']) ?>" required>
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="state">State / Province</label>
                    <input type="text" id="state" name="state" value="<?= htmlspecialchars($address['state']) ?>">
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="postal">Postal code</label>
                    <input type="text" id="postal" name="postal" value="<?= htmlspecialchars($address['postal']) ?>">
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="country">Country</label>
                    <select id="country" name="country" required>
                        <option value="">Select your country</option>
                        <option value="US" <?= $address['country'] === 'US' ? 'selected' : '' ?>>United States</option>
                        <option value="CA" <?= $address['country'] === 'CA' ? 'selected' : '' ?>>Canada</option>
                        <option value="MX" <?= $address['country'] === 'MX' ? 'selected' : '' ?>>Mexico</option>
                        <option value="BR" <?= $address['country'] === 'BR' ? 'selected' : '' ?>>Brazil</option>
                        <option value="AR" <?= $address['country'] === 'AR' ? 'selected' : '' ?>>Argentina</option>
                        <option value="GB" <?= $address['country'] === 'GB' ? 'selected' : '' ?>>United Kingdom</option>
                        <option value="FR" <?= $address['country'] === 'FR' ? 'selected' : '' ?>>France</option>
                        <option value="DE" <?= $address['country'] === 'DE' ? 'selected' : '' ?>>Germany</option>
                        <option value="IT" <?= $address['country'] === 'IT' ? 'selected' : '' ?>>Italy</option>
                        <option value="ES" <?= $address['country'] === 'ES' ? 'selected' : '' ?>>Spain</option>
                        <option value="NL" <?= $address['country'] === 'NL' ? 'selected' : '' ?>>Netherlands</option>
                        <option value="SE" <?= $address['country'] === 'SE' ? 'selected' : '' ?>>Sweden</option>
                        <option value="NO" <?= $address['country'] === 'NO' ? 'selected' : '' ?>>Norway</option>
                        <option value="DK" <?= $address['country'] === 'DK' ? 'selected' : '' ?>>Denmark</option>
                        <option value="FI" <?= $address['country'] === 'FI' ? 'selected' : '' ?>>Finland</option>
                        <option value="RU" <?= $address['country'] === 'RU' ? 'selected' : '' ?>>Russia</option>
                        <option value="IN" <?= $address['country'] === 'IN' ? 'selected' : '' ?>>India</option>
                        <option value="CN" <?= $address['country'] === 'CN' ? 'selected' : '' ?>>China</option>
                        <option value="JP" <?= $address['country'] === 'JP' ? 'selected' : '' ?>>Japan</option>
                        <option value="KR" <?= $address['country'] === 'KR' ? 'selected' : '' ?>>South Korea</option>
                        <option value="SG" <?= $address['country'] === 'SG' ? 'selected' : '' ?>>Singapore</option>
                        <option value="MY" <?= $address['country'] === 'MY' ? 'selected' : '' ?>>Malaysia</option>
                        <option value="TH" <?= $address['country'] === 'TH' ? 'selected' : '' ?>>Thailand</option>
                        <option value="PH" <?= $address['country'] === 'PH' ? 'selected' : '' ?>>Philippines</option>
                        <option value="ID" <?= $address['country'] === 'ID' ? 'selected' : '' ?>>Indonesia</option>
                        <option value="AU" <?= $address['country'] === 'AU' ? 'selected' : '' ?>>Australia</option>
                        <option value="NZ" <?= $address['country'] === 'NZ' ? 'selected' : '' ?>>New Zealand</option>
                        <option value="ZA" <?= $address['country'] === 'ZA' ? 'selected' : '' ?>>South Africa</option>
                        <option value="NG" <?= $address['country'] === 'NG' ? 'selected' : '' ?>>Nigeria</option>
                        <option value="KE" <?= $address['country'] === 'KE' ? 'selected' : '' ?>>Kenya</option>
                        <option value="EG" <?= $address['country'] === 'EG' ? 'selected' : '' ?>>Egypt</option>
                        <option value="SA" <?= $address['country'] === 'SA' ? 'selected' : '' ?>>Saudi Arabia</option>
                        <option value="AE" <?= $address['country'] === 'AE' ? 'selected' : '' ?>>United Arab Emirates</option>
                        <option value="TR" <?= $address['country'] === 'TR' ? 'selected' : '' ?>>Turkey</option>
                        <option value="IL" <?= $address['country'] === 'IL' ? 'selected' : '' ?>>Israel</option>
                        <option value="CH" <?= $address['country'] === 'CH' ? 'selected' : '' ?>>Switzerland</option>
                        <option value="BE" <?= $address['country'] === 'BE' ? 'selected' : '' ?>>Belgium</option>
                        <option value="AT" <?= $address['country'] === 'AT' ? 'selected' : '' ?>>Austria</option>
                        <option value="PL" <?= $address['country'] === 'PL' ? 'selected' : '' ?>>Poland</option>
                        <option value="CZ" <?= $address['country'] === 'CZ' ? 'selected' : '' ?>>Czech Republic</option>
                        <option value="HU" <?= $address['country'] === 'HU' ? 'selected' : '' ?>>Hungary</option>
                        <option value="RO" <?= $address['country'] === 'RO' ? 'selected' : '' ?>>Romania</option>
                        <option value="GR" <?= $address['country'] === 'GR' ? 'selected' : '' ?>>Greece</option>
                        <option value="PT" <?= $address['country'] === 'PT' ? 'selected' : '' ?>>Portugal</option>
                    </select>
                </div>

                <button type="submit">Save address</button>
            </form>

            <div class="actions">
                <a href="index.php">Back to home</a>
                <a href="logout.php">Logout</a>
            </div>
        </div>
    </div>
</body>
</html>
