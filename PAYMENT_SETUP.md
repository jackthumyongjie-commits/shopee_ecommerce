# 支付系统安装说明 (Payment System Setup)

## 概述 (Overview)
已实现两种支付方式：
- **货到付款 (COD)**: 订单确认后不需支付
- **网上支付 (Online)**: 支持信用卡/借记卡支付

## 数据库更新 (Database Migration)

### 方式1：使用迁移脚本 (推荐现有数据库)
如果您已有现有数据库，运行以下脚本：
```sql
-- 在phpmyadmin中执行或通过MySQL客户端运行
ALTER TABLE Orders ADD COLUMN PaymentMethod VARCHAR(50) DEFAULT 'COD' AFTER OrderStatus;
ALTER TABLE Orders ADD COLUMN ShippingMethod VARCHAR(50) DEFAULT 'standard' AFTER PaymentMethod;
ALTER TABLE Orders ADD COLUMN ShippingExtra DECIMAL(10, 2) DEFAULT 0 AFTER ShippingMethod;
ALTER TABLE Orders ADD COLUMN DiscountAmount DECIMAL(10, 2) DEFAULT 0 AFTER ShippingExtra;
```

或直接运行提供的migrate_orders_table.sql文件。

### 方式2：重新创建数据库 (新安装)
使用更新的database.sql重新创建数据库。

## 文件清单 (Files Created)

1. **checkout.php** (已更新)
   - 添加支付方式选择UI（货到付款 vs 网上支付）
   - 集成地址、送货方式、优惠券等完整流程

2. **payment.php** (新建)
   - 处理货到付款订单创建
   - 处理网上支付表单提交
   - 创建Orders和OrderItems数据库记录

3. **order_confirmation.php** (新建)
   - 显示订单确认界面
   - 展示订单详情、配送地址、预计送达日期

4. **database.sql** (已更新)
   - Orders表添加新字段：PaymentMethod、ShippingMethod、ShippingExtra、DiscountAmount

5. **migrate_orders_table.sql** (新建)
   - 迁移脚本（针对现有数据库）

## 支付流程 (Payment Flow)

```
结账页面 (checkout.php)
    ↓
选择支付方式 (货到付款 或 网上支付)
    ↓
支付处理页面 (payment.php)
    ├─ 货到付款 → 直接创建订单 (OrderStatus: Pending)
    └─ 网上支付 → 填入卡片信息 → 创建订单 (OrderStatus: Processing)
    ↓
订单确认页面 (order_confirmation.php)
    ↓
用户档案 (userProfile.php) - 查看订单历史
```

## 测试步骤 (Testing Steps)

### 1. 货到付款测试
- 添加产品到购物车
- 前往结账页面
- 选择"货到付款"
- 填入配送地址、选择送货方式、输入优惠券（可选）
- 点"Proceed to Payment"
- 在支付页面确认订单
- 验证：应重定向到order_confirmation.php并显示"Pending"状态

### 2. 网上支付测试
- 重复步骤1-5
- 在支付页面选"Online Payment"
- 输入卡片信息（测试数据）：
  - 卡号：任意16位数字（如1234567890123456）
  - 到期日期：任意未来日期（如12/28）
  - CVV：任意3-4位数字（如123）
- 提交表单
- 验证：应重定向到order_confirmation.php并显示"Processing"状态

## 支付方式说明 (Payment Methods)

### 货到付款 (Cash on Delivery)
- **OrderStatus**: "Pending" - 等待店家确认
- **PaymentMethod**: "COD"
- 优势：用户便利，无需预付
- 风险：收款风险

### 网上支付 (Online Payment)
- **OrderStatus**: "Processing" - 支付已处理
- **PaymentMethod**: "Online"
- 优势：安全可靠，自动对账
- 限制：需要支付网关集成（当前为演示版本）

## 生产环境配置 (Production Configuration)

### 集成真实支付网关
在payment.php中的`process_online()`函数中集成：

**选项1：Stripe**
```php
// Require Stripe library
require 'vendor/stripe/stripe-php/init.php';
Stripe\Stripe::setApiKey('sk_live_...');

try {
    $charge = \Stripe\Charge::create([
        'amount' => $totalAmount * 100, // Amount in cents
        'currency' => 'myr',
        'source' => $_POST['stripeToken'],
        'description' => 'Order ' . $orderId
    ]);
    // Payment successful, create order
} catch(\Stripe\Error\Card $e) {
    // Card was declined
}
```

**选项2：PayPal**
```php
// Use PayPal SDK
require 'vendor/autoload.php';

$apiContext = new \PayPal\Rest\ApiContext(
    new \PayPal\Auth\OAuthTokenCredential(CLIENT_ID, CLIENT_SECRET)
);

// Create payment, redirect to PayPal, handle return
```

**选项3：本地支付网关（FPX, etc.）**
根据您使用的支付服务商文档集成。

## 可选功能 (Optional Features)

### 1. 订单邮件通知
```php
$mail->addAddress($userEmail);
$mail->Subject = 'Order Confirmation - ' . $orderId;
$mail->Body = 'Your order has been ' . $orderStatus;
$mail->send();
```

### 2. 库存管理
```php
// When creating OrderItems, update product stock:
UPDATE Products SET StockQuantity = StockQuantity - :quantity 
WHERE ProductId = :product_id
```

### 3. 多币种支持
```php
// Add CurrencyCode column to Orders table
// Support RM, USD, SGD, etc.
```

### 4. 发票生成
```php
// Generate and email PDF invoice
// Use TCPDF or similar library
```

## 调试 (Debugging)

### 检查日志
```php
// 在payment.php中添加日志
error_log('Payment attempt: ' . json_encode($paymentData));
```

### 数据库验证
```sql
-- 检查订单创建
SELECT * FROM Orders WHERE UserId = 'user_id' ORDER BY OrderDate DESC;

-- 检查订单项目
SELECT * FROM OrderItems WHERE OrderId = 'order_id';
```

## 安全建议 (Security Recommendations)

⚠️ **重要**：当前payment.php仅用于演示。生产环境需要：

1. **HTTPS Only** - 所有支付相关页面必须HTTPS
2. **PCI DSS Compliance** - 不要在服务器保存卡片信息
3. **Token-Based Payment** - 使用支付网关的token系统
4. **Rate Limiting** - 防止支付攻击
5. **IP Whitelisting** - 限制国家/IP访问
6. **Payment Verification** - 服务器端验证支付成功回调

```php
// 安全实践示例
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

// Verify CSRF token
if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
    die('CSRF token validation failed');
}

// Never log sensitive data
// error_log('Card: ' . $cardNumber); // ❌ WRONG
error_log('Payment processed for order: ' . $orderId); // ✓ CORRECT
```

## 支持 (Support)

如遇问题，请检查：
1. PHP error log: `/var/log/apache2/error.log`
2. 数据库连接: `config/config.php`
3. 表是否已迁移: 检查Orders表的列

## 相关页面链接

- 首页：index.php
- 购物车：cart.php
- 结账：checkout.php (已更新)
- 支付处理：payment.php (新建)
- 订单确认：order_confirmation.php (新建)
- 用户档案：userProfile.php (应更新以显示订单)
