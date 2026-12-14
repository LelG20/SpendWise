// =============================================================
// Transactions page: the Spending / Income switch decides which
// categories the Category list offers.
// =============================================================

const categorySelect = document.getElementById('tx_category');

function showCategoriesFor(type) {
    if (!categorySelect) {
        return;   // no form on the page (the user has no accounts yet)
    }
    categorySelect.querySelectorAll('optgroup').forEach(function (group) {
        const matches = group.dataset.type === type;
        group.hidden = !matches;
        group.disabled = !matches;   // disabled as well, so it can't be picked in browsers that ignore "hidden"
    });

    // If the chosen category belongs to the other type, clear it.
    const chosen = categorySelect.options[categorySelect.selectedIndex];
    if (chosen && chosen.parentElement.tagName === 'OPTGROUP' && chosen.parentElement.dataset.type !== type) {
        categorySelect.value = '';
    }
}

document.querySelectorAll('input[name="type"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
        showCategoriesFor(radio.value);
    });
});

// Run once when the page opens, for the type that is already ticked.
const ticked = document.querySelector('input[name="type"]:checked');
if (ticked) {
    showCategoriesFor(ticked.value);
}
