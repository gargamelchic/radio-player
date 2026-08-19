<?php
// public/index.php - Исправленная версия с автоматическим выбором сервера

// --- Включаем вывод ошибок для отладки ---
error_reporting(E_ALL);
ini_set('display_errors', 1);

// --- Параметры фильтрации из URL ---
$country = $_GET['country'] ?? '';
$tag = $_GET['tag'] ?? '';
$limit = 20;

// --- Функция для получения списка серверов через DNS ---
function getRadioBrowserServers() {
    // Получаем DNS-записи типа A (IPv4)
    $records = dns_get_record('all.api.radio-browser.info', DNS_A);
    $servers = [];
    
    foreach ($records as $record) {
        if (isset($record['ip'])) {
            // Делаем обратный DNS-запрос для получения имени сервера
            $hostname = gethostbyaddr($record['ip']);
            // Если обратное разрешение успешно и это не сам IP
            if ($hostname !== $record['ip']) {
                $servers[] = $hostname;
            }
        }
    }
    
    return $servers;
}

// --- Получаем список серверов ---
$serverNames = getRadioBrowserServers();

// Если DNS не сработал, используем запасной список зеркал
if (empty($serverNames)) {
    $serverNames = [
        'de1.api.radio-browser.info',
        'de2.api.radio-browser.info',
        'fi1.api.radio-browser.info',
        'nl1.api.radio-browser.info'
    ];
}

// --- Пробуем подключиться к каждому серверу ---
$stations = [];
$apiError = '';
$baseUrl = '';

foreach ($serverNames as $server) {
    $testUrl = 'https://' . $server . '/json/stations/search?limit=1';
    $context = stream_context_create(['http' => ['timeout' => 5]]);
    $testResponse = @file_get_contents($testUrl, false, $context);
    
    if ($testResponse !== false) {
        $baseUrl = 'https://' . $server;
        break;
    }
}

// Если ни один сервер не ответил
if (empty($baseUrl)) {
    $apiError = 'Не удалось подключиться к каталогу радиостанций. Попробуйте позже.';
} else {
    // --- Формируем запрос к API ---
    $apiUrl = $baseUrl . '/json/stations/search?limit=' . $limit . '&order=votes&reverse=true';
    
    if (!empty($country)) {
        $apiUrl .= '&countrycode=' . urlencode($country);
    }
    if (!empty($tag)) {
        $apiUrl .= '&tag=' . urlencode($tag);
    }
    
    $response = @file_get_contents($apiUrl);
    if ($response !== false) {
        $stations = json_decode($response, true);
        if (!is_array($stations)) {
            $stations = [];
        }
    } else {
        $apiError = 'Не удалось получить список станций. Попробуйте позже.';
    }
}

// --- Список стран и жанров для фильтров ---
$countries = [
    'DE' => 'Германия', 'GB' => 'Великобритания', 'US' => 'США',
    'FR' => 'Франция', 'IT' => 'Италия', 'ES' => 'Испания',
    'NL' => 'Нидерланды', 'RU' => 'Россия', 'AM' => 'Армения'
];
$tags = ['rock', 'pop', 'jazz', 'classical', 'electronic', 'hiphop', 'metal'];

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>🎵 Радио</title>
    <style>
        body { font-family: Arial; padding: 20px; background: #222; color: #eee; }
        .container { max-width: 800px; margin: 0 auto; }
        .filters { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; padding: 15px; background: #333; border-radius: 8px; }
        .filters select, .filters input { padding: 8px; border-radius: 4px; border: none; background: #555; color: #eee; }
        .filters button { padding: 8px 16px; border: none; border-radius: 4px; background: #e74c3c; color: #fff; cursor: pointer; }
        .filters button:hover { background: #c0392b; }
        .tag-btn { padding: 4px 12px; border-radius: 20px; border: 1px solid #555; background: transparent; color: #ccc; cursor: pointer; }
        .tag-btn.active { background: #e74c3c; border-color: #e74c3c; color: #fff; }
        audio { width: 100%; margin: 10px 0; }
        .station { display: flex; align-items: center; padding: 10px; background: #333; margin: 5px 0; border-radius: 4px; cursor: pointer; }
        .station:hover { background: #444; }
        .station .info { flex: 1; margin-left: 10px; }
        .station .name { font-weight: bold; }
        .station .meta { font-size: 12px; color: #888; }
        .station .bitrate { color: #4ecdc4; }
        .error { color: #e74c3c; padding: 20px; background: #2a1a1a; border-radius: 8px; text-align: center; }
        .debug { font-size: 11px; color: #666; margin-top: 20px; padding: 10px; background: #1a1a1a; border-radius: 4px; overflow: auto; max-height: 100px; }
    </style>
</head>
<body>
<div class="container">
    <h1>🎵 Интернет-радио</h1>

    <!-- Плеер -->
    <audio id="player" controls></audio>
    <div id="nowPlaying" style="margin-bottom:15px; color:#aaa;">Выберите станцию</div>

    <!-- Фильтры -->
    <form method="GET" class="filters">
        <select name="country">
            <option value="">Все страны</option>
            <?php foreach ($countries as $code => $name): ?>
                <option value="<?= $code ?>" <?= $country === $code ? 'selected' : '' ?>><?= $name ?></option>
            <?php endforeach; ?>
        </select>

        <input type="text" name="tag" placeholder="Жанр (rock, pop...)" value="<?= htmlspecialchars($tag) ?>">
        <button type="submit">🔍 Найти</button>
        <a href="?"><button type="button">Сброс</button></a>

        <div style="display:flex; flex-wrap:wrap; gap:5px; width:100%; margin-top:8px;">
            <?php foreach ($tags as $t): ?>
                <button type="submit" name="tag" value="<?= $t ?>" class="tag-btn <?= $tag === $t ? 'active' : '' ?>">#<?= $t ?></button>
            <?php endforeach; ?>
        </div>
    </form>

    <!-- Ошибка или список станций -->
    <?php if ($apiError): ?>
        <div class="error">⚠️ <?= $apiError ?></div>
    <?php elseif (empty($stations)): ?>
        <p>📻 Станций не найдено. Измените фильтры.</p>
    <?php else: ?>
        <?php foreach ($stations as $station): 
            $name = htmlspecialchars($station['name'] ?? 'Без названия');
            $url = $station['url_resolved'] ?? '';
            $countryName = htmlspecialchars($station['country'] ?? '');
            $bitrate = (int)($station['bitrate'] ?? 0);
            $tagsList = htmlspecialchars($station['tags'] ?? '');
        ?>
            <div class="station" data-url="<?= $url ?>" data-name="<?= $name ?>">
                <span>▶</span>
                <div class="info">
                    <div class="name"><?= $name ?></div>
                    <div class="meta">
                        <?= $countryName ?>
                        <?php if ($bitrate > 0): ?> · <?= $bitrate ?> kbps<?php endif; ?>
                        <?php if ($tagsList): ?> · <?= implode(', ', array_slice(explode(',', $tagsList), 0, 3)) ?><?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <p style="color:#666; font-size:12px; margin-top:10px;">Найдено: <?= count($stations) ?> станций</p>
    <?php endif; ?>
</div>

<script>
// --- Управление плеером ---
const player = document.getElementById('player');
const nowPlaying = document.getElementById('nowPlaying');

document.querySelectorAll('.station').forEach(el => {
    el.addEventListener('click', function() {
        const url = this.dataset.url;
        const name = this.dataset.name || 'Радиостанция';
        if (!url) {
            nowPlaying.textContent = '⚠️ Ссылка на поток отсутствует';
            return;
        }

        player.src = url;
        player.play().catch(() => {
            nowPlaying.textContent = '⚠️ Не удалось воспроизвести станцию';
        });
        nowPlaying.textContent = '🎵 ' + name;

        document.querySelectorAll('.station').forEach(s => s.style.borderLeft = 'none');
        this.style.borderLeft = '4px solid #e74c3c';
    });
});
</script>
</body>
</html>