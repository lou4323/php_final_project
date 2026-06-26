<?php
// 1. 優先強制啟動 Session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 2. 引入資料庫連線核心
require_once 'db.php'; 

// 3. 超安全權限檢查：防範任何 Null 或非法的字串錯誤
$session_role = isset($_SESSION['role']) ? strtolower(trim($_SESSION['role'])) : '';

if ($session_role !== 'user') {
    header('Location: login.html');
    exit;
}

$user_id = $_SESSION['user_id'];
$book_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// 4. 抓取書籍詳細資訊
$stmt = $pdo->prepare("SELECT * FROM books WHERE id = ?");
$stmt->execute([$book_id]);
$book = $stmt->fetch();

if (!$book) {
    echo "<script>alert('找不到該書籍資料！'); window.location.href='books.php';</script>";
    exit;
}

// 5. 檢查目前登入的使用者是否已經收藏此書籍
$favCheck = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND book_id = ?");
$favCheck->execute([$user_id, $book_id]);
$isFavorited = $favCheck->fetch() ? true : false;

// 6. 處理使用者點擊按鈕的動作（借閱、預約、收藏）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // ─── 動作 A：線上借閱 ───
    if ($action === 'borrow') {
        $currentBorrows = $pdo->prepare("SELECT COUNT(*) FROM borrow_records WHERE user_id = ? AND status = 'borrowing'");
        $currentBorrows->execute([$user_id]);
        
        if ($currentBorrows->fetchColumn() >= 5) {
            echo "<script>alert('借閱失敗：您已達個人借閱上限（5本），請先歸還其他書籍！');</script>";
        } else {
            if ($book['stock'] <= 0) {
                echo "<script>alert('非常抱歉，該書剛剛已被借罄，請改用預約功能！'); window.location.reload();</script>";
            } else {
                $pdo->beginTransaction();
                $updateStock = $pdo->prepare("UPDATE books SET stock = stock - 1 WHERE id = ?");
                $updateStock->execute([$book_id]);
                
                $insertRecord = $pdo->prepare("INSERT INTO borrow_records (user_id, book_id, borrow_date, due_date, status) VALUES (?, ?, CURRENT_DATE, DATE_ADD(CURRENT_DATE, INTERVAL 14 DAY), 'borrowing')");
                $insertRecord->execute([$user_id, $book_id]);
                $pdo->commit();
                
                echo "<script>alert('書籍借閱成功！借期為 14 天，請至「我的帳號」查看應還期限。'); window.location.href='my_account.php';</script>";
                exit;
            }
        }
    }

    // ─── 動作 B：線上預約排隊 ───
    if ($action === 'reserve') {
        $resCheck = $pdo->prepare("SELECT id FROM reservations WHERE user_id = ? AND book_id = ? AND status = 'waiting'");
        $resCheck->execute([$user_id, $book_id]);
        
        if ($resCheck->fetch()) {
            echo "<script>alert('您已在該書的預約排隊隊伍中，不需重複預約！');</script>";
        } else {
            $insertRes = $pdo->prepare("INSERT INTO reservations (user_id, book_id, status) VALUES (?, ?, 'waiting')");
            $insertRes->execute([$user_id, $book_id]);
            echo "<script>alert('預約登記成功！'); window.location.href='my_account.php';</script>";
            exit;
        }
    }

    // ─── 動作 C：切換收藏狀態 ───
    if ($action === 'toggle_favorite') {
        if ($isFavorited) {
            $delFav = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND book_id = ?");
            $delFav->execute([$user_id, $book_id]);
        } else {
            $addFav = $pdo->prepare("INSERT INTO favorites (user_id, book_id) VALUES (?, ?)");
            $addFav->execute([$user_id, $book_id]);
        }
        header("Location: book_detail.php?id=" . $book_id);
        exit;
    }
}

// 7. 獲取該書歷來所有讀者留下的評分與評論心得
$reviewStmt = $pdo->prepare("SELECT r.*, u.username FROM reviews r JOIN users u ON r.user_id = u.id WHERE r.book_id = ? ORDER BY r.created_at DESC");
$reviewStmt->execute([$book_id]);
$reviews = $reviewStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($book['title']); ?> - 智慧圖書詳細資訊</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 text-gray-800 min-h-screen">

    <nav class="bg-white shadow-sm border-b border-gray-100 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 h-16 flex justify-between items-center">
            <div class="text-xl font-bold text-indigo-600 tracking-wider">讀者專區</div>
            <div class="flex items-center space-x-6 font-medium">
                <a href="user.php" class="text-gray-600 hover:text-indigo-600 transition">首頁</a>
                <a href="books.php" class="text-gray-600 hover:text-indigo-600 transition">瀏覽與搜尋</a>
                <a href="my_account.php" class="text-gray-600 hover:text-indigo-600 transition">我的帳號</a>
                <span class="text-gray-300">|</span>
                <span class="text-sm text-gray-500">讀者：<?php echo htmlspecialchars($_SESSION['username']); ?></span>
                <a href="logout.php" class="text-red-500 hover:text-red-700 text-sm">登出</a>
            </div>
        </div>
    </nav>

    <main class="max-w-4xl mx-auto px-6 py-10 space-y-8">
        <a href="books.php" class="text-sm text-indigo-600 hover:text-indigo-800 inline-flex items-center gap-1 font-semibold transition">← 返回書籍列表</a>

        <div class="bg-white rounded-3xl p-8 shadow-sm border border-gray-100 grid grid-cols-1 md:grid-cols-3 gap-8">
            
            <div class="md:col-span-1 shadow-md rounded-2xl overflow-hidden aspect-[3/4] border border-gray-100">
                <?php if ($book['image_path'] && file_exists($book['image_path'])): ?>
                    <img src="<?php echo $book['image_path']; ?>" class="w-full h-full object-cover">
                <?php else: ?>
                    <div class="w-full h-full bg-gradient-to-br from-indigo-500 to-purple-600 flex flex-col justify-between p-6 text-white">
                        <span class="text-xs font-bold tracking-widest uppercase opacity-70"><?php echo htmlspecialchars($book['category'] ?? '未分類'); ?></span>
                        <h2 class="font-extrabold text-xl leading-tight line-clamp-4"><?php echo htmlspecialchars($book['title']); ?></h2>
                        <span class="text-xs text-right opacity-80">BY. <?php echo htmlspecialchars($book['author']); ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="md:col-span-2 flex flex-col justify-between space-y-6">
                <div class="space-y-3">
                    <h1 class="text-3xl font-black text-gray-900 leading-tight"><?php echo htmlspecialchars($book['title']); ?></h1>
                    <p class="text-sm text-gray-500 font-medium">作者／編著：<span class="text-gray-800 font-semibold"><?php echo htmlspecialchars($book['author']); ?></span></p>
                    
                    <div class="grid grid-cols-2 gap-4 bg-gray-50 p-4 rounded-xl text-xs text-gray-500 font-mono">
                        <p>ISBN 碼：<span class="font-bold text-gray-800"><?php echo htmlspecialchars($book['isbn']); ?></span></p>
                        <p>書籍語系：<span class="font-bold text-gray-800"><?php echo htmlspecialchars($book['language'] ?? '繁體中文'); ?></span></p>
                        <p>出版年份：<span class="font-bold text-gray-800"><?php echo htmlspecialchars($book['pub_year']); ?> 年</span></p>
                        <p>在館庫存：<span class="font-black <?php echo $book['stock'] > 0 ? 'text-emerald-600' : 'text-rose-500'; ?>"><?php echo $book['stock']; ?> 本</span></p>
                    </div>

                    <div class="pt-2">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-gray-400 mb-1">內容簡介</h4>
                        <p class="text-sm text-gray-600 leading-relaxed font-sans"><?php echo nl2br(htmlspecialchars($book['description'] ?? '本館暫時未提供此書籍的詳細摘要說明。')); ?></p>
                    </div>
                </div>

                <div class="pt-6 border-t border-gray-100">
                    <form action="" method="POST" class="flex gap-3 w-full">
                        <?php if($book['stock'] > 0): ?>
                            <button type="submit" name="action" value="borrow" class="flex-grow bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-6 rounded-xl transition shadow-sm text-center text-sm tracking-wide">
                                📖 立即線上借閱書籍
                            </button>
                        <?php else: ?>
                            <button type="submit" name="action" value="reserve" class="flex-grow bg-amber-500 hover:bg-amber-600 text-white font-bold py-3 px-6 rounded-xl transition shadow-sm text-center text-sm tracking-wide">
                                ⏳ 館藏已罄：線上登記預約排隊
                            </button>
                        <?php endif; ?>

                        <button type="submit" name="action" value="toggle_favorite" class="px-4 py-3 rounded-xl border font-semibold text-sm transition flex items-center justify-center gap-1 <?php echo $isFavorited ? 'bg-rose-50 border-rose-200 text-rose-500' : 'bg-white border-gray-200 text-gray-400 hover:text-rose-500 hover:bg-gray-50'; ?>">
                            <span>♥</span> <?php echo $isFavorited ? '已收藏' : '收藏'; ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <section class="bg-white rounded-3xl p-8 shadow-sm border border-gray-100 space-y-6">
            <h3 class="text-xl font-bold text-gray-900 flex items-center gap-2">
                <span>💬 歷來讀者心得分享</span>
                <span class="text-sm font-normal text-gray-400">(共收錄 <?php echo count($reviews); ?> 則評論)</span>
            </h3>

            <?php if(empty($reviews)): ?>
                <p class="text-sm text-gray-400 text-center py-8">目前尚無讀者留下評論。歡迎您研讀完成後歸還，成為第一個分享心得的人！</p>
            <?php else: ?>
                <div class="space-y-4 divide-y divide-gray-100">
                    <?php foreach($reviews as $rev): ?>
                        <div class="pt-4 first:pt-0 space-y-1.5">
                            <div class="flex justify-between items-center text-xs">
                                <span class="font-bold text-gray-700">👤 讀者 <?php echo htmlspecialchars($rev['username']); ?></span>
                                <span class="text-gray-400 font-mono"><?php echo substr($rev['created_at'], 0, 10); ?></span>
                            </div>
                            <div class="flex items-center text-amber-400 text-xs tracking-tighter">
                                <?php 
                                for($i = 1; $i <= 5; $i++) {
                                    echo $i <= $rev['rating'] ? '★' : '☆';
                                } 
                                ?>
                            </div>
                            <p class="text-sm text-gray-600 bg-gray-50/70 p-3 rounded-xl leading-relaxed"><?php echo nl2br(htmlspecialchars($rev['comment'])); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

</body>
</html>