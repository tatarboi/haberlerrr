<?php
// Bu betik uzun sürebilir, sunucu limitlerini ayarlayalım.
set_time_limit(300); // 5 dakika
ini_set('display_errors', 1);
error_reporting(E_ALL);
date_default_timezone_set('Europe/Istanbul');

/**
 * Bir OPML dosyasındaki RSS feed'lerini okur.
 */
function get_rss_feeds_from_opml($file) {
    if (!file_exists($file)) return [];
    $feeds = [];
    $xml = simplexml_load_file($file);
    if (!$xml) return [];
    $outlines = $xml->xpath('//outline[@xmlUrl]');
    foreach ($outlines as $outline) {
        $feeds[] = [ 'title' => (string)$outline['title'], 'url' => (string)$outline['xmlUrl'] ];
    }
    return $feeds;
}

/**
 * Verilen RSS feed'lerini paralel olarak çeker ve haberleri veritabanına kaydeder.
 */
function fetch_and_save_feeds(PDO $pdo, array $feeds, string $category, ?string $keyword = null) {
    $multi_handle = curl_multi_init();
    $handles = [];

    foreach ($feeds as $index => $feed) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $feed['url']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'HaberTakipBot/1.2');
        curl_multi_add_handle($multi_handle, $ch);
        $handles[$index] = $ch;
    }

    $running = null;
    do { 
        curl_multi_exec($multi_handle, $running); 
        curl_multi_select($multi_handle); 
    } while ($running > 0);

    $new_article_count = 0;
    $stmt = $pdo->prepare("
        INSERT OR IGNORE INTO articles (title, url, source, summary, image_url, category, published_date)
        VALUES (:title, :url, :source, :summary, :image_url, :category, :published_date)
    ");

    foreach ($handles as $index => $ch) {
        $content = curl_multi_getcontent($ch);
        $source_name = $feeds[$index]['title'];
        if (!$content) continue;

        try {
            $rss = @simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NOCDATA);
            if ($rss === false) continue;
            
            $items = isset($rss->channel->item) ? $rss->channel->item : (isset($rss->entry) ? $rss->entry : []);

            foreach ($items as $item) {
                $title = (string)$item->title;
                $description = (string)$item->description;
                if(empty($description)) $description = (string)$item->summary;

                if ($keyword && stripos($title, $keyword) === false && stripos($description, $keyword) === false) {
                    continue;
                }
                
                $link = isset($item->link['href']) ? (string)$item->link['href'] : (string)$item->link;
                if (empty($link)) continue; // URL yoksa haberi atla
                
                $image = null;
                $namespaces = $item->getNamespaces(true);
                if (isset($namespaces['media'])) {
                    $media = $item->children($namespaces['media']);
                    if (isset($media->content)) $image = (string)$media->content->attributes()->url;
                }
                if (!$image && isset($item->enclosure) && strpos($item->enclosure['type'], 'image') !== false) {
                    $image = (string)$item->enclosure['url'];
                }
                if (!$image && !empty($description)) {
                    preg_match('/<img[^>]+src="([^">]+)"/', $description, $matches);
                    if (isset($matches[1])) $image = $matches[1];
                }
                
                $published_str = isset($item->pubDate) ? (string)$item->pubDate : (isset($item->updated) ? (string)$item->updated : 'now');
                $published_date = date('Y-m-d H:i:s', strtotime($published_str));
                
                $stmt->execute([
                    ':title' => $title,
                    ':url' => $link,
                    ':source' => $source_name,
                    ':summary' => mb_strimwidth(strip_tags($description), 0, 150, "..."),
                    ':image_url' => $image,
                    ':category' => $category,
                    ':published_date' => $published_date
                ]);

                if ($stmt->rowCount() > 0) {
                    $new_article_count++;
                }
            }
        } catch (Exception $e) { 
            // Bir RSS kaynağı hatalıysa diğerlerini etkilemeden devam et
            continue; 
        }
        curl_multi_remove_handle($multi_handle, $ch);
    }
    curl_multi_close($multi_handle);
    return $new_article_count;
}


// --- ANA İŞLEM ---
echo "Haberler veritabanına kaydediliyor...<br>";

try {
    $pdo = new PDO('sqlite:samsunhaber.db');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Yerel Haberleri Çek ve Kaydet
    $local_feeds = get_rss_feeds_from_opml('samsun.opml');
    $count_local = fetch_and_save_feeds($pdo, $local_feeds, 'yerel');
    echo "$count_local yeni yerel haber eklendi.<br>";

    // Ulusal Haberleri Çek ve Kaydet
    $national_feeds = get_rss_feeds_from_opml('rss.opml');
    $count_national = fetch_and_save_feeds($pdo, $national_feeds, 'ulusal', 'samsun');
    echo "$count_national yeni ulusal haber eklendi.<br>";

    echo "İşlem tamamlandı!";

} catch (PDOException $e) {
    die("Veritabanı bağlantı hatası: " . $e->getMessage());
}
?>