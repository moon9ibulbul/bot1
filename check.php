<?php
/**
 * FTP .htaccess Monitor and Auto-Restore Script
 * This script is intended to be run every hour via a Cron Job.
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

$time_str = date('H:i');

/**
 * Send notification to Telegram channel or chat
 */
function sendTelegramNotification($token, $channel_id, $message) {
    if (empty($token) || empty($channel_id) || $token === 'YOUR_BOT_TOKEN_HERE' || $channel_id === 'YOUR_CHANNEL_ID_HERE') {
        echo "Telegram bot token or channel ID is not configured. Skipping notification.\n";
        return false;
    }

    $url = "https://api.telegram.org/bot" . $token . "/sendMessage";
    $data = [
        'chat_id' => $channel_id,
        'text' => $message,
        'parse_mode' => 'HTML'
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true); // Keep secure to prevent MITM

    $response = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        echo "Telegram API Error: " . $err . "\n";
        return false;
    }

    return $response;
}

// FTP Settings
$ftp_host = $config['ftp_host'] ?? '';
$ftp_user = $config['ftp_username'] ?? '';
$ftp_pass = $config['ftp_password'] ?? '';
$ftp_port = (int)($config['ftp_port'] ?? 21);
$ftp_ssl = (bool)($config['ftp_ssl'] ?? false);
$ftp_timeout = (int)($config['ftp_timeout'] ?? 90);
$remote_dir = $config['remote_dir'] ?? 'public_html';
$target_filename = $config['target_filename'] ?? '.htaccess';

$bot_token = $config['telegram_bot_token'] ?? '';
$channel_id = $config['telegram_channel_id'] ?? '';

// Check if FTP settings are set
if (empty($ftp_host) || empty($ftp_user) || $ftp_host === 'ftp.example.com') {
    echo "FTP configuration details are not properly set in config.json.\n";
    exit(1);
}

echo "[$time_str] Connecting to FTP server: $ftp_host:$ftp_port...\n";

// Connect to FTP
if ($ftp_ssl) {
    $conn = @ftp_ssl_connect($ftp_host, $ftp_port, $ftp_timeout);
} else {
    $conn = @ftp_connect($ftp_host, $ftp_port, $ftp_timeout);
}

if (!$conn) {
    $err_msg = "[$time_str] Gagal terkoneksi ke FTP server $ftp_host.";
    echo $err_msg . "\n";
    sendTelegramNotification($bot_token, $channel_id, $err_msg);
    exit(1);
}

// Log in
echo "[$time_str] Logging in as user: $ftp_user...\n";
$login = @ftp_login($conn, $ftp_user, $ftp_pass);
if (!$login) {
    $err_msg = "[$time_str] Gagal login ke FTP server $ftp_host dengan user $ftp_user.";
    echo $err_msg . "\n";
    sendTelegramNotification($bot_token, $channel_id, $err_msg);
    ftp_close($conn);
    exit(1);
}

// Enable passive mode
ftp_pasv($conn, true);

// Change to the target directory (usually public_html)
echo "[$time_str] Changing directory to: $remote_dir...\n";
if (!@ftp_chdir($conn, $remote_dir)) {
    $err_msg = "[$time_str] Gagal masuk ke folder $remote_dir di FTP server.";
    echo $err_msg . "\n";
    sendTelegramNotification($bot_token, $channel_id, $err_msg);
    ftp_close($conn);
    exit(1);
}

// Retrieve file listing
echo "[$time_str] Checking files in $remote_dir...\n";
$files = ftp_nlist($conn, ".");
if ($files === false) {
    // Try empty listing as fallback on some FTP server implementations
    $files = ftp_nlist($conn, "");
}

$file_exists = false;

// Check if file list is retrieved successfully
if (is_array($files)) {
    foreach ($files as $file) {
        $basename = basename($file);
        // Be flexible: check both exact spelling .htaccess and user's .htacess typo
        if ($basename === '.htaccess' || $basename === '.htacess' || strtolower($basename) === strtolower($target_filename)) {
            $file_exists = true;
            break;
        }
    }
} else {
    // Fallback: If ftp_nlist fails, try to check size of the specific file
    echo "[$time_str] Warning: ftp_nlist failed or empty. Trying ftp_size fallback...\n";
    $size = ftp_size($conn, $target_filename);
    if ($size !== -1) {
        $file_exists = true;
    } else {
        // Try fallback names
        if (ftp_size($conn, '.htaccess') !== -1 || ftp_size($conn, '.htacess') !== -1) {
            $file_exists = true;
        }
    }
}

if (!$file_exists) {
    // Telegram notification strictly formatted per user instruction
    $notif_msg = "[$time_str] .htacess tidak ada";
    echo "$notif_msg\n";
    sendTelegramNotification($bot_token, $channel_id, $notif_msg);

    // Auto-restore file from 'htacess-content.txt'
    $local_template = __DIR__ . '/htacess-content.txt';
    if (!file_exists($local_template)) {
        // Fallback write basic content if missing
        file_put_contents($local_template, "# Automatically restored htacess\n");
    }

    echo "[$time_str] Restoring $target_filename to FTP...\n";
    // Attempt standard binary upload
    $upload = @ftp_put($conn, $target_filename, $local_template, FTP_BINARY);
    if ($upload) {
        $success_msg = "[$time_str] Berhasil membuat ulang file $target_filename dari template.";
        echo $success_msg . "\n";
        sendTelegramNotification($bot_token, $channel_id, $success_msg);
    } else {
        $fail_msg = "[$time_str] Gagal membuat ulang file $target_filename.";
        echo $fail_msg . "\n";
        sendTelegramNotification($bot_token, $channel_id, $fail_msg);
    }
} else {
    echo "[$time_str] File .htaccess/.htacess ditemukan. Server aman.\n";
}

// Close connection
ftp_close($conn);
echo "[$time_str] Execution finished.\n";
