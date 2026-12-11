// Odbrojavanje za kviz s vremenskim ograničenjem. Pravo vrijeme mjeri poslužitelj;
// ovo je samo prikaz i automatska predaja kada vrijeme istekne.
(function () {
    var box = document.getElementById('quiz-timer');
    var form = document.getElementById('quiz-form');
    if (!box || !form) {
        return;
    }
    var remaining = parseInt(box.getAttribute('data-remaining'), 10) || 0;
    var label = box.querySelector('strong');
    var end = Date.now() + remaining * 1000;

    function tick() {
        var left = Math.max(0, Math.round((end - Date.now()) / 1000));
        label.textContent = Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
        if (left <= 30) {
            box.classList.add('timer-low');
        }
        if (left === 0) {
            clearInterval(timer);
            form.removeAttribute('data-confirm'); // bez pitanja za potvrdu
            form.submit();
        }
    }
    var timer = setInterval(tick, 500);
    tick();
})();
