<!-- src/View/player.php -->
<audio id="audio-player" controls></audio>

<ul>
<?php foreach ($stations as $station): ?>
    <li>
        <button class="play-button" data-url="<?= htmlspecialchars($station['url_resolved']) ?>">
            ▶ <?= htmlspecialchars($station['name']) ?>
        </button>
        (<?= $station['country'] ?>)
    </li>
<?php endforeach; ?>
</ul>

<script src="/script.js"></script>