document.addEventListener('DOMContentLoaded', function () {
    var textarea = document.getElementById('content');
    if (!textarea || typeof Quill === 'undefined') {
        return;
    }
    var holder = document.createElement('div');
    holder.className = 'editor-holder';
    holder.innerHTML = textarea.value;
    textarea.parentNode.insertBefore(holder, textarea);
    textarea.style.display = 'none';

    var quill = new Quill(holder, {
        theme: 'snow',
        modules: { toolbar: [[{ header: [2, 3, false] }], ['bold', 'italic', 'underline'],
                             [{ list: 'ordered' }, { list: 'bullet' }], ['blockquote', 'link'], ['clean']] }
    });
    textarea.form.addEventListener('submit', function () {
        textarea.value = quill.root.innerHTML;
    });
});
