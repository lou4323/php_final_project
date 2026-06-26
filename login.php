<?php
// 1. 啟動 Session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 2. 引入資料庫連線
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 3. 安全抓取表單資料
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    if (!empty($username) && !empty($password)) {
        // 4. 查詢使用者
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        // 5. 進行明文密碼比對 (對應妳資料庫裡的 1234)
        if ($user && $user['password'] === $password) {
            
            // 安全防護：防範欄位大小寫或 null 值噴錯
            $user_id   = isset($user['id']) ? $user['id'] : 1;
            $user_role = isset($user['role']) ? strtolower(trim($user['role'])) : 'user';
            $is_black  = isset($user['is_blacklisted']) ? $user['is_blacklisted'] : 0;

            // 檢查黑名單狀態
            if ($is_black == 1) {
                echo "<script>alert('您的帳號已被列入黑名單，暫時限制借閱權限，請聯絡管理員！'); window.location.href='login.html';</script>";
                exit;
            }

            // 6. 成功存入登入狀態
            $_SESSION['user_id'] = $user_id;
            $_SESSION['username'] = $username;
            $_SESSION['role'] = $user_role;

            // 7. 依權限分流導向
            if ($user_role === 'admin') {
                header('Location: admin.php');
            } else {
                header('Location: user.php');
            }
            exit;
        } else {
            echo "<script>alert('帳號或密碼錯誤！'); window.location.href='login.html';</script>";
        }
    } else {
        echo "<script>alert('請填寫帳號與密碼！'); window.location.href='login.html';</script>";
    }
}
?>