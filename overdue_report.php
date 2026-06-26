<?php
require_once 'db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.html');
    exit;
}

// 核心功能：當接收到 export=csv 請求時，直接中斷網頁渲染並輸出 CSV 檔案
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=library_overdue_report_' . date('Ymd') . '.csv');
    
    // 加入 UTF-8 BOM 確保 Excel 開啟不碼
    echo "\xEF\xBB\xBF";
    
    $output = fopen('php://output', 'w');
    // 寫入 CSV 標頭
    fputcsv($output, ['借閱紀錄ID', '逾期讀者帳號', '逾期書籍名稱', '應還日期', '逾期天數']);
    
    // 撈取最新逾期資料
    $csvQuery = "SELECT br.id, u.username, b.title, br.due_date, DATEDIFF(CURRENT_DATE, br.due_date) as overdue_days 
                 FROM borrow_records br
                 JOIN users u ON br.user_id = u.id
                 JOIN books b ON br.book_id = b.id
                 WHERE br.status = 'borrowing' AND br.due_date < CURRENT_DATE
                 ORDER BY overdue_days DESC";
    $csvRows = $pdo->query($csvQuery)->fetchAll();
    
    foreach ($csvRows as $row) {
        fputcsv($output, [
            $row['id'],
            $row['username'],
            $row['title'],
            $row['due_date'],
            $row['overdue_days'] . ' 天'
        ]);
    }
    fclose($output);
    exit;
}

// 正常網頁檢視：撈取逾期未還名單與動態計算天數
$query = "SELECT br.*, u.username, b.title, b.isbn, DATEDIFF(CURRENT_DATE, br.due_date) as overdue_days 
          FROM borrow_records br
          JOIN users u ON br.user_id = u.id
          JOIN books b ON br.book_id = b.id
          WHERE br.status = 'borrowing' AND br.due_date < CURRENT_DATE
          ORDER BY overdue_days DESC";
$overdueList = $pdo->query($query)->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>逾期報表管理 - 智慧圖書管理系統</title>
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
                <a href="overdue_report.php" class="text-emerald-400">逾期報表</a>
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
                <h1 class="text-2xl font-bold tracking-tight">📊 館藏逾期未還追蹤報表</h1>
                <p class="text-slate-400 text-xs mt-1">即時監控並交叉比對所有已超過歸還期限的讀者與書籍明細</p>
            </div>
            <a href="overdue_report.php?export=csv" class="bg-amber-500 hover:bg-amber-600 text-slate-900 font-bold px-4 py-2.5 rounded-xl transition text-sm shadow-md inline-flex items-center gap-2">
                📥 匯出 Excel 催還報表 (CSV)
            </a>
        </div>

        <div class="bg-slate-800 border border-slate-700 rounded-2xl overflow-hidden shadow-xl">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-slate-700/50 text-slate-300 font-semibold border-b border-slate-700">
                            <th class="p-4">逾期讀者帳號</th>
                            <th class="p-4">逾期書籍名稱</th>
                            <th class="p-4">ISBN 識別碼</th>
                            <th class="p-4">原定應還日期</th>
                            <th class="p-4 text-right">已逾期天數</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-700/60 text-slate-300">
                        <?php if (empty($overdueList)): ?>
                            <tr><td colspan="5" class="p-8 text-center text-slate-500 font-medium tracking-wide">🎉 太棒了！目前全館沒有任何逾期未還的借閱紀錄。</td></tr>
                        <?php else: ?>
                            <?php foreach ($overdueList as $row): ?>
                                <tr class="hover:bg-slate-700/30 transition">
                                    <td class="p-4 font-bold text-slate-200">👤 <?php echo htmlspecialchars($row['username']); ?></td>
                                    <td class="p-4 max-w-xs truncate font-semibold text-slate-100"><?php echo htmlspecialchars($row['title']); ?></td>
                                    <td class="p-4 font-mono text-xs text-slate-400"><?php echo htmlspecialchars($row['isbn']); ?></td>
                                    <td class="p-4 text-xs font-medium text-slate-400"><?php echo $row['due_date']; ?></td>
                                    <td class="p-4 text-right">
                                        <span class="inline-block bg-rose-500/10 border border-rose-500/20 text-rose-400 font-black text-xs px-2.5 py-1 rounded-md">
                                            延遲 <?php echo $row['overdue_days']; ?> 天
                                        </span>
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