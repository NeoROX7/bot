<?php
function cfg() {
    static $c = null;
    if ($c === null) $c = json_decode(file_get_contents(__DIR__ . '/config.json'), true);
    return $c;
}

function settings($key = null) {
    static $s = null;
    if ($s === null) $s = json_decode(file_get_contents(__DIR__ . '/settings.json'), true);
    if ($key !== null) return $s[$key] ?? null;
    return $s;
}

function saveSettings($data) {
    file_put_contents(__DIR__ . '/settings.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function users() {
    $f = __DIR__ . '/users.json';
    if (!file_exists($f)) return [];
    return json_decode(file_get_contents($f), true) ?: [];
}

function saveUsers($data) {
    file_put_contents(__DIR__ . '/users.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function getUser($id) {
    $users = users();
    return $users[$id] ?? null;
}

function saveUser($id, $data) {
    $users = users();
    $users[$id] = $data;
    saveUsers($users);
}

function registerUser($id, $username, $first_name, $ref = null) {
    $user = getUser($id);
    if (!$user) {
        $user = [
            'id' => $id,
            'username' => $username,
            'first_name' => $first_name,
            'balance' => 0,
            'status' => 'active',
            'joined_at' => date('Y-m-d H:i:s'),
            'trial_used' => false,
            'state' => null,
            'referred_by' => $ref,
            'referral_count' => 0,
            'referral_earned' => 0,
            'purchased_configs' => [],
        ];
        saveUser($id, $user);

        // Referral bonus to inviter (one-time, only when invitee actually joins)
        if ($ref && $ref != $id) {
            $users_all = users();
            if (isset($users_all[$ref])) {
                $bonus = (int)(settings('referral_bonus') ?? 0);
                $users_all[$ref]['referral_count'] = ($users_all[$ref]['referral_count'] ?? 0) + 1;
                if ($bonus > 0) {
                    $users_all[$ref]['balance'] = ($users_all[$ref]['balance'] ?? 0) + $bonus;
                    $users_all[$ref]['referral_earned'] = ($users_all[$ref]['referral_earned'] ?? 0) + $bonus;
                    saveUsers($users_all);
                    sendMessage($ref, "🎉 یک کاربر جدید با لینک دعوت شما عضو شد!\n💰 " . formatBalance($bonus) . " هدیه به کیف پول شما اضافه شد.");
                } else {
                    saveUsers($users_all);
                }
            }
        }
    }
    return $user;
}

function orders() {
    $f = __DIR__ . '/orders.json';
    if (!file_exists($f)) return [];
    return json_decode(file_get_contents($f), true) ?: [];
}

function saveOrders($data) {
    file_put_contents(__DIR__ . '/orders.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function addOrder($order) {
    $orders = orders();
    $id = 'ORD-' . strtoupper(substr(md5(uniqid()), 0, 8));
    $order['id'] = $id;
    $order['created_at'] = date('Y-m-d H:i:s');
    $orders[$id] = $order;
    saveOrders($orders);
    return $id;
}

function products() {
    $f = __DIR__ . '/products.json';
    if (!file_exists($f)) return [];
    return json_decode(file_get_contents($f), true) ?: [];
}

function saveProducts($data) {
    file_put_contents(__DIR__ . '/products.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

// ----- Discount codes -----
function discounts() {
    $f = __DIR__ . '/discounts.json';
    if (!file_exists($f)) return [];
    return json_decode(file_get_contents($f), true) ?: [];
}

function saveDiscounts($data) {
    file_put_contents(__DIR__ . '/discounts.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function applyDiscountCode($code, $price) {
    $code = trim($code);
    $all = discounts();
    if (!isset($all[$code])) return ['ok' => false, 'msg' => '❌ کد تخفیف نامعتبر است.'];
    $d = $all[$code];
    if (!($d['active'] ?? true)) return ['ok' => false, 'msg' => '❌ این کد تخفیف غیرفعال شده است.'];
    if (($d['max_uses'] ?? 0) > 0 && ($d['used_count'] ?? 0) >= $d['max_uses']) {
        return ['ok' => false, 'msg' => '❌ ظرفیت استفاده از این کد تمام شده است.'];
    }
    $new_price = $price;
    if (($d['type'] ?? 'percent') === 'percent') {
        $new_price = (int)round($price - ($price * ($d['value'] / 100)));
    } else {
        $new_price = max(0, $price - (int)$d['value']);
    }
    return ['ok' => true, 'price' => $new_price, 'code' => $code];
}

function consumeDiscountCode($code) {
    $all = discounts();
    if (isset($all[$code])) {
        $all[$code]['used_count'] = ($all[$code]['used_count'] ?? 0) + 1;
        saveDiscounts($all);
    }
}

// ----- Telegram API -----
function tgApi($method, $params = []) {
    $token = cfg()['token'];
    $url = 'https://api.telegram.org/bot' . $token . '/' . $method;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $r = curl_exec($ch);
    curl_close($ch);
    return json_decode($r, true);
}

function sendMessage($chat_id, $text, $keyboard = null, $parse_mode = 'HTML') {
    $params = [
        'chat_id' => $chat_id,
        'text' => $text,
        'parse_mode' => $parse_mode,
    ];
    if ($keyboard) {
        $params['reply_markup'] = $keyboard;
    }
    return tgApi('sendMessage', $params);
}

function sendPhoto($chat_id, $photo, $caption = '', $keyboard = null) {
    $params = [
        'chat_id' => $chat_id,
        'photo' => $photo,
        'caption' => $caption,
        'parse_mode' => 'HTML',
    ];
    if ($keyboard) $params['reply_markup'] = $keyboard;
    return tgApi('sendPhoto', $params);
}

function sendDocument($chat_id, $path, $caption = '') {
    $token = cfg()['token'];
    $url = 'https://api.telegram.org/bot' . $token . '/sendDocument';
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, [
        'chat_id' => $chat_id,
        'caption' => $caption,
        'document' => new CURLFile($path),
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $r = curl_exec($ch);
    curl_close($ch);
    return json_decode($r, true);
}

function mainKeyboard($user_id = null) {
    $btns = settings('menu_buttons') ?? [];
    $keyboard = [];
    $row = [];
    foreach ($btns as $i => $btn) {
        $row[] = ['text' => $btn['text']];
        if (count($row) === 2) {
            $keyboard[] = $row;
            $row = [];
        }
    }
    if ($row) $keyboard[] = $row;
    if ($user_id !== null && isAdmin($user_id)) {
        $keyboard[] = [['text' => '🏛 پنل مدیریت']];
    }
    return ['keyboard' => $keyboard, 'resize_keyboard' => true, 'persistent' => true];
}

function adminKeyboard() {
    $keyboard = [
        [['text' => '👥 مدیریت کاربران'], ['text' => '📦 مدیریت محصولات']],
        [['text' => '💳 تنظیم پرداخت'], ['text' => '✅ تایید پرداخت‌ها']],
        [['text' => '📢 کانال‌های اجباری'], ['text' => '🛠 مدیریت ادمین‌ها']],
        [['text' => '🏷 کدهای تخفیف'], ['text' => '📊 آمار']],
        [['text' => '✏️ ویرایش متون'], ['text' => '🗂️ مدیریت منو']],
        [['text' => '📣 پیام همگانی']],
        [['text' => '🔙 خروج از پنل ادمین']],
    ];
    return ['keyboard' => $keyboard, 'resize_keyboard' => true];
}

// ----- Multi-admin support -----
function isAdmin($id) {
    $id = (int)$id;
    if ($id === (int)cfg()['admin_id']) return true; // super admin (owner), cannot be removed
    $admin_ids = settings('admin_ids') ?? [];
    return in_array($id, array_map('intval', $admin_ids));
}

function isSuperAdmin($id) {
    return (int)$id === (int)cfg()['admin_id'];
}

function addAdmin($id) {
    $s = settings();
    $list = $s['admin_ids'] ?? [];
    $id = (int)$id;
    if (!in_array($id, $list) && $id !== (int)cfg()['admin_id']) {
        $list[] = $id;
        $s['admin_ids'] = $list;
        saveSettings($s);
        return true;
    }
    return false;
}

function removeAdmin($id) {
    $s = settings();
    $list = $s['admin_ids'] ?? [];
    $id = (int)$id;
    $new = array_values(array_filter($list, fn($a) => (int)$a !== $id));
    if (count($new) !== count($list)) {
        $s['admin_ids'] = $new;
        saveSettings($s);
        return true;
    }
    return false;
}

function checkForceJoin($user_id) {
    $channels = settings('force_join_channels') ?? [];
    if (empty($channels)) return true;
    foreach ($channels as $ch) {
        if (is_array($ch)) $ch = $ch['id'] ?? '';
        if (!($ch['enabled'] ?? true)) continue;
        $r = tgApi('getChatMember', ['chat_id' => $ch, 'user_id' => $user_id]);
        if (!isset($r['result']['status']) || in_array($r['result']['status'], ['left', 'kicked'])) {
            return false;
        }
    }
    return true;
}

function forceJoinChannels() {
    $channels = settings('force_join_channels') ?? [];
    $active = [];
    foreach ($channels as $ch) {
        if (is_array($ch)) {
            if ($ch['enabled'] ?? true) $active[] = $ch['id'];
        } else {
            $active[] = $ch;
        }
    }
    return $active;
}

function forceJoinKeyboard() {
    $channels = forceJoinChannels();
    $keyboard = [];
    foreach ($channels as $ch) {
        $keyboard[] = [['text' => '➕ عضویت در کانال', 'url' => 'https://t.me/' . ltrim($ch, '@')]];
    }
    $keyboard[] = [['text' => '✅ عضو شدم']];
    return ['inline_keyboard' => $keyboard];
}

function setState($user_id, $state, $data = []) {
    $users = users();
    if (!isset($users[$user_id])) return;
    $users[$user_id]['state'] = $state;
    $users[$user_id]['state_data'] = $data;
    saveUsers($users);
}

function getState($user_id) {
    $user = getUser($user_id);
    return $user['state'] ?? null;
}

function getStateData($user_id) {
    $user = getUser($user_id);
    return $user['state_data'] ?? [];
}

function clearState($user_id) {
    setState($user_id, null, []);
}

function formatBalance($amount) {
    return number_format($amount) . ' تومان';
}

function getRateLimitFile($user_id) {
    return sys_get_temp_dir() . '/sas_rl_' . $user_id;
}

function checkRateLimit($user_id) {
    $f = getRateLimitFile($user_id);
    $now = time();
    $data = [];
    if (file_exists($f)) {
        $data = json_decode(file_get_contents($f), true) ?: [];
    }
    $data = array_filter($data, fn($t) => $now - $t < 60);
    if (count($data) >= 30) return false;
    $data[] = $now;
    file_put_contents($f, json_encode(array_values($data)));
    return true;
}

/**
 * Delivers a config to a user from the product's own stock ("مخزن").
 * No external panel (Marzban / 3x-ui) integration is used anymore — every
 * product keeps its own list of config strings ("configs") and each sale
 * permanently removes one item from that list so it can never be resold.
 *
 * Returns the exact config text delivered (or null if out of stock), so the
 * caller can persist it against the order / user purchase history.
 */
function deliverConfigFromStock($pid, $product) {
    $prods = products();
    if (!isset($prods[$pid])) return null;
    $configs = $prods[$pid]['configs'] ?? [];
    if (empty($configs)) return null;
    $config_line = array_shift($configs);
    $prods[$pid]['configs'] = $configs; // persist removal so it is never sold again
    saveProducts($prods);

    // Low-stock alert to all admins
    $threshold = (int)(settings('low_stock_threshold') ?? 3);
    if (count($configs) <= $threshold) {
        notifyAdmins("⚠️ هشدار موجودی کم!\n\n📦 محصول: " . ($product['name'] ?? '') . "\n📊 باقی‌مانده در مخزن: " . count($configs) . "\n\nلطفاً کانفیگ جدید به مخزن اضافه کنید.");
    }
    return $config_line;
}

function notifyAdmins($text) {
    $ids = [(int)cfg()['admin_id']];
    foreach ((settings('admin_ids') ?? []) as $a) $ids[] = (int)$a;
    $ids = array_unique($ids);
    foreach ($ids as $id) {
        if ($id) sendMessage($id, $text);
    }
}

function recordPurchasedConfig($user_id, $product_name, $config_text, $order_id) {
    $users_data = users();
    if (!isset($users_data[$user_id])) return;
    $list = $users_data[$user_id]['purchased_configs'] ?? [];
    $list[] = [
        'order_id' => $order_id,
        'product' => $product_name,
        'config' => $config_text,
        'date' => date('Y-m-d H:i:s'),
    ];
    $users_data[$user_id]['purchased_configs'] = $list;
    saveUsers($users_data);
}

function deliverConfig($user_id, $product, $pid = null, $order_id = null) {
    $config_text = '';
    $delivered_line = null;

    if (($product['delivery_type'] ?? 'stock') === 'manual') {
        $config_text = "✅ سفارش شما ثبت شد. کانفیگ به زودی توسط ادمین برای شما ارسال می‌شود.";
    } else {
        // stock-based delivery (مخزن) — the only supported automatic method
        if ($pid !== null) {
            $delivered_line = deliverConfigFromStock($pid, $product);
        }
        if ($delivered_line) {
            $config_text = "✅ کانفیگ شما:\n\n<code>" . htmlspecialchars($delivered_line) . "</code>";
        } else {
            $config_text = "⚠️ موجودی این محصول در مخزن تمام شده است. لطفاً با پشتیبانی تماس بگیرید.";
            notifyAdmins("🚫 موجودی محصول \"" . ($product['name'] ?? '') . "\" به اتمام رسید! یک کاربر سفارش داده اما کانفیگی در مخزن نبود.");
        }
    }

    sendMessage($user_id, $config_text);

    if ($delivered_line && $order_id) {
        recordPurchasedConfig($user_id, $product['name'] ?? '', $delivered_line, $order_id);
        $orders_data = orders();
        if (isset($orders_data[$order_id])) {
            $orders_data[$order_id]['delivered_config'] = $delivered_line;
            saveOrders($orders_data);
        }
    }

    return $config_text;
}

function getStats() {
    $users = users();
    $orders_list = orders();
    $total = count($users);
    $active = count(array_filter($users, fn($u) => ($u['status'] ?? '') === 'active'));
    $banned = count(array_filter($users, fn($u) => ($u['status'] ?? '') === 'banned'));
    $total_orders = count($orders_list);
    $paid = count(array_filter($orders_list, fn($o) => ($o['status'] ?? '') === 'paid'));
    $pending = count(array_filter($orders_list, fn($o) => ($o['status'] ?? '') === 'pending'));
    $revenue = array_sum(array_map(fn($o) => ($o['status'] === 'paid') ? ($o['amount'] ?? 0) : 0, $orders_list));
    return compact('total', 'active', 'banned', 'total_orders', 'paid', 'pending', 'revenue');
}
