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

// 3. Phone menu. On narrow screens the sidebar links are hidden behind
//    the hamburger button (style.css). Clicking it adds or removes the
//    "is-open" class on the sidebar, and aria-expanded tells screen
//    readers whether the menu is open.
const sidebar = document.querySelector('.side');
const menuButton = document.querySelector('.menu-btn');

function setMenu(open) {
    sidebar.classList.toggle('is-open', open);
    menuButton.setAttribute('aria-expanded', open ? 'true' : 'false');
    menuButton.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
}

if (sidebar && menuButton) {
    menuButton.addEventListener('click', function () {
        setMenu(!sidebar.classList.contains('is-open'));
    });

    // The Escape key closes the menu and puts focus back on the button.
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
            setMenu(false);
            menuButton.focus();
        }
    });
}
