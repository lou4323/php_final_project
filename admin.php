<?php
require_once 'db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.html');
    exit;
}

// 統計基本營運指標
$countBooks = $pdo->query('SELECT COUNT(*) FROM books')->fetchColumn();
$countBorrows = $pdo->query("SELECT COUNT(*) FROM borrow_records WHERE status='borrowing'")->fetchColumn();
$countBlacklist = $pdo->query('SELECT COUNT(*) FROM users WHERE is_blacklisted=1')->fetchColumn();
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理後台 - 智慧圖書管理系統</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-900 text-slate-100 min-h-screen flex flex-col">

    <nav class="bg-slate-800 border-b border-slate-700 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 h-16 flex justify-between items-center">
            <div class="text-xl font-bold text-emerald-400 tracking-wider">圖書管理系統核心後台</div>
            <div class="flex items-center space-x-6 font-medium">
                <a href="admin.php" class="text-emerald-400">主控台</a>
                <a href="admin_book.php" class="text-slate-300 hover:text-emerald-400 transition">書籍管理</a>
                <a href="admin_users.php" class="text-slate-300 hover:text-emerald-400 transition">帳號管理</a>
                <a href="overdue_report.php" class="text-slate-300 hover:text-emerald-400 transition">逾期報表</a>
                <a href="admin_notice.php" class="text-slate-300 hover:text-emerald-400 transition">公告管理</a>
                <a href="admin_logs.php" class="text-slate-300 hover:text-emerald-400 transition">操作日誌</a>
                <span class="text-slate-600">|</span>
                <a href="logout.php" class="text-rose-400 hover:text-rose-500 text-sm">安全登出</a>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto px-6 py-8 flex-grow w-full space-y-8">
        <h1 class="text-3xl font-bold tracking-tight">營運數據總覽</h1>
        
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="bg-slate-800 border border-slate-700 p-6 rounded-2xl shadow-sm">
                <div class="text-slate-400 text-sm font-semibold mb-2">總館藏書量</div>
                <div class="text-4xl font-extrabold text-emerald-400"><?php echo $countBooks; ?> <span class="text-sm font-normal text-slate-400">本</span></div>
            </div>
            <div class="bg-slate-800 border border-slate-700 p-6 rounded-2xl shadow-sm">
                <div class="text-slate-400 text-sm font-semibold mb-2">當前外借中書籍</div>
                <div class="text-4xl font-extrabold text-blue-400"><?php echo $countBorrows; ?> <span class="text-sm font-normal text-slate-400">本</span></div>
            </div>
            <div class="bg-slate-800 border border-slate-700 p-6 rounded-2xl shadow-sm">
                <div class="text-slate-400 text-sm font-semibold mb-2">管制黑名單人數</div>
                <div class="text-4xl font-extrabold text-rose-400"><?php echo $countBlacklist; ?> <span class="text-sm font-normal text-slate-400">人</span></div>
            </div>
        </div>

        <div class="bg-slate-800 border border-slate-700 rounded-2xl p-6 space-y-4">
            <h2 class="text-xl font-bold">後台管理功能索引</h2>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <a href="admin_book.php" class="p-4 bg-slate-700/50 hover:bg-slate-700 text-center rounded-xl transition border border-slate-600 block">📚 書籍上架與調整</a>
                <a href="admin_users.php" class="p-4 bg-slate-700/50 hover:bg-slate-700 text-center rounded-xl transition border border-slate-600 block">👤 權限與黑名單設定</a>
                <a href="overdue_report.php" class="p-4 bg-slate-700/50 hover:bg-slate-700 text-center rounded-xl transition border border-slate-600 block">📊 催還清單與報表匯出</a>
                <a href="admin_notice.php" class="p-4 bg-slate-700/50 hover:bg-slate-700 text-center rounded-xl transition border border-slate-600 block">📢 發布全局系統公告</a>
            </div>
        </div>
    </main>

</body>
</html>