<?php
/**
 * Telegram Bot Interface
 * This script handles webhook updates from Telegram or can be run as a background long polling daemon.
 * It allows checking status, setting up FTP, or triggering checks manually.
 */

// Load configuration
$config_path = __DIR__ . '/config.json';
if (!file_exists($config_path)) {
    die("Configuration file config.json not found!\n");
}

$config = json_decode(file_get_contents($config_path), true);
if (!$config) {
    die("Invalid JSON format in config.json!\n");
}

// Set timezone
$timezone = $config['timezone'] ?? 'Asia/Jakarta';
date_default_timezone_set($timezone);

/**
 * Send custom message
 */
function sendMessage($token, $chat_id, $message) {
    $url = "https://api.telegram.org/bot" . $token . "/sendMessage";
    $data = [
        'chat_id' => $chat_id,
        'text' => $message,
        'parse_mode' => 'HTML'
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true); // Kept secure to prevent MITM
    $res = curl_exec($ch);
    curl_close($ch);
    return $res;
}

/**
 * Handle incoming command / message
 */
function handleUpdate($update, $config, $config_path) {
    if (!isset($update['message'])) {
        return;
    }

    $message = $update['message'];
    $chat_id = $message['chat']['id'] ?? null;
    $from_id = $message['from']['id'] ?? null;
    $text = trim($message['text'] ?? '');
    $bot_token = $config['telegram_bot_token'] ?? '';
    $admin_chat_id = $config['telegram_admin_chat_id'] ?? '';

    if (empty($text) || !$chat_id) {
        return;
    }

    // Security check: Only allow authorized admin to execute commands
    if (empty($admin_chat_id) || $admin_chat_id === 'YOUR_PERSONAL_TELEGRAM_CHAT_ID_HERE') {
        // If not configured, block all interactive commands except asking the user to configure it
        if ($text === '/start' || $text === '/help') {
            sendMessage($bot_token, $chat_id, "⚠️ <b>Akses Ditolak.</b>\nSilakan isi <code>telegram_admin_chat_id</code> terlebih dahulu di file <code>config.json</code> untuk mengamankan bot ini.");
        } else {
            sendMessage($bot_token, $chat_id, "⚠️ Bot ini belum dikonfigurasi dengan ID Admin yang aman. Silakan hubungi pemilik bot.");
        }
        return;
    }

    if ((string)$from_id !== (string)$admin_chat_id && (string)$chat_id !== (string)$admin_chat_id) {
        sendMessage($bot_token, $chat_id, "⚠️ <b>Akses Ditolak.</b> Anda tidak memiliki izin untuk mengontrol bot ini.");
        return;
    }

    // Parse commands
    $parts = explode(' ', $text);
    $command = strtolower($parts[0] ?? '');

    switch ($command) {
        case '/start':
        case '/help':
            $reply = "<b>🤖 FTP .htaccess Monitor Bot</b>\n\n" .
                     "Berikut adalah perintah yang tersedia:\n" .
                     "🔹 <code>/status</code> - Mengecek konfigurasi saat ini dan tes koneksi FTP\n" .
                     "🔹 <code>/check</code> - Memicu pengecekan file .htaccess secara manual sekarang\n" .
                     "🔹 <code>/setftp &lt;host&gt; &lt;user&gt; &lt;pass&gt; [port]</code> - Mengubah konfigurasi FTP\n" .
                     "🔹 <code>/setchannel &lt;channel_id&gt;</code> - Mengatur Channel Telegram target\n\n" .
                     "<i>Gunakan bot ini untuk mengamankan public_html Anda.</i>";
            sendMessage($bot_token, $chat_id, $reply);
            break;

        case '/status':
            $ftp_host = $config['ftp_host'] ?? '';
            $ftp_user = $config['ftp_username'] ?? '';
            $ftp_port = $config['ftp_port'] ?? 21;
            $remote_dir = $config['remote_dir'] ?? 'public_html';
            $channel_id = $config['telegram_channel_id'] ?? '';
            $target_file = $config['target_filename'] ?? '.htaccess';

            $status_msg = "<b>📊 Status & Konfigurasi Saat Ini:</b>\n\n" .
                          "▫️ <b>FTP Host:</b> <code>" . htmlspecialchars($ftp_host) . "</code>\n" .
                          "▫️ <b>FTP User:</b> <code>" . htmlspecialchars($ftp_user) . "</code>\n" .
                          "▫️ <b>FTP Port:</b> <code>" . htmlspecialchars($ftp_port) . "</code>\n" .
                          "▫️ <b>Direktori:</b> <code>" . htmlspecialchars($remote_dir) . "</code>\n" .
                          "▫️ <b>Target File:</b> <code>" . htmlspecialchars($target_file) . "</code>\n" .
                          "▫️ <b>Channel ID:</b> <code>" . htmlspecialchars($channel_id) . "</code>\n\n" .
                          "⚡ <i>Mencoba melakukan tes koneksi FTP...</i>";

            sendMessage($bot_token, $chat_id, $status_msg);

            // Test FTP connection
            $conn = @ftp_connect($ftp_host, (int)$ftp_port, 15);
            if ($conn) {
                $login = @ftp_login($conn, $ftp_user, $config['ftp_password'] ?? '');
                if ($login) {
                    ftp_pasv($conn, true);
                    if (@ftp_chdir($conn, $remote_dir)) {
                        $test_res = "✅ <b>Koneksi FTP Sukses!</b> Berhasil terhubung dan masuk ke folder <code>$remote_dir</code>.";
                    } else {
                        $test_res = "⚠️ <b>Koneksi FTP Berhasil</b>, tetapi gagal masuk ke folder <code>$remote_dir</code>. Pastikan foldernya ada.";
                    }
                } else {
                    $test_res = "❌ <b>Koneksi FTP Berhasil</b>, tetapi <b>GAGAL LOGIN</b>. Cek username/password.";
                }
                ftp_close($conn);
            } else {
                $test_res = "❌ <b>Gagal terhubung ke FTP Server:</b> " . htmlspecialchars($ftp_host);
            }
            sendMessage($bot_token, $chat_id, $test_res);
            break;

        case '/check':
            sendMessage($bot_token, $chat_id, "⏳ <i>Mengeksekusi check.php... Silakan tunggu...</i>");

            // Execute check.php programmatically
            ob_start();
            include __DIR__ . '/check.php';
            $output = ob_get_clean();

            sendMessage($bot_token, $chat_id, "<b>📝 Hasil Pengecekan:</b>\n<pre>" . htmlspecialchars($output) . "</pre>");
            break;

        case '/setftp':
            if (count($parts) < 4) {
                sendMessage($bot_token, $chat_id, "⚠️ Format salah!\nGunakan: <code>/setftp &lt;host&gt; &lt;username&gt; &lt;password&gt; [port]</code>");
                break;
            }

            $host = $parts[1];
            $user = $parts[2];
            $pass = $parts[3];
            $port = isset($parts[4]) ? (int)$parts[4] : 21;

            $config['ftp_host'] = $host;
            $config['ftp_username'] = $user;
            $config['ftp_password'] = $pass;
            $config['ftp_port'] = $port;

            if (file_put_contents($config_path, json_encode($config, JSON_PRETTY_PRINT))) {
                sendMessage($bot_token, $chat_id, "✅ <b>Konfigurasi FTP berhasil diperbarui!</b>\nHost: <code>$host</code>\nUser: <code>$user</code>\nPort: <code>$port</code>");
            } else {
                sendMessage($bot_token, $chat_id, "❌ Gagal memperbarui file config.json.");
            }
            break;

        case '/setchannel':
            if (count($parts) < 2) {
                sendMessage($bot_token, $chat_id, "⚠️ Format salah!\nGunakan: <code>/setchannel &lt;channel_id_atau_username&gt;</code>");
                break;
            }

            $chan = $parts[1];
            $config['telegram_channel_id'] = $chan;

            if (file_put_contents($config_path, json_encode($config, JSON_PRETTY_PRINT))) {
                sendMessage($bot_token, $chat_id, "✅ <b>Target Channel berhasil diperbarui!</b>\nTarget: <code>$chan</code>\n\nPastikan bot sudah dijadikan Administrator di channel tersebut agar bisa mengirimkan pesan.");
            } else {
                sendMessage($bot_token, $chat_id, "❌ Gagal memperbarui file config.json.");
            }
            break;

        default:
            sendMessage($bot_token, $chat_id, "⚠️ Perintah tidak dikenal. Ketik /help untuk melihat daftar perintah.");
            break;
    }
}

// 1. WEBHOOK MODE (When executed via web server receiving POST from Telegram)
if (php_sapi_name() !== 'cli') {
    $content = file_get_contents("php://input");
    $update = json_decode($content, true);
    if ($update) {
        handleUpdate($update, $config, $config_path);
    }
    exit();
}

// 2. LONG POLLING MODE (When executed in CLI mode)
echo "Starting Telegram Bot in Long Polling mode...\n";
echo "Press Ctrl+C to exit.\n";

$bot_token = $config['telegram_bot_token'] ?? '';
if (empty($bot_token) || $bot_token === 'YOUR_BOT_TOKEN_HERE') {
    echo "ERROR: Please set telegram_bot_token in config.json first.\n";
    exit(1);
}

$last_update_id = 0;
while (true) {
    $url = "https://api.telegram.org/bot" . $bot_token . "/getUpdates?offset=" . ($last_update_id + 1) . "&timeout=10";

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true); // Keep secure to prevent MITM
    $res = curl_exec($ch);
    curl_close($ch);

    if ($res) {
        $data = json_decode($res, true);
        if (isset($data['result']) && is_array($data['result'])) {
            foreach ($data['result'] as $update) {
                $last_update_id = $update['update_id'];
                handleUpdate($update, $config, $config_path);
                // Reload config in case it was modified by a command
                $config = json_decode(file_get_contents($config_path), true);
            }
        }
    }

    sleep(1);
}
