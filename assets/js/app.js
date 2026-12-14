// =============================================================
// Small interactions used on every logged-in page.
// =============================================================

// 1. Flash message ("Transaction saved."): fade it out after 4 seconds.
const flashBox = document.querySelector('.flash');
if (flashBox) {
    setTimeout(function () {
        flashBox.classList.add('is-hiding');
        // Remove it from the page once the fade (in style.css) has finished.
        flashBox.addEventListener('transitionend', function () { flashBox.remove(); });
    }, 4000);
}

// 2. Ask before deleting. Any form with data-confirm="..." shows that
//    question first; choosing Cancel stops the form being sent.
document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
        }
    });
});
