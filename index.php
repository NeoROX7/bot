<?php
if (!file_exists(__DIR__ . '/install.lock')) {
    die('Not installed.');
}
require_once __DIR__ . '/functions.php';

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) exit;

$message = $input['message'] ?? $input['callback_query']['message'] ?? null;
$callback = $input['callback_query'] ?? null;
$is_callback = (bool)$callback;

if ($is_callback) {
    $chat_id = $callback['message']['chat']['id'];
    $user_id = $callback['from']['id'];
    $cb_data = $callback['data'];
    $username = $callback['from']['username'] ?? '';
    $first_name = $callback['from']['first_name'] ?? '';
    tgApi('answerCallbackQuery', ['callback_query_id' => $callback['id']]);
} else {
    if (!$message) exit;
    $chat_id = $message['chat']['id'];
    $user_id = $message['from']['id'];
    $username = $message['from']['username'] ?? '';
    $first_name = $message['from']['first_name'] ?? '';
    $text = $message['text'] ?? '';
    $photo = $message['photo'] ?? null;
    $document = $message['document'] ?? null;
}

if (!checkRateLimit($user_id)) exit;

// Referral payload: /start ref_123456
$ref = null;
if (!$is_callback && str_starts_with(trim($text ?? ''), '/start ref_')) {
    $ref = (int)substr(trim($text), 11);
}

$user = registerUser($user_id, $username, $first_name, $ref);

if (($user['status'] ?? '') === 'banned' && !isAdmin($user_id)) {
    sendMessage($chat_id, '⛔ حساب شما مسدود شده است.');
    exit;
}

if ($is_callback) {
    handleCallback($chat_id, $user_id, $cb_data, $user);
    exit;
}

$state = getState($user_id);

if ($state && !str_starts_with($text ?? '', '/')) {
    handleState($chat_id, $user_id, $text ?? '', $photo ?? null, $user, $state);
    exit;
}

if (str_starts_with(trim($text ?? ''), '/start')) {
    clearState($user_id);
    if (!checkForceJoin($user_id)) {
        sendMessage($chat_id, "⚠️ برای استفاده از ربات ابتدا باید در کانال‌های زیر عضو شوید:", forceJoinKeyboard());
        exit;
    }
    $welcome = str_replace('{name}', $first_name, settings('welcome_text'));
    sendMessage($chat_id, $welcome, mainKeyboard($user_id));
    exit;
}

if (isAdmin($user_id) && (($text ?? '') === '/admin' || ($text ?? '') === '🏛 پنل مدیریت')) {
    clearState($user_id);
    sendMessage($chat_id, '🏛️ پنل مدیریت SasanianEmpire', adminKeyboard());
    exit;
}

if (!checkForceJoin($user_id)) {
    sendMessage($chat_id, "⚠️ ابتدا در کانال‌های اجباری عضو شوید:", forceJoinKeyboard());
    exit;
}

handleMenu($chat_id, $user_id, $text ?? '', $user);

function handleMenu($chat_id, $user_id, $text, $user) {
    $admin_mode = isAdmin($user_id);

    $admin_texts = [
        '👥 مدیریت کاربران', '📦 مدیریت محصولات', '💳 تنظیم پرداخت',
        '✅ تایید پرداخت‌ها', '📢 کانال‌های اجباری', '🛠 مدیریت ادمین‌ها',
        '🏷 کدهای تخفیف', '📊 آمار', '✏️ ویرایش متون',
        '📣 پیام همگانی', '💾 پشتیبان‌گیری', '🔙 خروج از پنل ادمین',
    ];

    if ($admin_mode && in_array($text, $admin_texts)) {
        handleAdminMenu($chat_id, $user_id, $text, $user);
        return;
    }

    switch ($text) {
        case '🛒 خرید کانفیگ':
            showProducts($chat_id, $user_id);
            break;
        case '🎁 کانفیگ تست':
        case '🎁 کانفیگ رایگان': // backward compatible label
            handleTrial($chat_id, $user_id, $user);
            break;
        case '💰 کیف پول':
            $bal = formatBalance($user['balance'] ?? 0);
            $card = settings('card_number') ? "\n\n💳 شماره کارت:\n<code>" . settings('card_number') . "</code>\n👤 به نام: " . settings('card_owner') : '';
            $instr = settings('payment_instructions') ?? '';
            $min = (int)(settings('min_topup') ?? 0);
            $min_note = $min > 0 ? "\n\n(حداقل مبلغ شارژ: " . formatBalance($min) . ")" : '';
            sendMessage($chat_id, "💰 موجودی کیف پول: <b>$bal</b>\n\n$instr$card$min_note\n\nمبلغ دلخواه را وارد کنید یا از دکمه‌های زیر استفاده کنید:", [
                'keyboard' => [
                    [['text' => '۵۰,۰۰۰ تومان'], ['text' => '۱۰۰,۰۰۰ تومان']],
                    [['text' => '۲۰۰,۰۰۰ تومان'], ['text' => '۵۰۰,۰۰۰ تومان']],
                    [['text' => '🔙 بازگشت']],
                ],
                'resize_keyboard' => true,
            ]);
            setState($user_id, 'awaiting_receipt', ['type' => 'topup']);
            break;
        case '📋 سفارشات من':
            showUserOrders($chat_id, $user_id);
            break;
        case '📜 کانفیگ‌های من':
            showPurchasedConfigs($chat_id, $user_id, $user);
            break;
        case '🔗 دعوت دوستان':
            showReferral($chat_id, $user_id, $user);
            break;
        case '📞 پشتیبانی':
            sendMessage($chat_id, settings('support_text') ?? 'پشتیبانی', mainKeyboard($user_id));
            break;
        case '👤 حساب کاربری':
            $info = "👤 <b>حساب کاربری</b>\n\n";
            $info .= "🆔 آیدی: <code>$user_id</code>\n";
            $info .= "👤 نام: " . ($user['first_name'] ?? '') . "\n";
            $info .= "💰 موجودی: " . formatBalance($user['balance'] ?? 0) . "\n";
            $info .= "👥 تعداد دعوت‌شده‌ها: " . ($user['referral_count'] ?? 0) . "\n";
            $info .= "📅 تاریخ عضویت: " . ($user['joined_at'] ?? '');
            sendMessage($chat_id, $info, mainKeyboard($user_id));
            break;
        case '✅ عضو شدم':
            if (checkForceJoin($user_id)) {
                $welcome = str_replace('{name}', $user['first_name'] ?? '', settings('welcome_text'));
                sendMessage($chat_id, $welcome, mainKeyboard($user_id));
            } else {
                sendMessage($chat_id, '❌ هنوز در همه کانال‌ها عضو نشده‌اید.', forceJoinKeyboard());
            }
            break;
        default:
            sendMessage($chat_id, 'لطفاً از منوی زیر انتخاب کنید:', mainKeyboard($user_id));
    }
}

function showProducts($chat_id, $user_id) {
    $prods = products();
    if (empty($prods)) {
        sendMessage($chat_id, '📭 در حال حاضر محصولی موجود نیست.', mainKeyboard($user_id));
        return;
    }
    $keyboard = [];
    foreach ($prods as $pid => $p) {
        if (!($p['active'] ?? true) || ($p['is_trial'] ?? false)) continue;
        $stock = count($p['configs'] ?? []);
        $label = $p['name'] . ' - ' . formatBalance($p['price'] ?? 0);
        if (($p['delivery_type'] ?? 'stock') !== 'manual' && $stock <= 0) {
            $label .= ' (ناموجود)';
        }
        $keyboard[] = [['text' => $label]];
    }
    $keyboard[] = [['text' => '🔙 بازگشت']];
    sendMessage($chat_id, '🛒 محصولات موجود را انتخاب کنید:', ['keyboard' => $keyboard, 'resize_keyboard' => true]);
    setState($user_id, 'selecting_product');
}

function handleTrial($chat_id, $user_id, $user) {
    if ($user['trial_used'] ?? false) {
        sendMessage($chat_id, '❌ شما قبلاً از کانفیگ تست استفاده کرده‌اید. هر کاربر فقط یک‌بار می‌تواند کانفیگ تست دریافت کند.', mainKeyboard($user_id));
        return;
    }
    $prods = products();
    $trial_pid = null;
    $trial_product = null;
    foreach ($prods as $pid => $p) {
        if ($p['is_trial'] ?? false) {
            $trial_pid = $pid;
            $trial_product = $p;
            break;
        }
    }
    if (!$trial_product) {
        sendMessage($chat_id, '❌ کانفیگ تستی در حال حاضر موجود نیست.', mainKeyboard($user_id));
        return;
    }
    if (count($trial_product['configs'] ?? []) <= 0) {
        sendMessage($chat_id, '❌ موجودی کانفیگ تست تمام شده است. بعداً دوباره تلاش کنید.', mainKeyboard($user_id));
        return;
    }
    $users_data = users();
    $users_data[$user_id]['trial_used'] = true;
    saveUsers($users_data);
    $oid = addOrder([
        'user_id' => $user_id,
        'product' => $trial_product,
        'amount' => 0,
        'status' => 'paid',
        'type' => 'trial',
    ]);
    sendMessage($chat_id, '🎁 کانفیگ تست شما:', mainKeyboard($user_id));
    deliverConfig($user_id, $trial_product, $trial_pid, $oid);
}

function showUserOrders($chat_id, $user_id) {
    $all = orders();
    $mine = array_filter($all, fn($o) => $o['user_id'] == $user_id);
    if (empty($mine)) {
        sendMessage($chat_id, '📭 سفارشی ندارید.', mainKeyboard($user_id));
        return;
    }
    $msg = "📋 <b>سفارشات شما:</b>\n\n";
    foreach (array_slice(array_reverse($mine), 0, 10) as $o) {
        $status_map = ['pending' => '⏳ در انتظار', 'paid' => '✅ پرداخت شده', 'rejected' => '❌ رد شده'];
        $msg .= "🆔 " . $o['id'] . "\n";
        $msg .= "📦 " . ($o['product']['name'] ?? 'شارژ کیف پول') . "\n";
        $msg .= "💰 " . formatBalance($o['amount'] ?? 0) . "\n";
        $msg .= "📌 وضعیت: " . ($status_map[$o['status']] ?? $o['status']) . "\n";
        $msg .= "📅 " . $o['created_at'] . "\n\n";
    }
    sendMessage($chat_id, $msg, mainKeyboard($user_id));
}

function showPurchasedConfigs($chat_id, $user_id, $user) {
    $list = $user['purchased_configs'] ?? [];
    if (empty($list)) {
        sendMessage($chat_id, '📭 شما تا کنون کانفیگی خریداری نکرده‌اید.', mainKeyboard($user_id));
        return;
    }
    $msg = "📜 <b>کانفیگ‌های خریداری‌شده شما:</b>\n\n";
    foreach (array_slice(array_reverse($list), 0, 10) as $c) {
        $msg .= "📦 " . ($c['product'] ?? '') . " | 📅 " . ($c['date'] ?? '') . "\n";
        $msg .= "<code>" . htmlspecialchars($c['config'] ?? '') . "</code>\n\n";
    }
    sendMessage($chat_id, $msg, mainKeyboard($user_id));
}

function showReferral($chat_id, $user_id, $user) {
    $bot_username = cfg()['bot_username'] ?? '';
    $link = $bot_username ? "https://t.me/$bot_username?start=ref_$user_id" : "(نام کاربری ربات تنظیم نشده است)";
    $bonus = (int)(settings('referral_bonus') ?? 0);
    $msg = "🔗 <b>دعوت دوستان</b>\n\n";
    $msg .= "لینک اختصاصی شما:\n<code>$link</code>\n\n";
    if ($bonus > 0) {
        $msg .= "🎁 با هر دعوت موفق " . formatBalance($bonus) . " به کیف پول شما اضافه می‌شود.\n\n";
    }
    $msg .= "👥 تعداد دعوت‌شده‌ها: " . ($user['referral_count'] ?? 0) . "\n";
    $msg .= "💰 مجموع پاداش دریافتی: " . formatBalance($user['referral_earned'] ?? 0);
    sendMessage($chat_id, $msg, mainKeyboard($user_id));
}

function persianToInt($text) {
    $map = ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9'];
    $text = strtr($text, $map);
    return (int)preg_replace('/[^0-9]/', '', $text);
}

function handleState($chat_id, $user_id, $text, $photo, $user, $state) {
    $state_data = getStateData($user_id);

    if ($state === 'selecting_product') {
        $prods = products();
        $found = null;
        $pid = null;
        foreach ($prods as $id => $p) {
            if (($p['is_trial'] ?? false)) continue;
            if (strpos($text, $p['name']) !== false) {
                $found = $p;
                $pid = $id;
                break;
            }
        }
        if ($text === '🔙 بازگشت') {
            clearState($user_id);
            sendMessage($chat_id, 'بازگشت به منو', mainKeyboard($user_id));
            return;
        }
        if (!$found) {
            sendMessage($chat_id, '❌ محصول یافت نشد.');
            return;
        }
        if (($found['delivery_type'] ?? 'stock') !== 'manual' && count($found['configs'] ?? []) <= 0) {
            sendMessage($chat_id, '❌ موجودی این محصول در مخزن تمام شده است.', mainKeyboard($user_id));
            clearState($user_id);
            return;
        }
        $price = $found['price'] ?? 0;
        $bal = $user['balance'] ?? 0;
        $msg = "📦 <b>" . $found['name'] . "</b>\n\n";
        $msg .= "💰 قیمت: " . formatBalance($price) . "\n";
        $msg .= "📝 " . ($found['description'] ?? '') . "\n\n";
        $msg .= "اگر کد تخفیف دارید اکنون وارد کنید، در غیر این صورت روی «✅ تأیید خرید» بزنید.";
        $kb = ['keyboard' => [[['text' => '✅ تأیید خرید'], ['text' => '🏷 دارم کد تخفیف']], [['text' => '❌ انصراف']]], 'resize_keyboard' => true];
        sendMessage($chat_id, $msg, $kb);
        setState($user_id, 'confirm_purchase', ['pid' => $pid, 'final_price' => $price]);
        return;
    }

    if ($state === 'confirm_purchase') {
        if ($text === '🏷 دارم کد تخفیف') {
            sendMessage($chat_id, '🏷 کد تخفیف را وارد کنید:');
            setState($user_id, 'awaiting_discount_code', $state_data);
            return;
        }
        if ($text === '✅ تأیید خرید') {
            finalizePurchase($chat_id, $user_id, $state_data);
        } else {
            clearState($user_id);
            sendMessage($chat_id, '❌ خرید لغو شد.', mainKeyboard($user_id));
        }
        return;
    }

    if ($state === 'awaiting_discount_code') {
        $prods = products();
        $pid = $state_data['pid'];
        $product = $prods[$pid] ?? null;
        if (!$product) {
            clearState($user_id);
            sendMessage($chat_id, '❌ محصول یافت نشد.', mainKeyboard($user_id));
            return;
        }
        $result = applyDiscountCode($text, $product['price'] ?? 0);
        if (!$result['ok']) {
            sendMessage($chat_id, $result['msg']);
            return;
        }
        $state_data['final_price'] = $result['price'];
        $state_data['discount_code'] = $result['code'];
        $kb = ['keyboard' => [[['text' => '✅ تأیید خرید']], [['text' => '❌ انصراف']]], 'resize_keyboard' => true];
        sendMessage($chat_id, "✅ کد تخفیف اعمال شد.\n💰 قیمت نهایی: " . formatBalance($result['price']), $kb);
        setState($user_id, 'confirm_purchase', $state_data);
        return;
    }

    if ($state === 'awaiting_receipt') {
        if ($text === '🔙 بازگشت') {
            clearState($user_id);
            sendMessage($chat_id, 'بازگشت به منو', mainKeyboard($user_id));
            return;
        }
        $quick_amounts = ['۵۰,۰۰۰ تومان' => 50000, '۱۰۰,۰۰۰ تومان' => 100000, '۲۰۰,۰۰۰ تومان' => 200000, '۵۰۰,۰۰۰ تومان' => 500000];
        if ($photo) {
            $file_id = end($photo)['file_id'];
            $amount = $state_data['amount'] ?? 0;
            $type = $state_data['type'] ?? 'topup';
            $oid = addOrder([
                'user_id' => $user_id,
                'type' => $type,
                'amount' => $amount,
                'receipt_file_id' => $file_id,
                'status' => 'pending',
                'first_name' => $user['first_name'] ?? '',
                'username' => $user['username'] ?? '',
            ]);
            clearState($user_id);
            sendPhotoToAdmins($file_id, "💳 رسید پرداخت جدید\n\n🆔 سفارش: $oid\n👤 کاربر: " . ($user['first_name'] ?? '') . " (ID: $user_id)\n💰 مبلغ اعلام شده: " . formatBalance($amount), $oid);
            sendMessage($chat_id, '✅ رسید شما دریافت شد و در انتظار تأیید ادمین است.', mainKeyboard($user_id));
        } elseif (isset($quick_amounts[$text])) {
            $amount = $quick_amounts[$text];
            setState($user_id, 'awaiting_receipt', ['type' => $state_data['type'] ?? 'topup', 'amount' => $amount]);
            sendMessage($chat_id, "💰 مبلغ: " . formatBalance($amount) . "\n\nاکنون تصویر رسید پرداخت را ارسال کنید:");
        } elseif ($text && persianToInt($text) > 0) {
            $amount = persianToInt($text);
            $min = (int)(settings('min_topup') ?? 0);
            if ($min > 0 && $amount < $min) {
                sendMessage($chat_id, "❌ حداقل مبلغ شارژ " . formatBalance($min) . " است. مبلغ دیگری وارد کنید:");
                return;
            }
            setState($user_id, 'awaiting_receipt', ['type' => $state_data['type'] ?? 'topup', 'amount' => $amount]);
            sendMessage($chat_id, "💰 مبلغ: " . formatBalance($amount) . "\n\nاکنون تصویر رسید را ارسال کنید:");
        } else {
            sendMessage($chat_id, '📸 لطفاً تصویر رسید پرداخت را ارسال کنید یا مبلغ واریز را به تومان وارد کنید:');
        }
        return;
    }

    if ($state && str_starts_with($state, 'admin_')) {
        handleAdminState($chat_id, $user_id, $text, $photo, $user, $state, $state_data);
        return;
    }

    clearState($user_id);
    handleMenu($chat_id, $user_id, $text, $user);
}

function finalizePurchase($chat_id, $user_id, $state_data) {
    $pid = $state_data['pid'];
    $prods = products();
    $product = $prods[$pid] ?? null;
    if (!$product) {
        clearState($user_id);
        sendMessage($chat_id, '❌ محصول یافت نشد.', mainKeyboard($user_id));
        return;
    }
    if (($product['delivery_type'] ?? 'stock') !== 'manual' && count($product['configs'] ?? []) <= 0) {
        clearState($user_id);
        sendMessage($chat_id, '❌ موجودی این محصول تمام شده. خرید لغو شد.', mainKeyboard($user_id));
        return;
    }
    $price = $state_data['final_price'] ?? ($product['price'] ?? 0);
    $users_data = users();
    if (($users_data[$user_id]['balance'] ?? 0) < $price) {
        clearState($user_id);
        sendMessage($chat_id, '❌ موجودی ناکافی.', mainKeyboard($user_id));
        return;
    }
    // Deduct balance from the user's wallet
    $users_data[$user_id]['balance'] -= $price;
    saveUsers($users_data);

    if (!empty($state_data['discount_code'])) {
        consumeDiscountCode($state_data['discount_code']);
    }

    // Record order, then deliver+record the exact config sold (removed from stock so it can't be sold again)
    $oid = addOrder(['user_id' => $user_id, 'product' => $product, 'amount' => $price, 'status' => 'paid', 'type' => 'purchase']);
    clearState($user_id);
    sendMessage($chat_id, '✅ خرید موفق! در حال ارسال کانفیگ...', mainKeyboard($user_id));
    deliverConfig($user_id, $product, $pid, $oid);

    // Referral bonus on referred user's first purchase
    $u = getUser($user_id);
    if (!empty($u['referred_by']) && empty($u['first_purchase_rewarded'])) {
        $users_data = users();
        $users_data[$user_id]['first_purchase_rewarded'] = true;
        saveUsers($users_data);
    }
}

function sendPhotoToAdmins($file_id, $caption, $oid) {
    $ids = [(int)cfg()['admin_id']];
    foreach ((settings('admin_ids') ?? []) as $a) $ids[] = (int)$a;
    $ids = array_unique($ids);
    foreach ($ids as $id) {
        if (!$id) continue;
        sendPhoto($id, $file_id, $caption, [
            'inline_keyboard' => [
                [['text' => '✅ تأیید', 'callback_data' => 'approve_' . $oid], ['text' => '❌ رد', 'callback_data' => 'reject_' . $oid]]
            ]
        ]);
    }
}

function handleCallback($chat_id, $user_id, $cb_data, $user) {
    if (str_starts_with($cb_data, 'approve_')) {
        if (!isAdmin($user_id)) return;
        $oid = substr($cb_data, 8);
        $orders_data = orders();
        if (!isset($orders_data[$oid])) return;
        if (($orders_data[$oid]['status'] ?? '') !== 'pending') {
            sendMessage($chat_id, "ℹ️ این سفارش قبلاً پردازش شده است.");
            return;
        }
        $order = $orders_data[$oid];
        $orders_data[$oid]['status'] = 'paid';
        $orders_data[$oid]['approved_at'] = date('Y-m-d H:i:s');
        saveOrders($orders_data);
        $u_id = $order['user_id'];
        $amount = $order['amount'] ?? 0;
        $users_data = users();
        if (isset($users_data[$u_id])) {
            $users_data[$u_id]['balance'] = ($users_data[$u_id]['balance'] ?? 0) + $amount;
            saveUsers($users_data);
        }
        sendMessage($chat_id, "✅ سفارش $oid تأیید شد.\n💰 " . formatBalance($amount) . " به کیف پول کاربر اضافه شد.");
        sendMessage($u_id, "✅ پرداخت شما تأیید شد!\n💰 " . formatBalance($amount) . " به کیف پول شما افزوده شد.");
        return;
    }

    if (str_starts_with($cb_data, 'reject_')) {
        if (!isAdmin($user_id)) return;
        $oid = substr($cb_data, 7);
        $orders_data = orders();
        if (!isset($orders_data[$oid])) return;
        if (($orders_data[$oid]['status'] ?? '') !== 'pending') {
            sendMessage($chat_id, "ℹ️ این سفارش قبلاً پردازش شده است.");
            return;
        }
        $u_id = $orders_data[$oid]['user_id'];
        $orders_data[$oid]['status'] = 'rejected';
        saveOrders($orders_data);
        sendMessage($chat_id, "❌ سفارش $oid رد شد.");
        sendMessage($u_id, "❌ پرداخت شما تأیید نشد. لطفاً با پشتیبانی تماس بگیرید.");
        return;
    }
}

function handleAdminMenu($chat_id, $user_id, $text, $user) {
    require_once __DIR__ . '/admin.php';
    processAdminMenu($chat_id, $user_id, $text);
}

function handleAdminState($chat_id, $user_id, $text, $photo, $user, $state, $state_data) {
    require_once __DIR__ . '/admin.php';
    processAdminState($chat_id, $user_id, $text, $photo, $state, $state_data);
}
