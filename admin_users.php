<?php
require_once 'db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.html');
    exit;
}

$admin_id = $_SESSION['user_id'];

// 處理帳號管理操作
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $target_uid = intval($_POST['user_id']);

    // 取得該受控帳號的名稱做日誌用途
    $getU = $pdo->prepare("SELECT username FROM users WHERE id = ?");
    $getU->execute([$target_uid]);
    $target_username = $getU->fetchColumn();

    // 動作 1：切換黑名單封鎖狀態
    if ($action === 'toggle_blacklist') {
        $stmt = $pdo->prepare("UPDATE users SET is_blacklisted = 1 - is_blacklisted WHERE id = ?");
        $stmt->execute([$target_uid]);

        // 查詢最新狀態
        $statusCheck = $pdo->prepare("SELECT is_blacklisted FROM users WHERE id = ?");
        $statusCheck->execute([$target_uid]);
        $newStatus = $statusCheck->fetchColumn();
        $actText = ($newStatus == 1) ? '列入黑名單封鎖' : '解除黑名單封鎖';

        // 紀錄安全日誌
        $log = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target) VALUES (?, ?, ?)");
        $log->execute([$admin_id, $actText, "帳號: $target_username (UID: $target_uid)"]);

        echo "<script>alert('該帳號權限已成功重設！'); window.location.href='admin_users.php';</script>";
        exit;
    }

    // 動作 2：刪除帳號
    if ($action === 'delete_user') {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$target_uid]);

        // 紀錄安全日誌
        $log = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target) VALUES (?, '完全刪除使用者帳號', ?)");
        $log->execute([$admin_id, "帳號: $target_username (UID: $target_uid)"]);

        echo "<script>alert('該使用者帳號已從系統徹底清除！'); window.location.href='admin_users.php';</script>";
        exit;
    }
}

// 帳號搜尋功能篩選處理
$searchKeyword = trim($_GET['search'] ?? '');
if (!empty($searchKeyword)) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE role = 'user' AND username LIKE ? ORDER BY id DESC");
    $stmt->execute(['%' . $searchKeyword . '%']);
} else {
    $stmt = $pdo->query("SELECT * FROM users WHERE role = 'user' ORDER BY id DESC");
}
$usersList = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>使用者管理中心 - 智慧圖書管理系統</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-900 text-slate-100 min-h-screen flex flex-col">

    <nav class="bg-slate-800 border-b border-slate-700 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 h-16 flex justify-between items-center">
            <div class="text-xl font-bold text-emerald-400 tracking-wider">圖書管理系統核心後台</div>
            <div class="flex items-center space-x-6 font-medium">
                <a href="admin.php" class="text-slate-300 hover:text-emerald-400 transition">主控台</a>
                <a href="admin_book.php" class="text-slate-300 hover:text-emerald-400 transition">書籍管理</a>
                <a href="admin_users.php" class="text-emerald-400">帳號管理</a>
                <a href="overdue_report.php" class="text-slate-300 hover:text-emerald-400 transition">逾期報表</a>
                <a href="admin_notice.php" class="text-slate-300 hover:text-emerald-400 transition">公告管理</a>
                <a href="admin_logs.php" class="text-slate-300 hover:text-emerald-400 transition">操作日誌</a>
                <span class="text-slate-600">|</span>
                <a href="logout.php" class="text-rose-400 hover:text-rose-500 text-sm">安全登出</a>
            </div>
        </div>
    </nav>

    <main class="max-w-6xl mx-auto px-6 py-8 flex-grow w-full space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">👤 讀者帳號與黑名單權限管制</h1>
            <p class="text-slate-400 text-xs mt-1">即時檢視系統會員狀態、黑名單控管及帳號停權處置</p>
        </div>
            
            <form action="admin_users.php" method="GET" class="flex gap-2 w-full sm:w-auto">
                <input type="text" name="search" value="<?php echo htmlspecialchars($searchKeyword); ?>" placeholder="輸入使用者名稱關鍵字..." class="px-3 py-1.5 bg-slate-800 border border-slate-700 rounded-xl text-xs text-slate-200 outline-none focus:border-emerald-500 min-w-[200px]">
                <button type="submit" class="bg-slate-700 hover:bg-slate-600 text-slate-200 text-xs font-bold px-4 py-1.5 rounded-xl transition">搜尋</button>
            </form>
        </div>

        <div class="bg-slate-800 border border-slate-700 rounded-2xl overflow-hidden shadow-xl">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-slate-700/50 text-slate-300 font-semibold border-b border-slate-700">
                            <th class="p-4">使用者系統代號 (UID)</th>
                            <th class="p-4">讀者帳號名稱</th>
                            <th class="p-4">帳號建立日期</th>
                            <th class="p-4">目前狀態</th>
                            <th class="p-4 text-right">管制權限操作</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-700/60 text-slate-300">
                        <?php if (empty($usersList)): ?>
                            <tr><td colspan="5" class="p-8 text-center text-slate-500">查無任何相符的一般使用者帳號資料。</td></tr>
                        <?php else: ?>
                            <?php foreach ($usersList as $u): ?>
                                <tr class="hover:bg-slate-700/30 transition">
                                    <td class="p-4 font-mono text-xs text-slate-500"># <?php echo $u['id']; ?></td>
                                    <td class="p-4 font-bold text-slate-200"><?php echo htmlspecialchars($u['username']); ?></td>
                                    <td class="p-4 text-xs text-slate-400"><?php echo $u['created_at']; ?></td>
                                    <td class="p-4 text-xs">
                                        <?php if ($u['is_blacklisted'] == 1): ?>
                                            <span class="bg-rose-500/20 text-rose-400 border border-rose-500/30 px-2 py-0.5 rounded-md font-semibold">⛔ 黑名單管制中</span>
                                        <?php else: ?>
                                            <span class="bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 px-2 py-0.5 rounded-md font-semibold">✔ 正常運作中</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4 text-right space-x-2 whitespace-nowrap">
                                        <form action="admin_users.php" method="POST" class="inline-block">
                                            <input type="hidden" name="action" value="toggle_blacklist">
                                            <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                            <button type="submit" class="text-xs font-bold px-3 py-1 rounded-lg transition <?php echo $u['is_blacklisted'] == 1 ? 'bg-amber-500/10 text-amber-400 border border-amber-500/30 hover:bg-amber-500 hover:text-slate-900' : 'bg-rose-500/10 text-rose-400 border border-rose-500/30 hover:bg-rose-500 hover:text-white'; ?>">
                                                <?php echo $u['is_blacklisted'] == 1 ? '🔓 解除限制' : '🔒 列入黑名單'; ?>
                                            </button>
                                        </form>

                                        <form action="admin_users.php" method="POST" class="inline-block" onsubmit="return confirm('警告：刪除帳號將同步清除該讀者的所有收藏與借閱歷史！確認執行？');">
                                            <input type="hidden" name="action" value="delete_user">
                                            <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                            <button type="submit" class="bg-slate-700 hover:bg-slate-600 text-slate-300 px-3 py-1 rounded-lg text-xs font-bold transition">
                                                刪除帳號
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

</body>
</html>