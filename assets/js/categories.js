// =============================================================
// Categories page interactions.
// =============================================================

const iconInput = document.getElementById('cat_icon');
const parentSelect = document.getElementById('cat_parent');

// 1. Icon picker: tapping an emoji puts it in the Icon box.
document.querySelectorAll('.icon-picker button').forEach(function (button) {
    button.addEventListener('click', function () {
        iconInput.value = button.dataset.icon;
        // Show which one is chosen.
        document.querySelectorAll('.icon-picker button').forEach(function (b) { b.classList.remove('is-chosen'); });
        button.classList.add('is-chosen');
    });
});

// 2. When a parent is chosen, the type comes from the parent,
//    so select that type and hide the choice (only when adding;
//    when editing, the type is already fixed).
const typeChoice = document.querySelector('.segmented');
const typeFollows = document.getElementById('type-follows');

function syncType() {
    if (!typeChoice) {
        return;
    }
    const chosen = parentSelect.options[parentSelect.selectedIndex];
    const parentType = chosen.dataset.type;   // undefined for "Nothing: it's a main category"

    if (parentType) {
        document.getElementById('type_' + parentType).checked = true;
    }
    typeChoice.hidden = Boolean(parentType);
    typeFollows.hidden = !parentType;
}

parentSelect.addEventListener('change', syncType);
syncType();   // also run once when the page opens
