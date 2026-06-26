<?php
require_once 'db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.html');
    exit;
}

$admin_id = $_SESSION['user_id'];

// 處理核心動作：新增、修改、刪除書籍 (升級支援圖片上傳)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // ─── 處理圖片上傳的共用函式 ───
    $image_path = null;
    if (isset($_FILES['book_image']) && $_FILES['book_image']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['book_image']['tmp_name'];
        $fileName = $_FILES['book_image']['name'];
        $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        
        // 限制圖片格式
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if (in_array($fileExtension, $allowedExtensions)) {
            // 用時間戳加上亂數重新命名檔案，防止重複名稱覆蓋
            $newFileName = time() . '_' . md5(rand()) . '.' . $fileExtension;
            $uploadFileDir = 'uploads/';
            $dest_path = $uploadFileDir . $newFileName;
            
            if(move_uploaded_file($fileTmpPath, $dest_path)) {
                $image_path = $dest_path; // 成功取得圖片相對路徑
            }
        }
    }

    // 動作 1：新增書籍
    if ($action === 'add') {
        $title = trim($_POST['title']);
        $author = trim($_POST['author']);
        $isbn = trim($_POST['isbn']);
        $category = trim($_POST['category']);
        $pub_year = intval($_POST['pub_year']);
        $language = trim($_POST['language']);
        $stock = intval($_POST['stock']);
        $description = trim($_POST['description']);

        try {
            $stmt = $pdo->prepare("INSERT INTO books (title, author, isbn, category, pub_year, language, stock, description, image_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$title, $author, $isbn, $category, $pub_year, $language, $stock, $description, $image_path]);
            
            $log = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target) VALUES (?, '新增書籍(含圖片)', ?)");
            $log->execute([$admin_id, "書名: $title (ISBN: $isbn)"]);

            echo "<script>alert('書籍上架成功！'); window.location.href='admin_book.php';</script>";
            exit;
        } catch (PDOException $e) {
            echo "<script>alert('新增失敗：ISBN 可能重複！');</script>";
        }
    }

    // 動作 2：編輯書籍資訊
    if ($action === 'edit') {
        $id = intval($_POST['id']);
        $title = trim($_POST['title']);
        $author = trim($_POST['author']);
        $category = trim($_POST['category']);
        $pub_year = intval($_POST['pub_year']);
        $language = trim($_POST['language']);
        $stock = intval($_POST['stock']);
        $description = trim($_POST['description']);
        
        // 抓取原本的舊圖片路徑
        $oldImgStmt = $pdo->prepare("SELECT image_path FROM books WHERE id = ?");
        $oldImgStmt->execute([$id]);
        $old_image = $oldImgStmt->fetchColumn();

        // 如果這次有上傳新圖片，就用新的；沒有，就保持原樣
        if ($image_path === null) {
            $image_path = $old_image;
        } else {
            // 如果原本有舊圖片檔案，可以順便刪掉釋放空間
            if ($old_image && file_exists($old_image)) {
                unlink($old_image);
            }
        }

        $stmt = $pdo->prepare("UPDATE books SET title = ?, author = ?, category = ?, pub_year = ?, language = ?, stock = ?, description = ?, image_path = ? WHERE id = ?");
        $stmt->execute([$title, $author, $category, $pub_year, $language, $stock, $description, $image_path, $id]);

        $log = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target) VALUES (?, '修改書籍與圖片', ?)");
        $log->execute([$admin_id, "書名: $title (ID: $id)"]);

        echo "<script>alert('書籍資料更新成功！'); window.location.href='admin_book.php';</script>";
        exit;
    }

    // 動作 3：刪除書籍
    if ($action === 'delete') {
        $id = intval($_POST['id']);
        
        // 刪除時順便把實體圖片刪除
        $get = $pdo->prepare("SELECT title, image_path FROM books WHERE id = ?");
        $get->execute([$id]);
        $bookData = $get->fetch();
        
        if ($bookData['image_path'] && file_exists($bookData['image_path'])) {
            unlink($bookData['image_path']);
        }

        $stmt = $pdo->prepare("DELETE FROM books WHERE id = ?");
        $stmt->execute([$id]);

        $log = $pdo->prepare("INSERT INTO admin_logs (admin_id, action, target) VALUES (?, '刪除書籍', ?)");
        $log->execute([$admin_id, "書名: " . $bookData['title'] . " (ID: $id)"]);

        echo "<script>alert('書籍已成功從館藏移除！'); window.location.href='admin_book.php';</script>";
        exit;
    }
}

// 獲取所有書籍清單
$books = $pdo->query("SELECT * FROM books ORDER BY id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-TW">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>書籍管理中心 - 智慧圖書管理系統</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-900 text-slate-100 min-h-screen flex flex-col">

    <nav class="bg-slate-800 border-b border-slate-700 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 h-16 flex justify-between items-center">
            <div class="text-xl font-bold text-emerald-400 tracking-wider">圖書管理系統核心後台</div>
            <div class="flex items-center space-x-6 font-medium">
                <a href="admin.php" class="text-slate-300 hover:text-emerald-400 transition">主控台</a>
                <a href="admin_book.php" class="text-emerald-400">書籍管理</a>
                <a href="admin_users.php" class="text-slate-300 hover:text-emerald-400 transition">帳號管理</a>
                <a href="overdue_report.php" class="text-slate-300 hover:text-emerald-400 transition">逾期報表</a>
                <a href="admin_notice.php" class="text-slate-300 hover:text-emerald-400 transition">公告管理</a>
                <a href="admin_logs.php" class="text-slate-300 hover:text-emerald-400 transition">操作日誌</a>
                <span class="text-slate-600">|</span>
                <a href="logout.php" class="text-rose-400 hover:text-rose-500 text-sm">安全登出</a>
            </div>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto px-6 py-8 flex-grow w-full space-y-6">
        <div class="flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">📚 館藏書籍增刪查改</h1>
                <p class="text-slate-400 text-xs mt-1">管理全館書籍資料、ISBN 紀錄與即時庫存變更</p>
            </div>
            <button onclick="openAddModal()" class="bg-emerald-500 hover:bg-emerald-600 text-slate-900 font-bold px-4 py-2.5 rounded-xl transition text-sm shadow-md">
                ＋ 上架新書
            </button>
        </div>

        <div class="bg-slate-800 border border-slate-700 rounded-2xl overflow-hidden shadow-xl">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-slate-700/50 text-slate-300 font-semibold border-b border-slate-700">
                            <th class="p-4 w-20">書封縮圖</th>
                            <th class="p-4">書籍名稱</th>
                            <th class="p-4">作者</th>
                            <th class="p-4">ISBN</th>
                            <th class="p-4">分類</th>
                            <th class="p-4 text-center">剩餘庫存</th>
                            <th class="p-4 text-right">管理操作</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-700/60 text-slate-300">
                        <?php if (empty($books)): ?>
                            <tr><td colspan="7" class="p-8 text-center text-slate-500">當前圖書館內沒有任何書籍紀錄。</td></tr>
                        <?php else: ?>
                            <?php foreach ($books as $b): ?>
                                <tr class="hover:bg-slate-700/30 transition">
                                    <td class="p-4">
                                        <?php if($b['image_path'] && file_exists($b['image_path'])): ?>
                                            <img src="<?php echo $b['image_path']; ?>" class="w-10 h-14 object-cover rounded shadow-md border border-slate-600">
                                        <?php else: ?>
                                            <div class="w-10 h-14 bg-gradient-to-br from-indigo-600 to-purple-600 rounded flex items-center justify-center text-[10px] text-white/70 shadow-sm">無圖</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4 font-bold text-slate-100 max-w-xs truncate"><?php echo htmlspecialchars($b['title']); ?></td>
                                    <td class="p-4 text-slate-400"><?php echo htmlspecialchars($b['author']); ?></td>
                                    <td class="p-4 font-mono text-xs"><?php echo htmlspecialchars($b['isbn']); ?></td>
                                    <td class="p-4 text-xs"><span class="bg-slate-700 text-slate-300 px-2 py-0.5 rounded"><?php echo htmlspecialchars($b['category']); ?></span></td>
                                    <td class="p-4 text-center">
                                        <span class="font-bold <?php echo $b['stock'] > 0 ? 'text-emerald-400' : 'text-rose-400'; ?>"><?php echo $b['stock']; ?></span>
                                    </td>
                                    <td class="p-4 text-right space-x-2 whitespace-nowrap">
                                        <button onclick='openEditModal(<?php echo json_encode($b); ?>)' class="bg-blue-500/10 hover:bg-blue-500 text-blue-400 hover:text-white px-2.5 py-1 rounded-lg text-xs font-semibold transition border border-blue-500/30">
                                            編輯
                                        </button>
                                        <form action="admin_book.php" method="POST" class="inline-block" onsubmit="return confirm('您確定要永久刪除此書籍嗎？此操作將不可復原！');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $b['id']; ?>">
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

    <div id="bookModal" class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="bg-slate-800 border border-slate-700 rounded-3xl max-w-lg w-full shadow-2xl overflow-hidden transform transition duration-300">
            <div class="p-6 space-y-4">
                <div class="flex justify-between items-center">
                    <h3 id="modalTitle" class="text-xl font-bold text-slate-100">＋ 上架新館藏書籍</h3>
                    <button onclick="closeModal()" class="text-slate-400 hover:text-slate-200 font-bold text-lg outline-none">✕</button>
                </div>
                
                <form action="admin_book.php" method="POST" enctype="multipart/form-data" class="space-y-4 text-sm">
                    <input type="hidden" name="action" id="formAction" value="add">
                    <input type="hidden" name="id" id="bookId">
                    
                    <div class="grid grid-cols-2 gap-4">
                        <div class="col-span-2">
                            <label class="block text-xs font-semibold text-slate-400 mb-1">書籍名稱</label>
                            <input type="text" name="title" id="bookTitle" required class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">作者</label>
                            <input type="text" name="author" id="bookAuthor" required class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">ISBN 碼</label>
                            <input type="text" name="isbn" id="bookIsbn" required class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">分類</label>
                            <input type="text" name="category" id="bookCategory" placeholder="例如：資訊工程" class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">出版年份</label>
                            <input type="number" name="pub_year" id="bookPubYear" class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">語系</label>
                            <input type="text" name="language" id="bookLanguage" value="繁體中文" class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 mb-1">初始庫存量</label>
                            <input type="number" name="stock" id="bookStock" value="1" required class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition">
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs font-semibold text-slate-400 mb-1">上傳書籍圖片 (支援 JPG, PNG, WEBP)</label>
                            <input type="file" name="book_image" id="bookImage" class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-300 outline-none focus:border-emerald-500 transition text-xs file:mr-4 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-slate-700 file:text-slate-200 hover:file:bg-slate-600">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-400 mb-1">書籍詳細內容簡介</label>
                        <textarea name="description" id="bookDescription" rows="2" class="w-full px-3 py-2 bg-slate-900 border border-slate-700 rounded-xl text-slate-200 outline-none focus:border-emerald-500 transition"></textarea>
                    </div>

                    <div class="pt-2 flex gap-3">
                        <button type="button" onclick="closeModal()" class="flex-grow bg-slate-700 hover:bg-slate-600 text-slate-300 font-semibold py-2 rounded-xl transition">
                            取消關閉
                        </button>
                        <button type="submit" class="flex-grow bg-emerald-500 hover:bg-emerald-600 text-slate-900 font-bold py-2 rounded-xl transition">
                            儲存變更並同步
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function openAddModal() {
            document.getElementById('formAction').value = 'add';
            document.getElementById('modalTitle').innerText = '＋ 上架新館藏書籍';
            document.getElementById('bookId').value = '';
            document.getElementById('bookTitle').value = '';
            document.getElementById('bookAuthor').value = '';
            document.getElementById('bookIsbn').value = '';
            document.getElementById('bookIsbn').disabled = false;
            document.getElementById('bookCategory').value = '';
            document.getElementById('bookPubYear').value = '2026';
            document.getElementById('bookLanguage').value = '繁體中文';
            document.getElementById('bookStock').value = '1';
            document.getElementById('bookDescription').value = '';
            document.getElementById('bookImage').value = ''; // 清空上傳暫存
            document.getElementById('bookModal').classList.remove('hidden');
        }

        function openEditModal(book) {
            document.getElementById('formAction').value = 'edit';
            document.getElementById('modalTitle').innerText = '✏️ 編輯館藏書籍資料';
            document.getElementById('bookId').value = book.id;
            document.getElementById('bookTitle').value = book.title;
            document.getElementById('bookAuthor').value = book.author;
            document.getElementById('bookIsbn').value = book.isbn;
            document.getElementById('bookIsbn').disabled = true;
            document.getElementById('bookCategory').value = book.category;
            document.getElementById('bookPubYear').value = book.pub_year;
            document.getElementById('bookLanguage').value = book.language;
            document.getElementById('bookStock').value = book.stock;
            document.getElementById('bookDescription').value = book.description;
            document.getElementById('bookImage').value = ''; // 清空上傳暫存
            document.getElementById('bookModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('bookModal').classList.add('hidden');
        }
    </script>
</body>
</html>