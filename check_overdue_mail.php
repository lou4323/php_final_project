<?php
// 【核心優化】確保網頁被前端 JavaScript 提早中斷連線時，後面的寄信流程依然會在伺服器背景完整跑完
ignore_user_abort(true);
set_time_limit(0); 

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';
require_once 'config.php'; 

// =========================================================================
// 🚀 直接引入同目錄下的 PHPMailer 核心檔案
// =========================================================================
require 'Exception.php';
require 'PHPMailer.php';
require 'SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// 撈取全館目前「狀態為借閱中」且「應還日期小於今天」的逾期名單
$query = "SELECT br.id as record_id, u.username, u.email, b.title, br.due_date, DATEDIFF(CURRENT_DATE, br.due_date) as days
          FROM borrow_records br
          JOIN users u ON br.user_id = u.id
          JOIN books b ON br.book_id = b.id
          WHERE br.status = 'borrowing' AND br.due_date < CURRENT_DATE";

$stmt = $pdo->query($query);
$overdueItems = $stmt->fetchAll();

echo "<!DOCTYPE html>
<html lang='zh-TW'>
<head>
    <meta charset='UTF-8'>
    <title>真實逾期通知發送系統</title>
    <script src='https://cdn.tailwindcss.com'></script>
</head>
<body class='bg-slate-900 text-slate-100 p-8 font-sans'>";

echo "<div class='max-w-3xl mx-auto space-y-6'>";
echo "<h1 class='text-2xl font-black text-amber-400 border-b border-slate-700 pb-3'>📢 智慧圖書逾期催還信件發送系統 (實信發送版)</h1>";

if (empty($overdueItems)) {
    echo "<p class='text-slate-400 text-sm'>目前全館無人逾期，不需發送信件。</p>";
} else {
    echo "<p class='text-xs text-slate-400 mb-4'>系統偵測到目前共有 <span class='text-rose-400 font-bold'>".count($overdueItems)."</span> 筆逾期未還紀錄，開始執行真實發送流程：</p>";

    foreach ($overdueItems as $item) {
        $to = $item['email'];
        $subject = "【圖書催還通知】您借閱的《" . $item['title'] . "》已逾期未還！";
        
        // 【已修正第 67 行單雙引號衝突】
        $message = "
        <html>
        <head><title>逾期催還通知</title></head>
        <body style='font-family: Arial, sans-serif; color: #333; line-height: 1.6;'>
            <div style='max-width: 600px; margin: 0 auto; border: 1px solid #e2e8f0; padding: 20px; border-radius: 12px; background: #fff; color: #333;'>
                <h2 style='color: #dc2626;'>親愛的讀者 " . htmlspecialchars($item['username']) . " 您好：</h2>
                <p>特此通知，您於本智慧借閱平台所借閱的館藏書籍已超過歸還期限：</p>
                <table style='width: 100%; border-collapse: collapse; margin: 15px 0;'>
                    <tr style='background-color: #f8fafc;'>
                        <td style='padding: 10px; border: 1px solid #e2e8f0; font-weight: bold;'>書籍名稱</td>
                        <td style='padding: 10px; border: 1px solid #e2e8f0;'>《" . htmlspecialchars($item['title']) . "》</td>
                    </tr>
                    <tr>
                        <td style='padding: 10px; border: 1px solid #e2e8f0; font-weight: bold;'>原定應還日期</td>
                        <td style='padding: 10px; border: 1px solid #e2e8f0; color: #ef4444;'>" . htmlspecialchars($item['due_date']) . "</td>
                    </tr>
                    <tr style='background-color: #f8fafc;'>
                        <td style='padding: 10px; border: 1px solid #e2e8f0; font-weight: bold;'>已逾期天數</td>
                        <td style='padding: 10px; border: 1px solid #e2e8f0; color: #ef4444; font-weight: bold;'> " . intval($item['days']) . " 天</td>
                    </tr>
                </table>
                <p style='color: #64748b; font-size: 13px;'>請您儘速將書籍攜至櫃檯辦理歸還，以免影響您的借閱信用評等。</p>
                <hr style='border: 0; border-top: 1px solid #e2e8f0; margin: 20px 0;'>
                <p style='font-size: 11px; color: #94a3b8; text-align: center;'>智慧圖書管理系統自動發送 - 請勿直接回信</p>
            </div>
        </body>
        </html>
        ";

        echo "<div class='bg-slate-800 border border-slate-700 p-5 rounded-xl space-y-3 mb-4 shadow-md'>";
        echo "  <div class='flex justify-between items-center text-xs text-slate-400'>";
        echo "      <span>紀錄代號: #".$item['record_id']."</span>";
        echo "      <span class='bg-rose-500/20 text-rose-400 border border-rose-500/30 px-2 py-0.5 rounded'>已逾期 ".$item['days']." 天</span>";
        echo "  </div>";
        echo "  <p class='text-sm font-semibold'>收件人信箱: <span class='text-emerald-400 font-mono'>".htmlspecialchars($to)."</span></p>";

        // ==========================================
        // 🛠️ PHPMailer 初始化與發信設定
        // ==========================================
        $mail = new PHPMailer(true);

        try {
            // 開啟除錯模式，將與 Google 伺服器的通訊紀錄完整輸出在網頁畫面上
            $mail->SMTPDebug = 2; 
            $mail->Debugoutput = 'html';

            // 伺服器設定 (從 config.php 讀取)
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;                        
            $mail->SMTPAuth   = true;                                     
            $mail->Username   = SMTP_USER;                 
            $mail->Password   = SMTP_PASS;                 
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;           
            $mail->Port       = SMTP_PORT;                                      
            $mail->CharSet    = 'UTF-8';

            // 收發件人設定
            $mail->setFrom(SMTP_USER, SYSTEM_NAME);        
            $mail->addAddress($to, $item['username']);    

            // 信件內容
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $message;

            $mail->send();
            echo "<p class='text-xs text-emerald-400 font-bold mt-2'>✔ 【真實郵件】發送成功，已送達讀者個人信箱！</p>";
        } catch (Exception $e) {
            echo "<p class='text-xs text-rose-400 font-bold mt-2'>❌ 郵件發送失敗。錯誤原因: {$mail->ErrorInfo}</p>";
        }

        echo "</div>";
    }
}
echo "</div>";
echo "</body></html>";
?>