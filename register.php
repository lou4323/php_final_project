<?php
// 1. 優先啟動 Session 與資料庫連線
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 2. 接收表單填寫資料
    $username         = isset($_POST['username']) ? trim($_POST['username']) : '';
    $email            = isset($_POST['email']) ? trim($_POST['email']) : '';
    $phone            = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $birthday         = !empty($_POST['birthday']) ? $_POST['birthday'] : null;
    $password         = isset($_POST['password']) ? $_POST['password'] : '';
    $confirm_password = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

    // 3. 基礎防錯欄位驗證
    if (empty($username) || empty($email) || empty($password)) {
        echo "<script>alert('請填寫所有必填欄位（*）！'); window.history.back();</script>";
        exit;
    }

    // 4. 驗證兩次密碼是否一致
    if ($password !== $confirm_password) {
        echo "<script>alert('註冊失敗：兩次輸入的密碼不一致！'); window.history.back();</script>";
        exit;
    }

    // 5. 💡 重點安全檢查：檢查帳號名稱是否已經被別人註冊過
    $checkUser = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $checkUser->execute([$username]);
    
    if ($checkUser->fetch()) {
        echo "<script>alert('註冊失敗：此帳號已被他人使用，請換一個試試看！'); window.history.back();</script>";
        exit;
    }

    // 6. 執行寫入資料庫 (預設角色權限一律為 'user' 讀者，且黑名單狀態為 0)
    try {
        $insertStmt = $pdo->prepare("INSERT INTO users (username, email, phone, birthday, password, role, is_blacklisted) VALUES (?, ?, ?, ?, ?, 'user', 0)");
        $insertStmt->execute([$username, $email, $phone, $birthday, $password]);
        
        // 註冊成功，跳轉回登入畫面
        echo "<script>alert('恭喜您！帳號註冊成功，請登入體驗系統功能。'); window.location.href='login.html';</script>";
        exit;
        
    } catch (PDOException $e) {
        echo "<script>alert('系統繁忙，註冊暫時失敗，請稍後再試！'); window.history.back();</script>";
        exit;
    }
}
?>