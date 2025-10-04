<?php
$db_file = 'samsunhaber.db';
try {
    $pdo = new PDO('sqlite:' . $db_file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Veritabanı bağlantısı kurulamadı. Lütfen önce `db_setup.php` dosyasını çalıştırdığınızdan emin olun. Hata: " . $e->getMessage());
}


// --- FİLTRELEME VE SAYFALAMA AYARLARI ---
$items_per_page = 20;

// Sayfa numarasını al
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $items_per_page;

// Arama terimini al
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';

// Kategori filtresini al
$valid_categories = ['yerel', 'ulusal'];
$category_filter = isset($_GET['category']) && in_array($_GET['category'], $valid_categories) ? $_GET['category'] : null;

// --- VERİTABANI SORGULARINI OLUŞTURMA ---
$params = [];
$where_clauses = [];

// Arama için WHERE koşulu
if ($search_term) {
    $where_clauses[] = "title LIKE :search";
    $params[':search'] = '%' . $search_term . '%';
}

// Kategori için WHERE koşulu
if ($category_filter) {
    $where_clauses[] = "category = :category";
    $params[':category'] = $category_filter;
}

// WHERE koşullarını birleştir
$where_sql = '';
if (!empty($where_clauses)) {
    $where_sql = ' WHERE ' . implode(' AND ', $where_clauses);
}

// Toplam haber sayısını bul
$count_sql = "SELECT COUNT(id) FROM articles" . $where_sql;
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_items = $count_stmt->fetchColumn();
$total_pages = ceil($total_items / $items_per_page);


// Mevcut sayfa için haberleri çek
$articles_sql = "SELECT * FROM articles" . $where_sql . " ORDER BY published_date DESC LIMIT :limit OFFSET :offset";
$articles_stmt = $pdo->prepare($articles_sql);

// Parametreleri bağla (WHERE parametreleri + LIMIT/OFFSET)
foreach ($params as $key => &$val) {
    $articles_stmt->bindParam($key, $val);
}
$articles_stmt->bindValue(':limit', $items_per_page, PDO::PARAM_INT);
$articles_stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$articles_stmt->execute();
$articles = $articles_stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Samsun Haber Merkezi</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
      .category-badge { font-size: 0.75rem; }
  </style>
</head>
<body>
<div class="container py-4">
    <header class="text-center mb-4">
        <h1 class="display-5 fw-bold">📰 Samsun Haber Merkezi</h1>
        <p class="text-muted">Veritabanında filtrelenen <?php echo $total_items; ?> haber bulunuyor.</p>
    </header>

    <form method="GET" action="index.php" class="row mb-3">
        <div class="col-md-8 offset-md-2">
            <div class="input-group">
                <input type="hidden" name="category" value="<?php echo htmlspecialchars($category_filter ?? ''); ?>">
                <input type="text" name="search" class="form-control form-control-lg" placeholder="Haber başlığında ara..." value="<?php echo htmlspecialchars($search_term); ?>">
                <button class="btn btn-primary" type="submit">Ara</button>
            </div>
        </div>
    </form>
    
    <ul class="nav nav-pills justify-content-center mb-4">
      <li class="nav-item">
        <a class="nav-link <?php echo !$category_filter ? 'active' : ''; ?>" href="index.php">Tümü</a>
      </li>
      <li class="nav-item">
        <a class="nav-link <?php echo $category_filter == 'yerel' ? 'active' : ''; ?>" href="?category=yerel">Yerel Haberler</a>
      </li>
      <li class="nav-item">
        <a class="nav-link <?php echo $category_filter == 'ulusal' ? 'active' : ''; ?>" href="?category=ulusal">Ulusal Gündem</a>
      </li>
    </ul>

    <div class="row g-3">
        <?php if (empty($articles)): ?>
            <div class="col-12"><p class="alert alert-warning">Bu kriterlere uygun haber bulunamadı.</p></div>
        <?php else: ?>
            <?php foreach ($articles as $item): ?>
                <div class="col-12 news-card">
                    <article class="card">
                        <div class="row g-0">
                            <div class="col-md-3">
                                <img src="<?php echo htmlspecialchars($item['image_url'] ?: 'https://placehold.co/600x400/eeeeee/cccccc?text=Gorsel+Yok'); ?>" class="card-img-top h-100" style="object-fit: cover;" alt="<?php echo htmlspecialchars($item['title']); ?>">
                            </div>
                            <div class="col-md-9">
                                <div class="card-body">
                                    <h3 class="card-title fs-6 fw-bold">
                                        <a href="<?php echo htmlspecialchars($item['url']); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($item['title']); ?></a>
                                    </h3>
                                    <p class="card-text small text-secondary"><?php echo htmlspecialchars($item['summary']); ?></p>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span>
                                            <span class="badge bg-secondary fw-normal"><?php echo htmlspecialchars($item['source']); ?></span>
                                            <span class="badge <?php echo $item['category'] == 'yerel' ? 'bg-success' : 'bg-info'; ?> fw-normal category-badge"><?php echo ucfirst($item['category']); ?></span>
                                        </span>
                                        <time class="small text-muted"><?php echo date('d.m.Y H:i', strtotime($item['published_date'])); ?></time>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <nav aria-label="Page navigation" class="mt-4">
        <ul class="pagination justify-content-center">
            <?php $query_params = ['search' => $search_term, 'category' => $category_filter]; ?>
            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                <a class="page-link" href="?page=<?php echo $page - 1; ?>&<?php echo http_build_query($query_params); ?>">Önceki</a>
            </li>
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $i; ?>&<?php echo http_build_query($query_params); ?>"><?php echo $i; ?></a>
                </li>
            <?php endfor; ?>
            <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                <a class="page-link" href="?page=<?php echo $page + 1; ?>&<?php echo http_build_query($query_params); ?>">Sonraki</a>
            </li>
        </ul>
    </nav>
</div>
</body>
</html>