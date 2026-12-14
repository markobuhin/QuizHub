// Obrazac "Novi kviz": dodavanje i uklanjanje blokova pitanja te prikaz polja prema vrsti pitanja.
// Bez JavaScripta obrazac i dalje radi (jedno pitanje), a poslužitelj provjerava sve unose.
document.addEventListener('DOMContentLoaded', function () {
    var section = document.querySelector('[data-new-questions]');
    if (!section) {
        return;
    }
    var list = section.querySelector('[data-question-list]');
    var template = section.querySelector('[data-question-template]');
    var addButton = section.querySelector('[data-add-question]');
    var max = parseInt(section.getAttribute('data-max'), 10) || 30;
    var next = list.querySelectorAll('[data-question]').length;   // indeks za sljedeći novi blok

    function setup(block) {
        var type = block.querySelector('[data-question-type]');
        var choice = block.querySelector('[data-choice-block]');
        var fillIn = block.querySelector('[data-fillin-block]');
        function update() {
            var isFill = type.value === 'fill_in';
            choice.hidden = isFill;
            fillIn.hidden = !isFill;
        }
        type.addEventListener('change', update);
        update();

        block.querySelector('[data-remove-question]').addEventListener('click', function () {
            block.remove();
            refresh();
        });
    }

    function refresh() {
        var blocks = list.querySelectorAll('[data-question]');
        blocks.forEach(function (block, i) {
            block.querySelector('[data-question-number]').textContent = String(i + 1);
            block.querySelector('[data-remove-question]').hidden = blocks.length < 2;
        });
        addButton.hidden = blocks.length >= max;
    }

    addButton.addEventListener('click', function () {
        var html = template.innerHTML.replace(/__i__/g, String(next++));
        var holder = document.createElement('div');
        holder.innerHTML = html.trim();
        var block = holder.firstElementChild;
        list.appendChild(block);
        setup(block);
        refresh();
        block.querySelector('textarea').focus();
    });

    list.querySelectorAll('[data-question]').forEach(setup);
    refresh();
});
