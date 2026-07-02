<?php
if (!defined('ADMIN_LOADED')) define('ADMIN_LOADED', true);
require_once __DIR__ . '/functions.php';

function processAdminMenu($chat_id, $user_id, $text) {
    if (!isAdmin($user_id)) return;

    switch ($text) {
        case '🔙 خروج از پنل ادمین':
            clearState($user_id);
            sendMessage($chat_id, '🔙 خروج از پنل ادمین', mainKeyboard($user_id));
            break;

        case '📊 آمار':
            $s = getStats();
            $msg = "📊 <b>آمار سیستم</b>\n\n";
            $msg .= "👥 کل کاربران: {$s['total']}\n";
            $msg .= "✅ فعال: {$s['active']}\n";
            $msg .= "🚫 مسدود: {$s['banned']}\n\n";
            $msg .= "📦 کل سفارشات: {$s['total_orders']}\n";
            $msg .= "✅ پرداخت شده: {$s['paid']}\n";
            $msg .= "⏳ در انتظار: {$s['pending']}\n\n";
            $msg .= "💰 درآمد کل: " . formatBalance($s['revenue']);
            sendMessage($chat_id, $msg, adminKeyboard());
            break;

        case '👥 مدیریت کاربران':
            $keyboard = [
                [['text' => '🔍 جستجو کاربر'], ['text' => '📋 لیست کاربران']],
                [['text' => '💰 افزایش موجودی'], ['text' => '🚫 مسدود کردن']],
                [['text' => '✅ رفع مسدودیت'], ['text' => '🔙 بازگشت ادمین']],
            ];
            sendMessage($chat_id, '👥 مدیریت کاربران:', ['keyboard' => $keyboard, 'resize_keyboard' => true]);
            setState($user_id, 'admin_users_menu');
            break;

        case '📦 مدیریت محصولات':
            $keyboard = [
                [['text' => '➕ افزودن محصول جدید'], ['text' => '📋 لیست محصولات']],
                [['text' => '📥 افزودن کانفیگ (محصول اصلی)'], ['text' => '🎁 افزودن کانفیگ تست']],
                [['text' => '💵 ویرایش قیمت محصول'], ['text' => '❌ حذف محصول']],
                [['text' => '🔙 بازگشت ادمین']],
            ];
            sendMessage($chat_id, "📦 مدیریت محصولات (مخزن کانفیگ):\n\nℹ️ این ربات فقط از مخزن کانفیگ داخلی استفاده می‌کند، نه پنل خارجی (مرزبان/۳x-ui).", ['keyboard' => $keyboard, 'resize_keyboard' => true]);
            setState($user_id, 'admin_products_menu');
            break;

        case '💳 تنظیم پرداخت':
            $s = settings();
            $msg = "💳 <b>تنظیمات پرداخت فعلی:</b>\n\n";
            $msg .= "شماره کارت: " . ($s['card_number'] ?? 'تنظیم نشده') . "\n";
            $msg .= "نام صاحب کارت: " . ($s['card_owner'] ?? 'تنظیم نشده') . "\n";
            $msg .= "حداقل شارژ: " . formatBalance($s['min_topup'] ?? 0) . "\n\n";
            $msg .= "برای تغییر، شماره کارت جدید را وارد کنید:";
            sendMessage($chat_id, $msg);
            setState($user_id, 'admin_set_card');
            break;

        case '✅ تایید پرداخت‌ها':
            $all = orders();
            $pending = array_filter($all, fn($o) => ($o['status'] ?? '') === 'pending');
            if (empty($pending)) {
                sendMessage($chat_id, '✅ هیچ پرداخت در انتظاری وجود ندارد.', adminKeyboard());
                return;
            }
            foreach ($pending as $oid => $o) {
                $msg = "💳 سفارش: $oid\n";
                $msg .= "👤 کاربر: " . ($o['first_name'] ?? '') . " (ID: " . $o['user_id'] . ")\n";
                $msg .= "💰 مبلغ: " . formatBalance($o['amount'] ?? 0) . "\n";
                $msg .= "📅 تاریخ: " . $o['created_at'];
                if (!empty($o['receipt_file_id'])) {
                    sendPhoto($chat_id, $o['receipt_file_id'], $msg, [
                        'inline_keyboard' => [
                            [['text' => '✅ تأیید', 'callback_data' => 'approve_' . $oid], ['text' => '❌ رد', 'callback_data' => 'reject_' . $oid]]
                        ]
                    ]);
                } else {
                    sendMessage($chat_id, $msg, [
                        'inline_keyboard' => [
                            [['text' => '✅ تأیید', 'callback_data' => 'approve_' . $oid], ['text' => '❌ رد', 'callback_data' => 'reject_' . $oid]]
                        ]
                    ]);
                }
            }
            break;

        case '📢 کانال‌های اجباری':
            $channels = settings('force_join_channels') ?? [];
            $msg = "📢 <b>کانال‌های اجباری:</b>\n\n";
            if (empty($channels)) {
                $msg .= "هیچ کانالی تنظیم نشده.\n\n";
            } else {
                foreach ($channels as $ch) {
                    $id = is_array($ch) ? $ch['id'] : $ch;
                    $en = is_array($ch) ? ($ch['enabled'] ?? true) : true;
                    $msg .= ($en ? '🟢 ' : '🔴 ') . "$id\n";
                }
                $msg .= "\n";
            }
            $msg .= "<b>دستورات:</b>\nadd @channel → افزودن و فعال‌سازی\ndel @channel → حذف\noff @channel → غیرفعال (موقت)\non @channel → فعال‌سازی مجدد";
            $backKb = ['keyboard' => [[['text' => '🔙 بازگشت ادمین']]], 'resize_keyboard' => true];
            sendMessage($chat_id, $msg, $backKb);
            setState($user_id, 'admin_channels');
            break;

        case '🛠 مدیریت ادمین‌ها':
            $admin_ids = settings('admin_ids') ?? [];
            $owner = cfg()['admin_id'];
            $msg = "🛠 <b>ادمین‌های ربات:</b>\n\n👑 ادمین اصلی: <code>$owner</code>\n";
            foreach ($admin_ids as $a) $msg .= "👤 <code>$a</code>\n";
            $msg .= "\n<b>دستورات:</b>\nadd آیدی_عددی → افزودن ادمین\nremove آیدی_عددی → حذف ادمین";
            $backKb = ['keyboard' => [[['text' => '🔙 بازگشت ادمین']]], 'resize_keyboard' => true];
            sendMessage($chat_id, $msg, $backKb);
            setState($user_id, 'admin_manage_admins');
            break;

        case '🏷 کدهای تخفیف':
            $d = discounts();
            $msg = "🏷 <b>کدهای تخفیف:</b>\n\n";
            if (empty($d)) {
                $msg .= "هیچ کد تخفیفی ثبت نشده.\n\n";
            } else {
                foreach ($d as $code => $info) {
                    $val = $info['type'] === 'percent' ? $info['value'] . '%' : formatBalance($info['value']);
                    $used = ($info['used_count'] ?? 0) . '/' . (($info['max_uses'] ?? 0) ?: '∞');
                    $msg .= "🏷 <code>$code</code> | $val | استفاده: $used | " . (($info['active'] ?? true) ? 'فعال' : 'غیرفعال') . "\n";
                }
                $msg .= "\n";
            }
            $msg .= "<b>دستورات:</b>\nadd کد درصد تعداد_مجاز → مثال: add OFF20 20 100\naddfixed کد مقدار_تومان تعداد_مجاز\ndel کد → حذف";
            $backKb = ['keyboard' => [[['text' => '🔙 بازگشت ادمین']]], 'resize_keyboard' => true];
            sendMessage($chat_id, $msg, $backKb);
            setState($user_id, 'admin_discounts');
            break;

        case '🔧 تنظیمات ربات':
        case '✏️ ویرایش متون':
            $keyboard = [
                [['text' => '✏️ متن خوش‌آمد']],
                [['text' => '✏️ متن پرداخت'], ['text' => '🔙 بازگشت ادمین']],
            ];
            sendMessage($chat_id, '✏️ کدام متن را ویرایش می‌کنید؟', ['keyboard' => $keyboard, 'resize_keyboard' => true]);
            setState($user_id, 'admin_edit_texts');
            break;

        case '🗂️ مدیریت منو':
            $btns = settings('menu_buttons') ?? [];
            $msg = "🗂️ <b>دکمه‌های منوی فعلی:</b>\n\n";
            foreach ($btns as $i => $b) $msg .= ($i + 1) . ". " . $b['text'] . "\n";
            $msg .= "\n⚠️ این لیست فقط دکمه‌های از پیش تعریف‌شده ربات را نشان می‌دهد و امکان افزودن دکمه دلخواه/سفارشی جدید وجود ندارد (برای حفظ یکپارچگی ربات)، فقط می‌توانید ترتیب/حذف دکمه‌های موجود را مدیریت کنید.\n\n<b>دستورات:</b>\nremove شماره → حذف یک دکمه از منو\nreset → بازگرداندن منوی پیش‌فرض";
            $backKb = ['keyboard' => [[['text' => '🔙 بازگشت ادمین']]], 'resize_keyboard' => true];
            sendMessage($chat_id, $msg, $backKb);
            setState($user_id, 'admin_manage_menu');
            break;

        case '📣 پیام همگانی':
            sendMessage($chat_id, '📣 متن پیامی که می‌خواهید برای همه کاربران ارسال شود را بفرستید:');
            setState($user_id, 'admin_broadcast');
            break;

        case '💾 پشتیبان‌گیری':
            sendMessage($chat_id, 'این بخش حذف شده است.', adminKeyboard());
            break;
    }
}

function processAdminState($chat_id, $user_id, $text, $photo, $state, $state_data) {
    if (!isAdmin($user_id)) return;

    if ($text === '🔙 بازگشت ادمین') {
        clearState($user_id);
        sendMessage($chat_id, '🔙 بازگشت به پنل ادمین', adminKeyboard());
        return;
    }

    switch ($state) {
        case 'admin_users_menu':
            handleAdminUsersMenu($chat_id, $user_id, $text, $state_data);
            break;
        case 'admin_users_search':
            $users_data = users();
            $found = null;
            foreach ($users_data as $uid => $u) {
                if ($uid == $text || ($u['username'] ?? '') === ltrim($text, '@')) {
                    $found = $u;
                    $found['id'] = $uid;
                    break;
                }
            }
            if ($found) {
                $msg = "👤 <b>اطلاعات کاربر</b>\n\n";
                $msg .= "🆔 ID: " . $found['id'] . "\n";
                $msg .= "👤 نام: " . ($found['first_name'] ?? '') . "\n";
                $msg .= "📛 یوزرنیم: @" . ($found['username'] ?? '') . "\n";
                $msg .= "💰 موجودی: " . formatBalance($found['balance'] ?? 0) . "\n";
                $msg .= "🔖 وضعیت: " . ($found['status'] ?? '') . "\n";
                $msg .= "🎁 کانفیگ تست استفاده شده: " . (($found['trial_used'] ?? false) ? 'بله' : 'خیر') . "\n";
                $msg .= "👥 تعداد دعوت‌شده‌ها: " . ($found['referral_count'] ?? 0) . "\n";
                $msg .= "📅 عضویت: " . ($found['joined_at'] ?? '');
                sendMessage($chat_id, $msg, adminKeyboard());
                clearState($user_id);
            } else {
                sendMessage($chat_id, '❌ کاربر یافت نشد.');
            }
            break;
        case 'admin_users_add_balance_id':
            setState($user_id, 'admin_users_add_balance_amount', ['target_id' => $text]);
            sendMessage($chat_id, "💰 مبلغ افزایش موجودی برای کاربر $text را وارد کنید (به تومان):");
            break;
        case 'admin_users_add_balance_amount':
            $target = $state_data['target_id'];
            $amount = (int)str_replace([',', ' '], '', $text);
            $users_data = users();
            if (isset($users_data[$target])) {
                $users_data[$target]['balance'] = ($users_data[$target]['balance'] ?? 0) + $amount;
                saveUsers($users_data);
                sendMessage($chat_id, "✅ " . formatBalance($amount) . " به کاربر $target اضافه شد.", adminKeyboard());
                sendMessage($target, "💰 مبلغ " . formatBalance($amount) . " به کیف پول شما اضافه شد.");
            } else {
                sendMessage($chat_id, '❌ کاربر یافت نشد.', adminKeyboard());
            }
            clearState($user_id);
            break;
        case 'admin_users_ban':
            $users_data = users();
            $tid = trim($text);
            if (isset($users_data[$tid])) {
                $users_data[$tid]['status'] = 'banned';
                saveUsers($users_data);
                sendMessage($chat_id, "🚫 کاربر $tid مسدود شد.", adminKeyboard());
            } else {
                sendMessage($chat_id, '❌ کاربر یافت نشد.', adminKeyboard());
            }
            clearState($user_id);
            break;
        case 'admin_users_unban':
            $users_data = users();
            $tid = trim($text);
            if (isset($users_data[$tid])) {
                $users_data[$tid]['status'] = 'active';
                saveUsers($users_data);
                sendMessage($chat_id, "✅ کاربر $tid رفع مسدودیت شد.", adminKeyboard());
            } else {
                sendMessage($chat_id, '❌ کاربر یافت نشد.', adminKeyboard());
            }
            clearState($user_id);
            break;
        case 'admin_products_menu':
            handleAdminProductsMenu($chat_id, $user_id, $text, $state_data);
            break;
        case 'admin_add_product_name':
            setState($user_id, 'admin_add_product_price', ['name' => $text]);
            sendMessage($chat_id, "💰 قیمت محصول را به تومان وارد کنید:");
            break;
        case 'admin_add_product_price':
            $price = (int)str_replace([',', ' '], '', $text);
            setState($user_id, 'admin_add_product_desc', array_merge($state_data, ['price' => $price]));
            sendMessage($chat_id, "📝 توضیحات محصول:");
            break;
        case 'admin_add_product_desc':
            $data = array_merge($state_data, ['description' => $text, 'delivery_type' => 'stock']);
            setState($user_id, 'admin_add_product_configs', $data);
            sendMessage($chat_id, "📋 کانفیگ‌های اولیه مخزن این محصول را وارد کنید (هر خط = یک کانفیگ).\nاگر فعلاً کانفیگ ندارید و می‌خواهید سفارش‌ها دستی توسط ادمین ارسال شود، عبارت «دستی» را بفرستید:");
            break;
        case 'admin_add_product_configs':
            if (trim($text) === 'دستی') {
                $data = array_merge($state_data, ['delivery_type' => 'manual', 'configs' => []]);
            } else {
                $configs = array_filter(array_map('trim', explode("\n", $text)));
                $data = array_merge($state_data, ['configs' => array_values($configs)]);
            }
            finishAddProduct($chat_id, $user_id, $data);
            break;
        case 'admin_delete_product':
            $prods = products();
            if (isset($prods[$text])) {
                $name = $prods[$text]['name'];
                unset($prods[$text]);
                saveProducts($prods);
                sendMessage($chat_id, "✅ محصول \"$name\" حذف شد.", adminKeyboard());
            } else {
                sendMessage($chat_id, '❌ محصول یافت نشد.', adminKeyboard());
            }
            clearState($user_id);
            break;
        case 'admin_restock_main_pid':
            $prods = products();
            if (!isset($prods[$text]) || ($prods[$text]['is_trial'] ?? false)) {
                sendMessage($chat_id, '❌ شناسه محصول اصلی نامعتبر است. دوباره وارد کنید یا لیست محصولات را ببینید:');
                return;
            }
            setState($user_id, 'admin_restock_main_configs', ['pid' => $text]);
            sendMessage($chat_id, "📥 کانفیگ‌های جدید را وارد کنید (هر خط یک کانفیگ) تا به مخزن محصول «" . $prods[$text]['name'] . "» اضافه شود:");
            break;
        case 'admin_restock_main_configs':
            $prods = products();
            $pid = $state_data['pid'];
            if (!isset($prods[$pid])) {
                clearState($user_id);
                sendMessage($chat_id, '❌ محصول دیگر وجود ندارد.', adminKeyboard());
                return;
            }
            $new = array_values(array_filter(array_map('trim', explode("\n", $text))));
            $prods[$pid]['configs'] = array_merge($prods[$pid]['configs'] ?? [], $new);
            $prods[$pid]['delivery_type'] = 'stock';
            saveProducts($prods);
            clearState($user_id);
            sendMessage($chat_id, "✅ " . count($new) . " کانفیگ به مخزن «" . $prods[$pid]['name'] . "» اضافه شد.\n📊 موجودی فعلی: " . count($prods[$pid]['configs']), adminKeyboard());
            break;
        case 'admin_restock_trial_configs':
            $prods = products();
            $trial_pid = null;
            foreach ($prods as $pid => $p) {
                if ($p['is_trial'] ?? false) { $trial_pid = $pid; break; }
            }
            $new = array_values(array_filter(array_map('trim', explode("\n", $text))));
            if (!$trial_pid) {
                $trial_pid = 'PROD-TRIAL';
                $prods[$trial_pid] = [
                    'id' => $trial_pid, 'name' => '🎁 کانفیگ تست', 'price' => 0,
                    'description' => 'کانفیگ تست رایگان، هر کاربر فقط یک‌بار', 'delivery_type' => 'stock',
                    'configs' => [], 'is_trial' => true, 'active' => true, 'created_at' => date('Y-m-d H:i:s'),
                ];
            }
            $prods[$trial_pid]['configs'] = array_merge($prods[$trial_pid]['configs'] ?? [], $new);
            saveProducts($prods);
            clearState($user_id);
            sendMessage($chat_id, "✅ " . count($new) . " کانفیگ تست به مخزن اضافه شد.\n📊 موجودی فعلی کانفیگ تست: " . count($prods[$trial_pid]['configs']), adminKeyboard());
            break;
        case 'admin_edit_price_pid':
            $prods = products();
            if (!isset($prods[$text])) {
                sendMessage($chat_id, '❌ شناسه محصول نامعتبر. دوباره وارد کنید:');
                return;
            }
            setState($user_id, 'admin_edit_price_value', ['pid' => $text]);
            sendMessage($chat_id, "💰 قیمت جدید را برای «" . $prods[$text]['name'] . "» به تومان وارد کنید (فعلی: " . formatBalance($prods[$text]['price'] ?? 0) . "):");
            break;
        case 'admin_edit_price_value':
            $prods = products();
            $pid = $state_data['pid'];
            if (!isset($prods[$pid])) {
                clearState($user_id);
                sendMessage($chat_id, '❌ محصول دیگر وجود ندارد.', adminKeyboard());
                return;
            }
            $price = (int)str_replace([',', ' '], '', $text);
            $prods[$pid]['price'] = $price;
            saveProducts($prods);
            clearState($user_id);
            sendMessage($chat_id, "✅ قیمت «" . $prods[$pid]['name'] . "» به " . formatBalance($price) . " تغییر یافت.", adminKeyboard());
            break;
        case 'admin_set_card':
            $s = settings();
            $s['card_number'] = $text;
            saveSettings($s);
            sendMessage($chat_id, "✅ شماره کارت ذخیره شد.\n\nنام صاحب کارت را وارد کنید:");
            setState($user_id, 'admin_set_card_owner');
            break;
        case 'admin_set_card_owner':
            $s = settings();
            $s['card_owner'] = $text;
            saveSettings($s);
            sendMessage($chat_id, "✅ نام صاحب کارت ذخیره شد.\n\nحداقل مبلغ شارژ کیف پول را به تومان وارد کنید (0 = بدون محدودیت):");
            setState($user_id, 'admin_set_min_topup');
            break;
        case 'admin_set_min_topup':
            $s = settings();
            $s['min_topup'] = (int)str_replace([',', ' '], '', $text);
            saveSettings($s);
            sendMessage($chat_id, "✅ اطلاعات پرداخت ذخیره شد.", adminKeyboard());
            clearState($user_id);
            break;
        case 'admin_channels':
            $s = settings();
            $channels = $s['force_join_channels'] ?? [];
            // normalize to objects
            $norm = [];
            foreach ($channels as $ch) {
                $norm[] = is_array($ch) ? $ch : ['id' => $ch, 'enabled' => true];
            }
            $channels = $norm;
            if (str_starts_with($text, 'add ')) {
                $ch = trim(substr($text, 4));
                $exists = false;
                foreach ($channels as &$c) { if ($c['id'] === $ch) { $c['enabled'] = true; $exists = true; } }
                if (!$exists) $channels[] = ['id' => $ch, 'enabled' => true];
                $s['force_join_channels'] = $channels;
                saveSettings($s);
                sendMessage($chat_id, "✅ کانال $ch اضافه/فعال شد.");
            } elseif (str_starts_with($text, 'del ')) {
                $ch = trim(substr($text, 4));
                $channels = array_values(array_filter($channels, fn($c) => $c['id'] !== $ch));
                $s['force_join_channels'] = $channels;
                saveSettings($s);
                sendMessage($chat_id, "✅ کانال $ch حذف شد.");
            } elseif (str_starts_with($text, 'off ')) {
                $ch = trim(substr($text, 4));
                foreach ($channels as &$c) { if ($c['id'] === $ch) $c['enabled'] = false; }
                $s['force_join_channels'] = $channels;
                saveSettings($s);
                sendMessage($chat_id, "✅ کانال $ch غیرفعال شد (عضویت اجباری برای آن موقتاً خاموش است).");
            } elseif (str_starts_with($text, 'on ')) {
                $ch = trim(substr($text, 3));
                foreach ($channels as &$c) { if ($c['id'] === $ch) $c['enabled'] = true; }
                $s['force_join_channels'] = $channels;
                saveSettings($s);
                sendMessage($chat_id, "✅ کانال $ch فعال شد.");
            } else {
                sendMessage($chat_id, "دستور نامعتبر. از add/del/on/off @channel استفاده کنید.");
            }
            break;
        case 'admin_manage_admins':
            $s = settings();
            $admin_ids = $s['admin_ids'] ?? [];
            if (str_starts_with($text, 'add ')) {
                if (!isSuperAdmin($user_id)) { sendMessage($chat_id, '❌ فقط ادمین اصلی می‌تواند ادمین جدید اضافه کند.'); return; }
                $id = (int)trim(substr($text, 4));
                if (addAdmin($id)) {
                    sendMessage($chat_id, "✅ کاربر $id به عنوان ادمین اضافه شد.");
                    sendMessage($id, "🎉 شما توسط ادمین اصلی به عنوان ادمین ربات منصوب شدید.\nبرای ورود به پنل مدیریت /admin را بزنید.");
                } else {
                    sendMessage($chat_id, "❌ این کاربر قبلاً ادمین است یا آیدی نامعتبر است.");
                }
            } elseif (str_starts_with($text, 'remove ')) {
                if (!isSuperAdmin($user_id)) { sendMessage($chat_id, '❌ فقط ادمین اصلی می‌تواند ادمین حذف کند.'); return; }
                $id = (int)trim(substr($text, 7));
                if (removeAdmin($id)) {
                    sendMessage($chat_id, "✅ دسترسی ادمین کاربر $id حذف شد.");
                } else {
                    sendMessage($chat_id, "❌ این کاربر در لیست ادمین‌ها نبود.");
                }
            } else {
                sendMessage($chat_id, "دستور نامعتبر. از add آیدی_عددی یا remove آیدی_عددی استفاده کنید.");
            }
            break;
        case 'admin_discounts':
            $d = discounts();
            $parts = preg_split('/\s+/', trim($text));
            if ($parts[0] === 'add' && count($parts) >= 3) {
                $code = $parts[1];
                $d[$code] = ['type' => 'percent', 'value' => (float)$parts[2], 'max_uses' => (int)($parts[3] ?? 0), 'used_count' => 0, 'active' => true];
                saveDiscounts($d);
                sendMessage($chat_id, "✅ کد تخفیف درصدی «$code» ثبت شد.");
            } elseif ($parts[0] === 'addfixed' && count($parts) >= 3) {
                $code = $parts[1];
                $d[$code] = ['type' => 'fixed', 'value' => (int)$parts[2], 'max_uses' => (int)($parts[3] ?? 0), 'used_count' => 0, 'active' => true];
                saveDiscounts($d);
                sendMessage($chat_id, "✅ کد تخفیف ثابت «$code» ثبت شد.");
            } elseif ($parts[0] === 'del' && count($parts) >= 2) {
                $code = $parts[1];
                if (isset($d[$code])) { unset($d[$code]); saveDiscounts($d); sendMessage($chat_id, "✅ کد «$code» حذف شد."); }
                else sendMessage($chat_id, "❌ کد یافت نشد.");
            } else {
                sendMessage($chat_id, "دستور نامعتبر. نمونه: add OFF20 20 100 یا addfixed SALE10 10000 50 یا del OFF20");
            }
            break;
        case 'admin_settings_menu':
        case 'admin_edit_texts':
            handleAdminEditTexts($chat_id, $user_id, $text, $state_data);
            break;
        case 'admin_edit_welcome':
            $s = settings();
            $s['welcome_text'] = $text;
            saveSettings($s);
            sendMessage($chat_id, "✅ متن خوش‌آمد ذخیره شد.", adminKeyboard());
            clearState($user_id);
            break;
        case 'admin_edit_support':
            $s = settings();
            $s['support_text'] = $text;
            saveSettings($s);
            sendMessage($chat_id, "✅ متن پشتیبانی ذخیره شد.", adminKeyboard());
            clearState($user_id);
            break;
        case 'admin_edit_payment_text':
            $s = settings();
            $s['payment_instructions'] = $text;
            saveSettings($s);
            sendMessage($chat_id, "✅ متن پرداخت ذخیره شد.", adminKeyboard());
            clearState($user_id);
            break;
        case 'admin_manage_menu':
            $s = settings();
            $btns = $s['menu_buttons'] ?? [];
            if (str_starts_with($text, 'remove ')) {
                $idx = (int)substr($text, 7) - 1;
                if (isset($btns[$idx])) {
                    $removed = $btns[$idx]['text'];
                    array_splice($btns, $idx, 1);
                    $s['menu_buttons'] = $btns;
                    saveSettings($s);
                    sendMessage($chat_id, "✅ دکمه \"$removed\" از منو حذف شد.");
                } else {
                    sendMessage($chat_id, '❌ شماره نامعتبر.');
                }
            } elseif (trim($text) === 'reset') {
                $s['menu_buttons'] = defaultMenuButtons();
                saveSettings($s);
                sendMessage($chat_id, "✅ منو به حالت پیش‌فرض بازگشت.");
            } else {
                sendMessage($chat_id, "دستور نامعتبر. از remove شماره یا reset استفاده کنید.\n(امکان افزودن دکمه دلخواه/جدید به این منو وجود ندارد.)");
            }
            break;
        case 'admin_broadcast':
            $all = users();
            $sent = 0;
            foreach ($all as $uid => $u) {
                if (($u['status'] ?? '') === 'banned') continue;
                $r = sendMessage($uid, $text);
                if ($r['ok'] ?? false) $sent++;
                usleep(40000);
            }
            sendMessage($chat_id, "✅ پیام برای $sent کاربر ارسال شد.", adminKeyboard());
            clearState($user_id);
            break;
        default:
            clearState($user_id);
            sendMessage($chat_id, 'بازگشت', adminKeyboard());
    }
}

function defaultMenuButtons() {
    return [
        ['text' => '🛒 خرید کانفیگ'],
        ['text' => '🎁 کانفیگ تست'],
        ['text' => '💰 کیف پول'],
        ['text' => '📋 سفارشات من'],
        ['text' => '📜 کانفیگ‌های من'],
        ['text' => '🔗 دعوت دوستان'],
        ['text' => '📞 پشتیبانی'],
        ['text' => '👤 حساب کاربری'],
    ];
}

function handleAdminUsersMenu($chat_id, $user_id, $text, $state_data) {
    switch ($text) {
        case '🔍 جستجو کاربر':
            sendMessage($chat_id, '🔍 آیدی یا یوزرنیم کاربر را وارد کنید:');
            setState($user_id, 'admin_users_search');
            break;
        case '📋 لیست کاربران':
            $all = users();
            $msg = "👥 <b>کاربران (" . count($all) . " نفر):</b>\n\n";
            $i = 0;
            foreach ($all as $uid => $u) {
                if ($i++ >= 20) { $msg .= "...\n"; break; }
                $msg .= "• $uid | " . ($u['first_name'] ?? '') . " | " . formatBalance($u['balance'] ?? 0) . " | " . ($u['status'] ?? '') . "\n";
            }
            sendMessage($chat_id, $msg, adminKeyboard());
            clearState($user_id);
            break;
        case '💰 افزایش موجودی':
            sendMessage($chat_id, '🆔 آیدی عددی کاربر را وارد کنید:');
            setState($user_id, 'admin_users_add_balance_id');
            break;
        case '🚫 مسدود کردن':
            sendMessage($chat_id, '🆔 آیدی عددی کاربر:');
            setState($user_id, 'admin_users_ban');
            break;
        case '✅ رفع مسدودیت':
            sendMessage($chat_id, '🆔 آیدی عددی کاربر:');
            setState($user_id, 'admin_users_unban');
            break;
        default:
            clearState($user_id);
            sendMessage($chat_id, 'بازگشت', adminKeyboard());
    }
}

function handleAdminProductsMenu($chat_id, $user_id, $text, $state_data) {
    switch ($text) {
        case '➕ افزودن محصول جدید':
            sendMessage($chat_id, '📝 نام محصول جدید را وارد کنید:');
            setState($user_id, 'admin_add_product_name');
            break;
        case '📋 لیست محصولات':
            $prods = products();
            if (empty($prods)) {
                sendMessage($chat_id, '📭 محصولی وجود ندارد.', adminKeyboard());
                clearState($user_id);
                return;
            }
            $msg = "📦 <b>محصولات (مخزن):</b>\n\n";
            foreach ($prods as $pid => $p) {
                $stock = count($p['configs'] ?? []);
                $msg .= "🆔 <code>$pid</code>\n📌 " . $p['name'] . ($p['is_trial'] ?? false ? ' (تست)' : '') . "\n💰 " . formatBalance($p['price'] ?? 0);
                $msg .= "\n📊 موجودی مخزن: $stock\n\n";
            }
            sendMessage($chat_id, $msg, adminKeyboard());
            clearState($user_id);
            break;
        case '📥 افزودن کانفیگ (محصول اصلی)':
            $prods = products();
            $msg = "📦 شناسه محصول اصلی که می‌خواهید به مخزن آن کانفیگ اضافه کنید را وارد کنید:\n\n";
            foreach ($prods as $pid => $p) {
                if ($p['is_trial'] ?? false) continue;
                $msg .= "🆔 <code>$pid</code> — " . $p['name'] . "\n";
            }
            sendMessage($chat_id, $msg);
            setState($user_id, 'admin_restock_main_pid');
            break;
        case '🎁 افزودن کانفیگ تست':
            sendMessage($chat_id, "📋 کانفیگ‌های تست جدید را وارد کنید (هر خط = یک کانفیگ). این کانفیگ‌ها فقط به بخش «کانفیگ تست» اضافه می‌شوند، نه محصولات اصلی:");
            setState($user_id, 'admin_restock_trial_configs');
            break;
        case '💵 ویرایش قیمت محصول':
            $prods = products();
            $msg = "💵 شناسه محصولی که می‌خواهید قیمتش را تغییر دهید را وارد کنید:\n\n";
            foreach ($prods as $pid => $p) {
                $msg .= "🆔 <code>$pid</code> — " . $p['name'] . " (" . formatBalance($p['price'] ?? 0) . ")\n";
            }
            sendMessage($chat_id, $msg);
            setState($user_id, 'admin_edit_price_pid');
            break;
        case '❌ حذف محصول':
            sendMessage($chat_id, '🆔 شناسه محصول (PID) را وارد کنید:');
            setState($user_id, 'admin_delete_product');
            break;
        default:
            clearState($user_id);
            sendMessage($chat_id, 'بازگشت', adminKeyboard());
    }
}

function handleAdminEditTexts($chat_id, $user_id, $text, $state_data) {
    switch ($text) {
        case '✏️ متن خوش‌آمد':
            sendMessage($chat_id, "متن فعلی:\n" . settings('welcome_text') . "\n\nمتن جدید را وارد کنید:\n({name} = نام کاربر)");
            setState($user_id, 'admin_edit_welcome');
            break;
        case '✏️ متن پشتیبانی':
            sendMessage($chat_id, "متن فعلی:\n" . settings('support_text') . "\n\nمتن جدید:");
            setState($user_id, 'admin_edit_support');
            break;
        case '✏️ متن پرداخت':
            sendMessage($chat_id, "متن فعلی:\n" . settings('payment_instructions') . "\n\nمتن جدید:");
            setState($user_id, 'admin_edit_payment_text');
            break;
        default:
            clearState($user_id);
            sendMessage($chat_id, 'بازگشت', adminKeyboard());
    }
}

function finishAddProduct($chat_id, $user_id, $data) {
    $prods = products();
    $pid = 'PROD-' . strtoupper(substr(md5(uniqid()), 0, 6));
    $prods[$pid] = [
        'id' => $pid,
        'name' => $data['name'],
        'price' => $data['price'],
        'description' => $data['description'] ?? '',
        'delivery_type' => $data['delivery_type'] ?? 'stock',
        'configs' => $data['configs'] ?? [],
        'is_trial' => false,
        'active' => true,
        'created_at' => date('Y-m-d H:i:s'),
    ];
    saveProducts($prods);
    clearState($user_id);
    $stock = count($data['configs'] ?? []);
    sendMessage($chat_id, "✅ محصول \"" . $data['name'] . "\" با شناسه $pid اضافه شد.\n📊 موجودی مخزن: $stock", adminKeyboard());
}
