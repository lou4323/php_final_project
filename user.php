<?php
// 1. 優先啟動 Session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 2. 引入資料庫連線
require_once 'db.php';

// 3. 安全權限檢查：防範未登入或角色為空值噴錯
$session_role = isset($_SESSION['role']) ? strtolower(trim($_SESSION['role'])) : '';

if ($session_role !== 'user') {
    // 如果不是一般讀者，無情踢回登入頁
    header('Location: login.html');
    exit;
}

// ✨【修復宣告】精確抓出目前登入的讀者 UID，供給下方的 AI 推薦演算法使用
$user_id = $_SESSION['user_id'];

// 4. 讀取全局公告
$noticeStmt = $pdo->query('SELECT * FROM notices WHERE CURRENT_DATE BETWEEN start_date AND end_date ORDER BY created_at DESC');
$notices = $noticeStmt->fetchAll();


// ==================== 🧠 5. AI 個人喜好推薦演算法核心 (取代隨機) ====================
$aiBooks = [];

// 【第一步】分析借閱歷史：找出這名讀者過去最常借閱的「第一名書籍分類」
$favCategoryStmt = $pdo->prepare("
    SELECT b.category, COUNT(*) as cat_count 
    FROM borrow_records br
    JOIN books b ON br.book_id = b.id
    WHERE br.user_id = ?
    GROUP BY b.category
    ORDER BY cat_count DESC
    LIMIT 1
");
$favCategoryStmt->execute([$user_id]);
$favCategory = $favCategoryStmt->fetchColumn();

if ($favCategory) {
    // 【第二步】精準推送：優先推薦該分類中「這名讀者從未借過」的書籍，並依全館熱門度排序
    $aiStmt = $pdo->prepare("
        SELECT b.*, COUNT(br_all.id) as total_borrow_count
        FROM books b
        LEFT JOIN borrow_records br_all ON b.id = br_all.book_id
        WHERE b.category = ? 
          AND b.id NOT IN (
              SELECT book_id FROM borrow_records WHERE user_id = ?
          )
        GROUP BY b.id
        ORDER BY total_borrow_count DESC
        LIMIT 4
    ");
    $aiStmt->execute([$favCategory, $user_id]);
    $aiBooks = $aiStmt->fetchAll();
}

// 【第三步】解決資管經典「冷啟動問題 (Cold Start)」
// 如果是全新註冊的帳號（無歷史紀錄），或是該分類推薦完了，自動觸發保底機制： blind-push 全館最受歡迎的 4 本書
if (empty($aiBooks)) {
    $aiStmt = $pdo->query("
        SELECT b.*, COUNT(br.id) as total_borrow_count 
        FROM books b
        LEFT JOIN borrow_records br ON b.id = br.book_id
        GROUP BY b.id
        ORDER BY total_borrow_count DESC
        LIMIT 4
    ");
    $aiBooks = $aiStmt->fetchAll();
}
// ==================== 🧠 AI 個人喜好推薦演算法核心結束 ====================


// 6. 熱門排行 (依據被借閱次數排序)
$hotStmt = $pdo->query('SELECT b.*, COUNT(br.id) as borrow_count FROM books b LEFT JOIN borrow_records br ON b.id = br.book_id GROUP BY b.id ORDER BY borrow_count DESC LIMIT 4');
$hotBooks = $hotStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>讀者首頁 - 智慧圖書管理系統</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 text-gray-800 min-h-screen flex flex-col">

    <nav class="bg-white shadow-sm border-b border-gray-100 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 h-16 flex justify-between items-center">
            <div class="text-xl font-bold text-indigo-600 tracking-wider">讀者專區</div>
            <div class="flex items-center space-x-6 font-medium">
                <a href="user.php" class="text-indigo-600">首頁</a>
                <a href="books.php" class="text-gray-600 hover:text-indigo-600 transition">瀏覽與搜尋</a>
                <a href="my_account.php" class="text-gray-600 hover:text-indigo-600 transition">我的帳號</a>
                <span class="text-gray-300">|</span>
                <span class="text-sm text-gray-500">歡迎，<?php echo htmlspecialchars($_SESSION['username'] ?? '讀者'); ?></span>
                <a href="logout.php" class="text-red-500 hover:text-red-700 text-sm">登出</a>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto px-6 py-8 flex-grow w-full space-y-10">
        
        <?php if (!empty($notices)): ?>
        <div class="bg-amber-50 border-l-4 border-amber-500 p-4 rounded-r-xl shadow-sm">
            <div class="flex items-center space-x-2 mb-2">
                <span class="text-amber-800 font-bold text-lg">📌 系統最新公告</span>
            </div>
            <?php foreach ($notices as $notice): ?>
                <div class="mb-2 last:mb-0">
                    <h4 class="font-semibold text-amber-900"><?php echo htmlspecialchars($notice['title']); ?></h4>
                    <p class="text-sm text-amber-800"><?php echo nl2br(htmlspecialchars($notice['content'])); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <section class="space-y-4">
            <div class="flex items-center space-x-2">
                <span class="text-2xl font-bold text-gray-900">✨ AI 為您推薦專區</span>
                <span class="text-xs bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded-full">根據您的歷史借閱偏好計算</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-6">
                <?php foreach ($aiBooks as $book): ?>
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 hover:shadow-md transition overflow-hidden flex flex-col justify-between">
                    <div>
                        <div class="w-full aspect-[3/4] bg-gray-100 flex items-center justify-center border-b border-gray-100 overflow-hidden relative">
                            <?php if (!empty($book['image_path']) && file_exists($book['image_path'])): ?>
                                <img src="<?php echo htmlspecialchars($book['image_path']); ?>" class="w-full h-full object-cover hover:scale-105 transition duration-300" alt="書籍封面">
                            <?php else: ?>
                                <div class="w-full h-full bg-gradient-to-br from-indigo-500 to-purple-600 flex flex-col items-center justify-center text-white/80 p-4 text-center">
                                    <span class="text-4xl mb-1">📖</span>
                                    <span class="text-xs font-medium tracking-wider">暫無書封</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="p-4 space-y-1">
                            <span class="text-xs font-semibold text-indigo-500 tracking-wider block"><?php echo htmlspecialchars($book['category'] ?? '未分類'); ?></span>
                            <h3 class="font-bold text-base text-gray-900 line-clamp-1" title="<?php echo htmlspecialchars($book['title']); ?>"><?php echo htmlspecialchars($book['title']); ?></h3>
                            <p class="text-xs text-gray-500 line-clamp-1"><?php echo htmlspecialchars($book['author']); ?></p>
                        </div>
                    </div>
                    <div class="p-4 pt-0">
                        <a href="book_detail.php?id=<?php echo $book['id']; ?>" class="text-indigo-600 text-sm font-semibold hover:text-indigo-800 block text-right">查看詳情 →</a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="space-y-4">
            <h2 class="text-2xl font-bold text-gray-900">🔥 熱門排行書單</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-6">
                <?php foreach ($hotBooks as $index => $book): ?>
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 hover:shadow-md transition overflow-hidden relative flex flex-col justify-between">
                    <div class="absolute top-2 left-2 bg-red-500 text-white font-black px-2.5 py-0.5 rounded-lg text-xs shadow-sm z-10">
                        TOP <?php echo $index + 1; ?>
                    </div>
                    <div>
                        <div class="w-full aspect-[3/4] bg-gray-100 flex items-center justify-center border-b border-gray-100 overflow-hidden relative">
                            <?php if (!empty($book['image_path']) && file_exists($book['image_path'])): ?>
                                <img src="<?php echo htmlspecialchars($book['image_path']); ?>" class="w-full h-full object-cover hover:scale-105 transition duration-300" alt="書籍封面">
                            <?php else: ?>
                                <div class="w-full h-full bg-gradient-to-br from-rose-400 to-orange-500 flex flex-col items-center justify-center text-white/80 p-4 text-center">
                                    <span class="text-4xl mb-1">🔥</span>
                                    <span class="text-xs font-medium tracking-wider">暫無書封</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="p-4 space-y-1">
                            <span class="text-xs font-semibold text-gray-400 block"><?php echo htmlspecialchars($book['category'] ?? '未分類'); ?></span>
                            <h3 class="font-bold text-base text-gray-900 line-clamp-1" title="<?php echo htmlspecialchars($book['title']); ?>"><?php echo htmlspecialchars($book['title']); ?></h3>
                            <p class="text-xs text-gray-500 line-clamp-1"><?php echo htmlspecialchars($book['author']); ?></p>
                        </div>
                    </div>
                    <div class="p-4 pt-0">
                        <a href="book_detail.php?id=<?php echo $book['id']; ?>" class="text-indigo-600 text-sm font-semibold hover:text-indigo-800 block text-right">我要借閱 →</a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>
    </main>

    <script>
        fetch('check_overdue_mail.php')
            .then(response => console.log('逾期檢查已在背景自動連動觸發'))
            .catch(error => console.error('背景觸發失敗:', error));
    </script>
</body>
</html>