<?php
// Veritabanı dosyasının adı
$db_file = 'samsunhaber.db';

try {
    // Veritabanı bağlantısını oluştur (dosya yoksa yaratır)
    $pdo = new PDO('sqlite:' . $db_file);
    // Hata modunu ayarla
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "Veritabanı bağlantısı başarılı.<br>";

    // Makaleleri saklamak için tablo oluşturma sorgusu
    // IF NOT EXISTS sayesinde tekrar çalıştırılsa bile hata vermez
    $sql = "
    CREATE TABLE IF NOT EXISTS articles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT NOT NULL,
        url TEXT NOT NULL UNIQUE,
        source TEXT NOT NULL,
        summary TEXT,
        image_url TEXT,
        category TEXT NOT NULL, -- 'yerel' veya 'ulusal'
        published_date DATETIME NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    );";

    // Sorguyu çalıştır
    $pdo->exec($sql);

    echo "Tablo 'articles' başarıyla oluşturuldu veya zaten mevcuttu.";

} catch (PDOException $e) {
    // Hata olursa mesajı göster
    die("Veritabanı hatası: " . $e->getMessage());
}
?>