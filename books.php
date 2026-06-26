<?php
// 1. 優先啟動 Session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 2. 引入資料庫連線
require_once 'db.php';

// 3. 權限檢查
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header('Location: login.html');
    exit;
}

// 4. 擷取動態選單資料
$categories = $pdo->query("SELECT DISTINCT category FROM books WHERE category IS NOT NULL AND category != ''")->fetchAll(PDO::FETCH_COLUMN);
$languages = $pdo->query("SELECT DISTINCT language FROM books WHERE language IS NOT NULL AND language != ''")->fetchAll(PDO::FETCH_COLUMN);

// 5. 取得當前 URL 參數
$current_search = $_GET['search'] ?? '';
$current_cat = $_GET['category'] ?? '';
$current_lang = $_GET['language'] ?? '';
$current_stock = $_GET['stock_status'] ?? '';

// 6. 建立複合式查詢
$queryStr = "SELECT * FROM books WHERE 1=1";
$params = [];

if (!empty($current_search)) {
    $search = '%' . $current_search . '%';
    $queryStr .= " AND (title LIKE ? OR author LIKE ? OR isbn LIKE ? OR description LIKE ?)";
    array_push($params, $search, $search, $search, $search);
}
if (!empty($current_cat)) {
    $queryStr .= " AND category = ?";
    $params[] = $current_cat;
}
if (!empty($current_lang)) {
    $queryStr .= " AND language = ?";
    $params[] = $current_lang;
}
if (!empty($current_stock)) {
    if ($current_stock === 'available') { $queryStr .= " AND stock > 0"; }
    elseif ($current_stock === 'empty') { $queryStr .= " AND stock = 0"; }
}

$queryStr .= " ORDER BY id DESC";

$stmt = $pdo->prepare($queryStr);
$stmt->execute($params);
$books = $stmt->fetchAll();

// 輔助函式：動態生成帶有所有目前條件的 URL 連結
function buildFilterUrl($changes = []) {
    $params = $_GET;
    foreach ($changes as $key => $value) {
        if ($value === null || $value === '') {
            unset($params[$key]);
        } else {
            $params[$key] = $value;
        }
    }
    return 'books.php?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>智慧館藏瀏覽 - 智慧圖書管理系統</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col antialiased">

    <nav class="bg-white/80 backdrop-blur-md shadow-sm border-b border-slate-100 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 h-16 flex justify-between items-center">
            <div class="text-xl font-extrabold text-indigo-600 tracking-wider flex items-center gap-2">
                <span>📚</span> 智慧圖書系統
            </div>
            <div class="flex items-center space-x-6 font-medium text-sm">
                <a href="user.php" class="text-slate-600 hover:text-indigo-600 transition">首頁</a>
                <a href="books.php" class="text-indigo-600 font-bold border-b-2 border-indigo-600 py-5">瀏覽與搜尋</a>
                <a href="my_account.php" class="text-slate-600 hover:text-indigo-600 transition">我的帳號</a>
                <span class="text-slate-300">|</span>
                <a href="logout.php" class="text-rose-500 hover:text-rose-700 font-semibold transition">登出</a>
            </div>
        </div>
    </nav>

    <div class="bg-white border-b border-slate-100 py-8 px-6">
        <div class="max-w-2xl mx-auto text-center space-y-3">
            <h1 class="text-2xl font-black text-slate-900 tracking-tight">探索全館藏書</h1>
            
            <form action="books.php" method="GET" class="relative flex items-center shadow-md rounded-2xl border border-slate-200/60 overflow-hidden bg-white group focus-within:ring-4 focus-within:ring-indigo-600/10 transition duration-300">
                <?php if(!empty($current_cat)): ?><input type="hidden" name="category" value="<?php echo htmlspecialchars($current_cat); ?>"><?php endif; ?>
                <?php if(!empty($current_lang)): ?><input type="hidden" name="language" value="<?php echo htmlspecialchars($current_lang); ?>"><?php endif; ?>
                <?php if(!empty($current_stock)): ?><input type="hidden" name="stock_status" value="<?php echo htmlspecialchars($current_stock); ?>"><?php endif; ?>

                <div class="absolute inset-y-0 left-4 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                </div>
                
                <input type="text" name="search" value="<?php echo htmlspecialchars($current_search); ?>" 
                       class="w-full pl-12 pr-28 py-3.5 bg-white text-slate-900 border-0 outline-none text-sm placeholder-slate-400" 
                       placeholder="輸入書名、作者或 ISBN 碼快速搜尋...">
                
                <button type="submit" class="absolute right-2 top-2 bottom-2 bg-indigo-600 hover:bg-indigo-700 text-white px-5 rounded-xl text-xs font-bold transition shadow-sm active:scale-[0.97]">
                    立即搜尋
                </button>
            </form>
        </div>
    </div>

    <main class="max-w-7xl mx-auto px-6 py-8 flex-grow w-full flex flex-col md:flex-row gap-8">
        
        <aside class="w-full md:w-64 space-y-6 h-fit sticky top-24">
            <div class="flex items-center justify-between pb-2 border-b border-slate-200/60">
                <h2 class="text-xs font-bold text-slate-400 uppercase tracking-widest flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path></svg>
                    條件篩選
                </h2>
                <?php if (!empty($current_cat) || !empty($current_lang) || !empty($current_stock) || !empty($current_search)): ?>
                    <a href="books.php" class="text-xs font-bold text-indigo-600 hover:text-indigo-800 transition">重設全部</a>
                <?php endif; ?>
            </div>

            <div class="space-y-2">
                <span class="block text-xs font-extrabold text-slate-800 tracking-wide">在庫狀態</span>
                <div class="bg-slate-200/70 p-1 rounded-xl grid grid-cols-3 text-center text-xs font-bold">
                    <a href="<?php echo buildFilterUrl(['stock_status' => null]); ?>" 
                       class="py-1.5 rounded-lg transition <?php echo $current_stock === '' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800'; ?>">
                        全部
                    </a>
                    <a href="<?php echo buildFilterUrl(['stock_status' => 'available']); ?>" 
                       class="py-1.5 rounded-lg transition <?php echo $current_stock === 'available' ? 'bg-white text-emerald-600 shadow-sm' : 'text-slate-500 hover:text-slate-800'; ?>">
                        有庫存
                    </a>
                    <a href="<?php echo buildFilterUrl(['stock_status' => 'empty']); ?>" 
                       class="py-1.5 rounded-lg transition <?php echo $current_stock === 'empty' ? 'bg-white text-amber-600 shadow-sm' : 'text-slate-500 hover:text-slate-800'; ?>">
                        需預約
                    </a>
                </div>
            </div>

            <div class="space-y-2.5">
                <span class="block text-xs font-extrabold text-slate-800 tracking-wide">書籍分類</span>
                <div class="flex flex-wrap gap-1.5">
                    <a href="<?php echo buildFilterUrl(['category' => null]); ?>" 
                       class="text-xs px-3 py-1.5 rounded-xl font-medium border transition duration-150 <?php echo $current_cat === '' ? 'bg-indigo-600 border-indigo-600 text-white font-bold shadow-sm shadow-indigo-600/10' : 'bg-white border-slate-200 text-slate-600 hover:border-slate-300 hover:bg-slate-50'; ?>">
                        全部分類
                    </a>
                    <?php foreach($categories as $cat): ?>
                        <a href="<?php echo buildFilterUrl(['category' => $cat]); ?>" 
                           class="text-xs px-3 py-1.5 rounded-xl font-medium border transition duration-150 <?php echo $current_cat === $cat ? 'bg-indigo-600 border-indigo-600 text-white font-bold shadow-sm shadow-indigo-600/10' : 'bg-white border-slate-200 text-slate-600 hover:border-slate-300 hover:bg-slate-50'; ?>">
                            <?php echo htmlspecialchars($cat); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="space-y-2.5">
                <span class="block text-xs font-extrabold text-slate-800 tracking-wide">主要語系</span>
                <div class="space-y-1">
                    <a href="<?php echo buildFilterUrl(['language' => null]); ?>" 
                       class="flex items-center justify-between text-xs px-3 py-2 rounded-xl transition <?php echo $current_lang === '' ? 'bg-indigo-50 text-indigo-700 font-bold' : 'text-slate-600 hover:bg-slate-100'; ?>">
                        <span>所有語言</span>
                        <?php if($current_lang === ''): ?>✨<?php endif; ?>
                    </a>
                    <?php foreach($languages as $lang): ?>
                        <a href="<?php echo buildFilterUrl(['language' => $lang]); ?>" 
                           class="flex items-center justify-between text-xs px-3 py-2 rounded-xl transition <?php echo $current_lang === $lang ? 'bg-indigo-50 text-indigo-700 font-bold' : 'text-slate-600 hover:bg-slate-100'; ?>">
                            <span><?php echo htmlspecialchars($lang); ?></span>
                            <?php if($current_lang === $lang): ?>
                                <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </aside>

        <section class="flex-grow">
            <div class="mb-5 flex justify-between items-center">
                <p class="text-sm text-slate-500">
                    目前共有 <span class="font-extrabold text-indigo-600 text-base"><?php echo count($books); ?></span> 本藏書符合條件
                </p>
            </div>

            <?php if(empty($books)): ?>
                <div class="bg-white rounded-2xl border border-slate-100 p-16 text-center shadow-sm flex flex-col items-center justify-center space-y-3">
                    <span class="text-4xl">📭</span>
                    <h4 class="font-bold text-slate-700 text-lg">找不到符合條件的書籍</h4>
                    <p class="text-slate-400 text-sm max-w-sm">請試著減少或重設左側的篩選條件。</p>
                    <a href="books.php" class="mt-2 text-sm font-semibold text-indigo-600 bg-indigo-50 px-4 py-2 rounded-xl transition">顯示全館藏書</a>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php foreach($books as $book): ?>
                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm flex flex-col justify-between hover:shadow-xl hover:-translate-y-1 transition duration-300 overflow-hidden group">
                            
                            <div>
                                <div class="w-full aspect-[3/4] bg-slate-100 relative overflow-hidden flex items-center justify-center border-b border-slate-100 p-3">
                                    <?php if(!empty($book['image_path']) && file_exists($book['image_path'])): ?>
                                        <img src="<?php echo htmlspecialchars($book['image_path']); ?>" class="w-full h-full object-contain drop-shadow-md group-hover:scale-105 transition duration-500" alt="Book Cover">
                                    <?php else: ?>
                                        <div class="w-full h-full bg-gradient-to-br from-indigo-500/5 to-purple-600/5 border-2 border-dashed border-slate-200 rounded-xl flex flex-col items-center justify-center text-indigo-600/40 p-4 text-center">
                                            <span class="text-4xl mb-2 opacity-60">📖</span>
                                            <span class="text-xs font-bold tracking-widest uppercase opacity-60">No Cover</span>
                                        </div>
                                    <?php endif; ?>

                                    <div class="absolute top-3 left-3 z-10">
                                        <span class="text-[10px] font-bold bg-slate-900/80 backdrop-blur-md text-white px-2 py-0.5 rounded-md shadow-sm">
                                            <?php echo htmlspecialchars($book['category'] ?? '未分類'); ?>
                                        </span>
                                    </div>
                                    
                                    <div class="absolute top-3 right-3 z-10">
                                        <?php if($book['stock'] > 0): ?>
                                            <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50/90 backdrop-blur-md px-2 py-0.5 rounded-md shadow-sm">
                                                可借閱 (<?php echo $book['stock']; ?>)
                                            </span>
                                        <?php else: ?>
                                            <span class="text-[10px] font-bold text-amber-700 bg-amber-50/90 backdrop-blur-md px-2 py-0.5 rounded-md shadow-sm">
                                                需預約
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="p-5 space-y-2">
                                    <h3 class="font-extrabold text-slate-900 text-base line-clamp-1 group-hover:text-indigo-600 transition duration-200" title="<?php echo htmlspecialchars($book['title']); ?>">
                                        <?php echo htmlspecialchars($book['title']); ?>
                                    </h3>
                                    <p class="text-xs font-medium text-slate-500">
                                        作者：<?php echo htmlspecialchars($book['author']); ?>
                                    </p>
                                    <p class="text-xs text-slate-400 line-clamp-2 leading-relaxed pt-1">
                                        <?php echo htmlspecialchars($book['description'] ?? '這個館藏暫時沒有提供詳細的簡介內容。'); ?>
                                    </p>
                                </div>
                            </div>

                            <div class="px-5 pb-5 pt-3 border-t border-slate-50 flex justify-between items-center bg-slate-50/50">
                                <span class="text-[11px] font-medium text-slate-400 font-mono">
                                    📅 <?php echo htmlspecialchars($book['pub_year'] ?? '-'); ?> 年
                                </span>
                                <a href="book_detail.php?id=<?php echo $book['id']; ?>" class="bg-white border border-slate-200 text-slate-700 hover:bg-indigo-600 hover:text-white hover:border-indigo-600 px-3.5 py-1.5 rounded-xl text-xs font-bold shadow-sm transition duration-200 flex items-center gap-1">
                                    詳細資訊 ➔
                                </a>
                            </div>

                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

</body>
</html>