<?php
// 1. 優先強制啟動 Session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 2. 引入資料庫連線核心
require_once 'db.php';

// 3. 安全權限檢查
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header('Location: login.html');
    exit;
}

$user_id = $_SESSION['user_id'];

// ✨ 新增後端邏輯：處理使用者更新個人資料（手機、Email、生日）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $birthday = $_POST['birthday'] ?? null;

    // 更新資料庫
    $updateProfile = $pdo->prepare("UPDATE users SET email = ?, phone = ?, birthday = ? WHERE id = ?");
    $updateProfile->execute([$email, $phone, !empty($birthday) ? $birthday : null, $user_id]);
    
    echo "<script>alert('個人資料已成功更新！'); window.location.href='my_account.php';</script>";
    exit;
}

// 核心處理：還書與寫評論的表單發送
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'return_and_review') {
    $record_id = $_POST['record_id'];
    $book_id = $_POST['book_id'];
    $rating = intval($_POST['rating'] ?? 5);
    $comment = trim($_POST['comment'] ?? '');

    $check = $pdo->prepare("SELECT id FROM borrow_records WHERE id = ? AND user_id = ? AND status = 'borrowing'");
    $check->execute([$record_id, $user_id]);
    
    if ($check->fetch()) {
        $pdo->beginTransaction();
        $returnStmt = $pdo->prepare("UPDATE borrow_records SET return_date = CURRENT_DATE, status = 'returned' WHERE id = ?");
        $returnStmt->execute([$record_id]);
        
        $stockStmt = $pdo->prepare("UPDATE books SET stock = stock + 1 WHERE id = ?");
        $stockStmt->execute([$book_id]);
        
        if (!empty($comment)) {
            $reviewStmt = $pdo->prepare("INSERT INTO reviews (user_id, book_id, rating, comment) VALUES (?, ?, ?, ?)");
            $reviewStmt->execute([$user_id, $book_id, $rating, $comment]);
        }
        $pdo->commit();
        echo "<script>alert('書籍歸還成功！感謝您的心得分享。'); window.location.href='my_account.php';</script>";
        exit;
    }
}

// ✨ 新增：讀取當前使用者的最新個人資料，以便預先填入表單中
$userStmt = $pdo->prepare("SELECT email, phone, birthday FROM users WHERE id = ?");
$userStmt->execute([$user_id]);
$userInfo = $userStmt->fetch();

// 讀取 A. 借閱中的書籍紀錄
$borrowingStmt = $pdo->prepare("SELECT br.*, b.title, b.author, b.category FROM borrow_records br JOIN books b ON br.book_id = b.id WHERE br.user_id = ? AND br.status = 'borrowing' ORDER BY br.due_date ASC");
$borrowingStmt->execute([$user_id]);
$borrowingList = $borrowingStmt->fetchAll();
$borrowCount = count($borrowingList);

// 讀取 B. 歷史歸還紀錄
$historyStmt = $pdo->prepare("SELECT br.*, b.title, b.author FROM borrow_records br JOIN books b ON br.book_id = b.id WHERE br.user_id = ? AND br.status = 'returned' ORDER BY br.return_date DESC");
$historyStmt->execute([$user_id]);
$historyList = $historyStmt->fetchAll();

// 讀取 C. 收藏清單
$favStmt = $pdo->prepare("SELECT f.id as fav_id, b.* FROM favorites f JOIN books b ON f.book_id = b.id WHERE f.user_id = ?");
$favStmt->execute([$user_id]);
$favList = $favStmt->fetchAll();

// 讀取 D. 預約排隊進度
$resStmt = $pdo->prepare("SELECT r.*, b.title, b.author, (SELECT COUNT(*) FROM reservations r2 WHERE r2.book_id = r.book_id AND r2.id <= r.id AND r2.status = 'waiting') as queue_position FROM reservations r JOIN books b ON r.book_id = b.id WHERE r.user_id = ? AND r.status = 'waiting' ORDER BY r.reserve_date ASC");
$resStmt->execute([$user_id]);
$resList = $resStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>我的帳號中心 - 智慧圖書管理系統</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 text-gray-800 min-h-screen flex flex-col">

    <nav class="bg-white shadow-sm border-b border-gray-100 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 h-16 flex justify-between items-center">
            <div class="text-xl font-bold text-indigo-600 tracking-wider">讀者專區</div>
            <div class="flex items-center space-x-6 font-medium">
                <a href="user.php" class="text-gray-600 hover:text-indigo-600 transition">首頁</a>
                <a href="books.php" class="text-gray-600 hover:text-indigo-600 transition">瀏覽與搜尋</a>
                <a href="my_account.php" class="text-indigo-600">我的帳號</a>
                <span class="text-gray-300">|</span>
                <span class="text-sm text-gray-500">歡迎，<?php echo htmlspecialchars($_SESSION['username']); ?></span>
                <a href="logout.php" class="text-red-500 hover:text-red-700 text-sm">登出</a>
            </div>
        </div>
    </nav>

    <main class="max-w-5xl mx-auto px-6 py-8 flex-grow w-full space-y-6">
        
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            
            <div class="md:col-span-2 bg-white rounded-2xl p-6 shadow-sm border border-gray-100 space-y-4">
                <div>
                    <h1 class="text-xl font-black text-gray-900">👤 維護個人基本資料</h1>
                    <p class="text-xs text-gray-400 mt-0.5">歡迎回館，<?php echo htmlspecialchars($_SESSION['username']); ?>。請保持資料正確以利接收通知。</p>
                </div>
                
                <form action="my_account.php" method="POST" class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs font-semibold">
                    <input type="hidden" name="action" value="update_profile">
                    
                    <div>
                        <label class="block text-gray-500 mb-1">電子郵件 (Email)</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($userInfo['email'] ?? ''); ?>" placeholder="example@gmail.com" class="w-full p-2.5 bg-gray-50 border border-gray-200 rounded-xl outline-none focus:ring-2 focus:ring-indigo-500 text-gray-700 font-normal">
                    </div>
                    <div>
                        <label class="block text-gray-500 mb-1">手機號碼 (Phone)</label>
                        <input type="tel" name="phone" value="<?php echo htmlspecialchars($userInfo['phone'] ?? ''); ?>" placeholder="0912345678" class="w-full p-2.5 bg-gray-50 border border-gray-200 rounded-xl outline-none focus:ring-2 focus:ring-indigo-500 text-gray-700 font-normal">
                    </div>
                    <div>
                        <label class="block text-gray-500 mb-1">出生日期 (Birthday)</label>
                        <input type="date" name="birthday" value="<?php echo $userInfo['birthday'] ?? ''; ?>" class="w-full p-2.5 bg-gray-50 border border-gray-200 rounded-xl outline-none focus:ring-2 focus:ring-indigo-500 text-gray-700 font-normal">
                    </div>
                    
                    <div class="sm:col-span-3 text-right">
                        <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-xl text-xs font-bold transition shadow-sm">
                            💾 儲存修改
                        </button>
                    </div>
                </form>
            </div>

            <div class="md:col-span-1 bg-gradient-to-br from-indigo-600 to-indigo-700 rounded-2xl p-6 text-white shadow-md flex flex-col justify-between">
                <div>
                    <span class="text-[10px] uppercase font-bold tracking-widest opacity-75">館藏借閱額度限制</span>
                    <h2 class="text-2xl font-black mt-1">目前已借閱：<span class="text-amber-300 text-3xl"><?php echo $borrowCount; ?></span> / 5 本</h2>
                </div>
                <p class="text-xs opacity-80 leading-relaxed mt-4">根據本館圖書管考規範，每位讀者個人借閱上限為 5 本。如額度已滿，必須先辦理歸還才能繼續借閱其他書籍。</p>
            </div>
        </div>

        <div class="flex border-b border-gray-200 text-sm font-semibold overflow-x-auto pt-4">
            <button onclick="switchTab('tab-borrow')" id="btn-borrow" class="tab-btn px-5 py-3 text-indigo-600 border-b-2 border-indigo-600 outline-none whitespace-nowrap">📖 借閱中書籍 (<?php echo $borrowCount; ?>)</button>
            <button onclick="switchTab('tab-history')" id="btn-history" class="tab-btn px-5 py-3 text-gray-500 hover:text-indigo-600 outline-none whitespace-nowrap">📜 歷史歸還紀錄</button>
            <button onclick="switchTab('tab-fav')" id="btn-fav" class="tab-btn px-5 py-3 text-gray-500 hover:text-indigo-600 outline-none whitespace-nowrap">♥ 我的收藏清單</button>
            <button onclick="switchTab('tab-res')" id="btn-res" class="tab-btn px-5 py-3 text-gray-500 hover:text-indigo-600 outline-none whitespace-nowrap">⏳ 預約進度查詢</button>
        </div>

        <div id="tab-borrow" class="tab-content space-y-4">
            <?php if(empty($borrowingList)): ?>
                <div class="bg-white p-12 text-center rounded-2xl border border-gray-100 text-gray-400 text-sm shadow-sm">您目前沒有外借中的書籍。</div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <?php foreach($borrowingList as $b): ?>
                        <div class="bg-white p-5 rounded-2xl border border-gray-100 shadow-sm flex flex-col justify-between">
                            <div class="space-y-1.5">
                                <span class="text-[10px] font-bold bg-indigo-50 text-indigo-600 px-2 py-0.5 rounded"><?php echo htmlspecialchars($b['category'] ?? '未分類'); ?></span>
                                <h3 class="font-bold text-gray-900 text-base line-clamp-1"><?php echo htmlspecialchars($b['title']); ?></h3>
                                <p class="text-xs text-gray-400">借閱時間：<?php echo $b['borrow_date']; ?></p>
                                <p class="text-xs font-semibold text-rose-500">應還期限：<?php echo $b['due_date']; ?></p>
                            </div>
                            <button onclick="openReturnModal(<?php echo $b['id']; ?>, <?php echo $b['book_id']; ?>, '<?php echo addslashes($b['title']); ?>')" class="w-full mt-4 bg-gray-900 hover:bg-gray-800 text-white font-medium py-2 rounded-xl text-xs transition tracking-wide shadow-sm">
                                📥 歸還此書籍
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div id="tab-history" class="tab-content hidden space-y-4">
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 text-gray-400 font-bold text-xs border-b border-gray-100">
                            <th class="p-4">書籍名稱</th>
                            <th class="p-4">作者</th>
                            <th class="p-4">借閱日期</th>
                            <th class="p-4">歸還日期</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50 text-gray-600">
                        <?php if(empty($historyList)): ?>
                            <tr><td colspan="4" class="p-8 text-center text-gray-400">尚無任何歷史借閱歸還紀錄。</td></tr>
                        <?php else: ?>
                            <?php foreach($historyList as $h): ?>
                                <tr class="hover:bg-gray-50/50">
                                    <td class="p-4 font-semibold text-gray-900"><?php echo htmlspecialchars($h['title']); ?></td>
                                    <td class="p-4"><?php echo htmlspecialchars($h['author']); ?></td>
                                    <td class="p-4 text-xs font-mono"><?php echo $h['borrow_date']; ?></td>
                                    <td class="p-4 text-xs font-mono text-emerald-600 font-medium"><?php echo $h['return_date']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div id="tab-fav" class="tab-content hidden space-y-4">
            <?php if(empty($favList)): ?>
                <div class="bg-white p-12 text-center rounded-2xl border border-gray-100 text-gray-400 text-sm shadow-sm">您的收藏清單空空如也。</div>
            <?php else: ?>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <?php foreach($favList as $f): ?>
                        <div class="bg-white p-4 rounded-xl border border-gray-100 shadow-sm flex justify-between items-center">
                            <div>
                                <h4 class="font-bold text-gray-900 text-sm line-clamp-1"><?php echo htmlspecialchars($f['title']); ?></h4>
                                <p class="text-xs text-gray-400"><?php echo htmlspecialchars($f['author']); ?></p>
                            </div>
                            <a href="book_detail.php?id=<?php echo $f['id']; ?>" class="text-xs text-indigo-600 font-bold hover:underline">查看 →</a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div id="tab-res" class="tab-content hidden space-y-4">
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-gray-50 text-gray-400 font-bold text-xs border-b border-gray-100">
                            <th class="p-4">預約書籍</th>
                            <th class="p-4">作者</th>
                            <th class="p-4">預約登記日</th>
                            <th class="p-4 text-right">當前排隊序位</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50 text-gray-600">
                        <?php if(empty($resList)): ?>
                            <tr><td colspan="4" class="p-8 text-center text-gray-400">目前沒有處於排隊預約中的書籍。</td></tr>
                        <?php else: ?>
                            <?php foreach($resList as $r): ?>
                                <tr class="hover:bg-gray-50/50">
                                    <td class="p-4 font-semibold text-gray-900"><?php echo htmlspecialchars($r['title']); ?></td>
                                    <td class="p-4"><?php echo htmlspecialchars($r['author']); ?></td>
                                    <td class="p-4 text-xs font-mono"><?php echo substr($r['reserve_date'], 0, 10); ?></td>
                                    <td class="p-4 text-right">
                                        <span class="inline-block bg-amber-50 text-amber-700 font-black text-xs px-2.5 py-1 rounded-full border border-amber-100">第 <?php echo $r['queue_position']; ?> 順位</span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <div id="returnModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="bg-white rounded-3xl max-w-md w-full shadow-2xl border border-gray-50 overflow-hidden transform transition duration-300">
            <div class="p-6 space-y-4">
                <div class="flex justify-between items-start">
                    <h3 class="text-xl font-black text-gray-900">📥 歸還確認與評分</h3>
                    <button onclick="closeReturnModal()" class="text-gray-400 hover:text-gray-600 font-bold text-lg outline-none">✕</button>
                </div>
                <p class="text-xs text-gray-500">正在歸還：<span id="modalBookTitle" class="font-bold text-gray-800"></span></p>
                
                <form action="my_account.php" method="POST" class="space-y-4 pt-2">
                    <input type="hidden" name="action" value="return_and_review">
                    <input type="hidden" name="record_id" id="modalRecordId">
                    <input type="hidden" name="book_id" id="modalBookId">
                    
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1.5">點擊給予書籍評分</label>
                        <select name="rating" class="w-full px-3 py-2 text-sm bg-gray-50 border border-gray-200 rounded-xl outline-none focus:ring-2 focus:ring-indigo-500 font-medium text-amber-500">
                            <option value="5">★★★★★ (5 星極力推薦)</option>
                            <option value="4">★★★★☆ (4 星十分滿意)</option>
                            <option value="3">★★★☆☆ (3 星表現普普)</option>
                            <option value="2">★★☆☆☆ (2 星不甚理想)</option>
                            <option value="1">★☆☆☆☆ (1 星完全不推)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1.5">撰寫讀後感分享 (選填)</label>
                        <textarea name="comment" rows="4" class="w-full px-3 py-2 text-sm bg-gray-50 border border-gray-200 rounded-xl outline-none focus:ring-2 focus:ring-indigo-500 text-gray-700" placeholder="分享您閱讀完這本書後的心得、收穫或評價..."></textarea>
                    </div>

                    <div class="pt-2 flex gap-3">
                        <button type="button" onclick="closeReturnModal()" class="flex-grow bg-gray-100 hover:bg-gray-200 text-gray-600 font-semibold py-2.5 rounded-xl text-xs transition">取消歸還</button>
                        <button type="submit" class="flex-grow bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 rounded-xl text-xs transition shadow-sm">確認還書並送出</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function switchTab(tabId) {
            document.querySelectorAll('.tab-content').forEach(el => el.classList.add('hidden'));
            document.getElementById(tabId).classList.remove('hidden');
            
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('text-indigo-600', 'border-b-2', 'border-indigo-600');
                btn.classList.add('text-gray-500');
            });
            const activeBtnId = 'btn-' + tabId.replace('tab-', '');
            document.getElementById(activeBtnId).classList.add('text-indigo-600', 'border-b-2', 'border-indigo-600');
        }

        function openReturnModal(recordId, bookId, bookTitle) {
            document.getElementById('modalRecordId').value = recordId;
            document.getElementById('modalBookId').value = bookId;
            document.getElementById('modalBookTitle').innerText = bookTitle;
            document.getElementById('returnModal').classList.remove('hidden');
        }

        function closeReturnModal() {
            document.getElementById('returnModal').classList.add('hidden');
        }
    </script>
</body>
</html>