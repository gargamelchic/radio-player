// public/script.js
const audioElement = document.getElementById('audio-player');
const playButtons = document.querySelectorAll('.play-button');

playButtons.forEach(button => {
    button.addEventListener('click', function() {
        const streamUrl = this.dataset.url; // URL уже передан из PHP
        audioElement.src = streamUrl;
        audioElement.play();
    });
});