<?php
require_once 'db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.html');
    exit;
}

// 抓取完整的操作日誌，並結合對應的管理員名稱
$query = "SELECT logs.*, users.username as admin_name 
          FROM admin_logs logs 
          JOIN users ON logs.admin_id = users.id 
          ORDER BY logs.created_at DESC";
$logs = $pdo->query($query)->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系統操作日誌 - 智慧圖書管理系統</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-900 text-slate-100 min-h-screen flex flex-col">

    <nav class="bg-slate-800 border-b border-slate-700 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 h-16 flex justify-between items-center">
            <div class="text-xl font-bold text-emerald-400 tracking-wider">圖書管理系統核心後台</div>
            <div class="flex items-center space-x-6 font-medium">
                <a href="admin.php" class="text-slate-300 hover:text-emerald-400 transition">主控台</a>
                <a href="admin_book.php" class="text-slate-300 hover:text-emerald-400 transition">書籍管理</a>
                <a href="admin_users.php" class="text-slate-300 hover:text-emerald-400 transition">帳號管理</a>
                <a href="overdue_report.php" class="text-slate-300 hover:text-emerald-400 transition">逾期報表</a>
                <a href="admin_notice.php" class="text-slate-300 hover:text-emerald-400 transition">公告管理</a>
                <a href="admin_logs.php" class="text-emerald-400">操作日誌</a>
                <span class="text-slate-600">|</span>
                <a href="logout.php" class="text-rose-400 hover:text-rose-500 text-sm">安全登出</a>
            </div>
        </div>
    </nav>

    <main class="max-w-6xl mx-auto px-6 py-8 flex-grow w-full space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight">⏱️ 系統敏感異動操作日誌</h1>
        <p class="text-slate-400 text-xs mt-1">自動監控並記錄系統後台人員的所有增刪改動行為，確保內部資安防護稽核紀錄</p>
    </div>

        <div class="bg-slate-800 border border-slate-700 rounded-2xl overflow-hidden shadow-xl">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-slate-700/50 text-slate-300 font-semibold border-b border-slate-700">
                            <th class="p-4 w-48">動態觸發時間</th>
                            <th class="p-4 w-40">執行管理者</th>
                            <th class="p-4 w-44">操作行為類別</th>
                            <th class="p-4">受影響對象描述</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-700/60 font-mono text-xs text-slate-300">
                        <?php if (empty($logs)): ?>
                            <tr><td colspan="4" class="p-8 text-center text-slate-500 tracking-wide">目前無任何後台操作異動紀錄。</td></tr>
                        <?php else: ?>
                            <?php foreach ($logs as $log): ?>
                                <tr class="hover:bg-slate-700/20 transition">
                                    <td class="p-4 text-slate-500"><?php echo $log['created_at']; ?></td>
                                    <td class="p-4 font-bold text-slate-200">
                                        🛡️ <?php echo htmlspecialchars($log['admin_name']); ?>
                                    </td>
                                    <td class="p-4">
                                        <?php 
                                        $act = $log['action'];
                                        if(strpos($act, '刪除') !== false) {
                                            echo "<span class='bg-rose-500/10 text-rose-400 border border-rose-500/20 px-2 py-0.5 rounded'>$act</span>";
                                        } elseif(strpos($act, '新增') !== false) {
                                            echo "<span class='bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 px-2 py-0.5 rounded'>$act</span>";
                                        } else {
                                            echo "<span class='bg-blue-500/10 text-blue-400 border border-blue-500/20 px-2 py-0.5 rounded'>$act</span>";
                                        }
                                        ?>
                                    </td>
                                    <td class="p-4 text-slate-400 font-sans text-sm"><?php echo htmlspecialchars($log['target']); ?></td>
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