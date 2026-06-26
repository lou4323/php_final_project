<?php
require_once 'db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.html');
    exit;
}

$admin_id = $_SESSION['user_id'];

// 處理核心動作：新增、修改、刪除系統公告
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 動作 1：發布新公告
    if ($action === 'add') {
        $title = trim($_POST['title']);
        $content = trim($_POST['content']);
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];

        $stmt = $pdo->prepare("INSERT INTO notices (title, content, start_date, end_date) VALUES (?, ?, ?, ?)");
        $stmt->execute([$title, $content, $start_date, $end_date]);

        // 紀錄日誌
        $log = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target) VALUES (?, '發布全新公告', ?)");
        $log->execute([$admin_id, "主旨: $title (有效期限: $start_date 至 $end_date)"]);

        echo "<script>alert('最新公告已成功發布並加入排程！'); window.location.href='admin_notice.php';</script>";
        exit;
    }

    // 動作 2:: 編輯公告
    if ($action === 'edit') {
        $id = intval($_POST['id']);
        $title = trim($_POST['title']);
        $content = trim($_POST['content']);
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];

        $stmt = $pdo->prepare("UPDATE notices SET title = ?, content = ?, start_date = ?, end_date = ? WHERE id = ?");
        $stmt->execute([$title, $content, $start_date, $end_date, $id]);

        // 紀錄日誌
        $log = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target) VALUES (?, '修改系統公告', ?)");
        $log->execute([$admin_id, "主旨: $title (ID: $id)"]);

        echo "<script>alert('公告內容變更儲存成功！'); window.location.href='admin_notice.php';</script>";
        exit;
    }

    // 動作 3:: 刪除公告
    if ($action === 'delete') {
        $id = intval($_POST['id']);

        $stmt = $pdo->prepare("DELETE FROM notices WHERE id = ?");
        $stmt->execute([$id]);

        // 紀錄日誌
        $log = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target) VALUES (?, '撤銷/刪除系統公告', ?)");
        $log->execute([$admin_id, "公告編號: $id"]);

        echo "<script>alert('該公告已從系統撤除！'); window.location.href='admin_notice.php';</script>";
        exit;
    }
}

// 獲取目前所有的公告清單
$notices = $pdo->query("SELECT * FROM notices ORDER BY id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>公告管理中心 - 智慧圖書管理系統</title>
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
                <a href="admin_notice.php" class="text-emerald-400">公告管理</a>
                <a href="admin_logs.php" class="text-slate-300 hover:text-emerald-400 transition">操作日誌</a>
                <span class="text-slate-600">|</span>
                <a href="logout.php" class="text-rose-400 hover:text-rose-500 text-sm">安全登出</a>
            </div>
        </div>
    </nav>

    <main class="max-w-6xl mx-auto px-6 py-8 flex-grow w-full space-y-6">
        <div class="flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">📢 全局系統公告發布與排程</h1>
                <p class="text-slate-400 text-xs mt-1">發布即時通知、閉館維護公告，並設定自動顯示與過期下架區間</p>
            </div>
            <button onclick="openAddNoticeModal()" class="bg-emerald-500 hover:bg-emerald-600 text-slate-900 font-bold px-4 py-2.5 rounded-xl transition text-sm shadow-md">
                ＋ 建立新公告
            </button>
        </div>

        <div class="bg-slate-800 border border-slate-700 rounded-2xl overflow-hidden shadow-xl">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-slate-700/50 text-slate-300 font-semibold border-b border-slate-700">
                            <th class="p-4">公告主旨標題</th>
                            <th class="p-4">公告詳細內容摘要</th>
                            <th class="p-4">上架上線日期</th>
                            <th class="p-4">下架截止日期</th>
                            <th class="p-4 text-right">維護管理</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-700/60 text-slate-300">
                        <?php if (empty($notices)): ?>
                            <tr><td colspan="5" class="p-8 text-center text-slate-500">目前系統中沒有任何歷史或排程中的公告。</td></tr>
                        <?php else: ?>
                            <?php foreach ($notices as $n): ?>
                                <tr class="hover:bg-slate-700/30 transition">
                                    <td class="p-4 font-bold text-slate-100 max-w-xs truncate"><?php echo htmlspecialchars($n['title']); ?></td>
                                    <td class="p-4 text-slate-400 max-w-sm truncate text-xs"><?php echo htmlspecialchars($n['content']); ?></td>
                                    <td class="p-4 text-xs font-mono text-emerald-400"><?php echo $n['start_date']; ?></td>
                                    <td class="p-4 text-xs font-mono text-amber-400"><?php echo $n['end_date']; ?></td>
                                    <td class="p-4 text-right space-x-2 whitespace-nowrap">
                                        <button onclick='openEditNoticeModal(<?php echo json_encode($n); ?>)' class="bg-blue-500/10 hover:bg-blue-500 text-blue-400 hover:text-white px-2.5 py-1 rounded-lg text-xs font-semibold transition border border-blue-500/30">
                                            編輯
                                        </button>
                                        <form action="admin_notice.php" method="POST" class="inline-block" onsubmit="return confirm('確定要徹底撤下並刪除這條公告嗎？');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $n['id']; ?>">
                                            <button type="submit" class="bg-rose-500/10 hover:bg-rose-500 text-rose-400 hover:text-white px-2.5 py-1 rounded-lg text-xs font-semibold transition border border-rose-500/30">
                                                刪除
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

    <div id="noticeModal" class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="bg-slate-800 border border-slate-700 rounded-3xl max-w-md w-full shadow-2xl overflow-hidden transform transition duration-300">
            <div class="p-6 space-y-4">
                <div class="flex justify-between items-center">
                    <h3 id="modalTitle" class="text-xl font-bold text-slate-100">📢 發布全局公告通知</h3>
                    <button onclick="closeModal()" class="text-slate-400 hover:text-slate-200 font-bold text-lg outline-none">✕</button>
                </div>
                
                <form action="admin_notice.php" method="POST" class="space-y-4 text-sm">
                    <input type="hidden" name="action" id="formAction" value="add">
                    <input type="hidden" name="id" id="noticeId">
                    
                    <div>
                        <label class="block text-xs font-semibold text-slate-400 mb-1">公告標題主旨</label>
                        <input type="text" name="title" id="noticeTitle" required class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition" placeholder="例如：端午節連假閉館修繕公告">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-400 mb-1">公告顯示啟始日</label>
                        <input type="date" name="start_date" id="noticeStart" required class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-400 mb-1">公告過期下架日</label>
                        <input type="date" name="end_date" id="noticeEnd" required class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-400 mb-1">公告詳細公告內文</label>
                        <textarea name="content" id="noticeContent" rows="4" required class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition" placeholder="請詳細輸入需要公告給全體使用者閱覽的資訊..."></textarea>
                    </div>

                    <div class="pt-2 flex gap-3">
                        <button type="button" onclick="closeModal()" class="flex-grow bg-slate-700 hover:bg-slate-600 text-slate-300 font-semibold py-2 rounded-xl transition">
                            取消
                        </button>
                        <button type="submit" class="flex-grow bg-emerald-500 hover:bg-emerald-600 text-slate-900 font-bold py-2 rounded-xl transition">
                            儲存並同步推播
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function openAddNoticeModal() {
            document.getElementById('formAction').value = 'add';
            document.getElementById('modalTitle').innerText = '📢 發布全新全局公告';
            document.getElementById('noticeId').value = '';
            document.getElementById('noticeTitle').value = '';
            
            // 預設今天上架，一個月後自動下架
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('noticeStart').value = today;
            document.getElementById('noticeEnd').value = '';
            document.getElementById('noticeContent').value = '';
            
            document.getElementById('noticeModal').classList.remove('hidden');
        }

        function openEditNoticeModal(notice) {
            document.getElementById('formAction').value = 'edit';
            document.getElementById('modalTitle').innerText = '✏️ 編輯系統公告內容';
            document.getElementById('noticeId').value = notice.id;
            document.getElementById('noticeTitle').value = notice.title;
            document.getElementById('noticeStart').value = notice.start_date;
            document.getElementById('noticeEnd').value = notice.end_date;
            document.getElementById('noticeContent').value = notice.content;
            
            document.getElementById('noticeModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('noticeModal').classList.add('hidden');
        }
    </script>
</body>
</html>