// Prikazuje polja prema vrsti pitanja (ponuđeni odgovori ili nadopunjavanje).
document.addEventListener('DOMContentLoaded', function () {
    var select = document.getElementById('type');
    var choice = document.getElementById('choice-block');
    var fillIn = document.getElementById('fillin-block');
    if (!select || !choice || !fillIn) {
        return;
    }
    function update() {
        var isFill = select.value === 'fill_in';
        choice.style.display = isFill ? 'none' : '';
        fillIn.style.display = isFill ? '' : 'none';
    }
    select.addEventListener('change', update);
    update();
});
