<?php
if (file_exists(__DIR__ . '/install.lock')) {
    http_response_code(403);
    die('Already installed.');
}

$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = trim($_POST['token'] ?? '');
    $admin_id = trim($_POST['admin_id'] ?? '');
    $bot_username = trim($_POST['bot_username'] ?? '');
    $base_url = trim($_POST['base_url'] ?? '');

    if (empty($token) || empty($admin_id) || empty($bot_username)) {
        $error = 'لطفاً تمام فیلدهای الزامی را پر کنید.';
    } elseif (!is_numeric($admin_id)) {
        $error = 'آیدی ادمین باید عددی باشد.';
    } else {
        if (empty($base_url)) {
            $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base_url = $proto . '://' . $_SERVER['HTTP_HOST'];
        }
        $base_url = rtrim($base_url, '/');
        $webhook_url = $base_url . '/SasanianEmpire/index.php';

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://api.telegram.org/bot' . $token . '/setWebhook');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, ['url' => $webhook_url]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $resp = curl_exec($ch);
        curl_close($ch);

        $result = json_decode($resp, true);

        if (!$result || !isset($result['ok']) || !$result['ok']) {
            $error = 'خطا در تنظیم وبهوک: ' . ($result['description'] ?? 'نامشخص');
        } else {
            $config = [
                'token' => $token,
                'admin_id' => (int)$admin_id,
                'bot_username' => $bot_username,
                'base_url' => $base_url,
                'webhook_url' => $webhook_url,
                'installed_at' => date('Y-m-d H:i:s'),
            ];

            $settings = [
                'bot_name' => 'SasanianEmpire',
                'welcome_text' => "سلام {name}! 👋\nبه ربات SasanianEmpire خوش آمدید.",
                'card_number' => '',
                'card_owner' => '',
                'min_topup' => 10000,
                'payment_instructions' => "لطفاً مبلغ را به شماره کارت زیر واریز کرده و تصویر رسید را ارسال کنید.",
                'force_join_channels' => [],
                'menu_buttons' => [
                    ['text' => '🛒 خرید کانفیگ'],
                    ['text' => '🎁 کانفیگ تست'],
                    ['text' => '💰 کیف پول'],
                    ['text' => '📋 سفارشات من'],
                    ['text' => '📜 کانفیگ‌های من'],
                    ['text' => '🔗 دعوت دوستان'],
                    ['text' => '📞 پشتیبانی'],
                    ['text' => '👤 حساب کاربری'],
                ],
                'support_text' => 'برای پشتیبانی با ادمین تماس بگیرید.',
                'trial_config_limit' => 1,
                'admin_ids' => [],
                'referral_bonus' => 0,
                'low_stock_threshold' => 3,
            ];

            file_put_contents(__DIR__ . '/config.json', json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            file_put_contents(__DIR__ . '/settings.json', json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            file_put_contents(__DIR__ . '/users.json', json_encode([], JSON_PRETTY_PRINT));
            file_put_contents(__DIR__ . '/orders.json', json_encode([], JSON_PRETTY_PRINT));
            file_put_contents(__DIR__ . '/products.json', json_encode([], JSON_PRETTY_PRINT));
            file_put_contents(__DIR__ . '/discounts.json', json_encode([], JSON_PRETTY_PRINT));
            file_put_contents(__DIR__ . '/install.lock', date('Y-m-d H:i:s'));

            $success = true;
            @unlink(__FILE__);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>نصب SasanianEmpire Bot</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',Tahoma,sans-serif;background:#0d1117;color:#e6edf3;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
.box{background:#161b22;border:1px solid #30363d;border-radius:12px;padding:40px;width:100%;max-width:520px}
h1{font-size:1.6rem;margin-bottom:6px;color:#f0f6fc}
.sub{color:#8b949e;font-size:.9rem;margin-bottom:28px}
.sub a{color:#58a6ff;text-decoration:none}
label{display:block;margin-bottom:6px;font-size:.85rem;color:#8b949e}
input[type=text],input[type=password]{width:100%;padding:10px 14px;background:#0d1117;border:1px solid #30363d;border-radius:8px;color:#e6edf3;font-size:.95rem;margin-bottom:18px;outline:none;direction:ltr}
input:focus{border-color:#58a6ff}
button{width:100%;padding:12px;background:#238636;border:none;border-radius:8px;color:#fff;font-size:1rem;cursor:pointer;font-weight:600}
button:hover{background:#2ea043}
.error{background:#3d1f1f;border:1px solid #f85149;color:#f85149;padding:10px 14px;border-radius:8px;margin-bottom:18px;font-size:.9rem}
.success{background:#1a3628;border:1px solid #3fb950;color:#3fb950;padding:16px;border-radius:8px;text-align:center;font-size:.95rem}
.badge{display:inline-block;background:#1f6feb;color:#fff;font-size:.75rem;padding:3px 10px;border-radius:20px;margin-bottom:20px}
</style>
</head>
<body>
<div class="box">
    <div class="badge">نصب اولیه</div>
    <h1>🏛️ SasanianEmpire Bot</h1>
    <p class="sub">ربات مدیریت VPN و کانفیگ | <a href="https://github.com/yousefkadkhodahiii/SasanianEmpire-bot" target="_blank">GitHub ↗</a></p>

    <?php if ($success): ?>
    <div class="success">
        ✅ نصب با موفقیت انجام شد!<br>
        وبهوک تنظیم گردید.<br><br>
        این صفحه حذف شد. ربات آماده است.
    </div>
    <?php else: ?>
    <?php if ($error): ?><div class="error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="POST">
        <label>توکن ربات تلگرام *</label>
        <input type="text" name="token" placeholder="123456:ABC-DEF..." value="<?= htmlspecialchars($_POST['token'] ?? '') ?>">
        <label>آیدی عددی ادمین *</label>
        <input type="text" name="admin_id" placeholder="123456789" value="<?= htmlspecialchars($_POST['admin_id'] ?? '') ?>">
        <label>یوزرنیم ربات *</label>
        <input type="text" name="bot_username" placeholder="MyBot" value="<?= htmlspecialchars($_POST['bot_username'] ?? '') ?>">
        <label>آدرس دامنه (اختیاری - اگر خالی باشد خودکار تشخیص داده می‌شود)</label>
        <input type="text" name="base_url" placeholder="https://example.com" value="<?= htmlspecialchars($_POST['base_url'] ?? '') ?>">
        <button type="submit">🚀 نصب و راه‌اندازی</button>
    </form>
    <?php endif; ?>
</div>
</body>
</html>
