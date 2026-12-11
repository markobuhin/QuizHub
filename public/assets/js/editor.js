// Rich text editor (Quill). Ako se biblioteka ne učita, ostaje obična textarea (stranica i dalje radi).
document.addEventListener('DOMContentLoaded', function () {
    var textarea = document.getElementById('content');
    if (!textarea || typeof Quill === 'undefined') {
        return;
    }
    var holder = document.createElement('div');
    holder.className = 'editor-holder';
    holder.innerHTML = textarea.value;           // vrijednost je već sanitizirana na poslužitelju
    textarea.parentNode.insertBefore(holder, textarea);
    textarea.style.display = 'none';

    var quill = new Quill(holder, {
        theme: 'snow',
        modules: { toolbar: [[{ header: [2, 3, false] }], ['bold', 'italic', 'underline'],
                             [{ list: 'ordered' }, { list: 'bullet' }], ['blockquote', 'link'], ['clean']] }
    });
    textarea.form.addEventListener('submit', function () {
        textarea.value = quill.root.innerHTML;   // poslužitelj ponovno sanitizira
    });
});
