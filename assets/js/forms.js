// =============================================================
// Form validation for every <form data-validate> in the app.
//
// The rules live in the HTML itself (required, type="email",
// min="0.01", maxlength...). The browser already understands them
// through its "Constraint Validation API" (field.validity).
// This file only replaces the browser's pop-ups with our own
// messages under each field, and checks again as people type.
//
// Each field can set data-error="..." for a friendlier message;
// otherwise the browser's own wording is used.
//
// Two extra checks that HTML attributes can't express:
//   data-amount              money: a number above 0, up to 2 decimals ("1,240.50" is fine)
//   data-amount="zero-ok"    the same, but 0 is allowed too
//   data-different-from="id" must not have the same value as that other field
// PHP checks everything again on the server.
// =============================================================

document.querySelectorAll('form[data-validate]').forEach(function (form) {

    // Show our messages instead of the browser's pop-ups.
    form.noValidate = true;

    // Finds the message box under a field, or creates one.
    function errorBoxFor(field) {
        let box = document.getElementById(field.id + '-error');
        if (!box) {
            box = document.createElement('p');
            box.className = 'error';
            box.id = field.id + '-error';
            field.closest('.field').appendChild(box);
            // Link the message to the field so screen readers read it out.
            const described = field.getAttribute('aria-describedby') || '';
            field.setAttribute('aria-describedby', (described + ' ' + box.id).trim());
        }
        return box;
    }

    // Runs the two extra checks. setCustomValidity('') means "fine";
    // any other text marks the field invalid, just like a failed HTML rule.
    function customCheck(field) {
        let problem = '';

        if ('amount' in field.dataset && field.value.trim() !== '') {
            const text = field.value.replace(/,/g, '').trim();          // allow "1,240"
            const isNumber = /^\d{1,8}(\.\d{1,2})?$/.test(text);      // digits, optional .xx
            const zeroAllowed = field.dataset.amount === 'zero-ok';
            if (!isNumber || (!zeroAllowed && parseFloat(text) <= 0)) {
                problem = 'Not a valid amount';
            }
        }

        if (field.dataset.differentFrom) {
            const other = document.getElementById(field.dataset.differentFrom);
            if (field.value !== '' && other && field.value === other.value) {
                problem = 'Same as the other field';
            }
        }

        field.setCustomValidity(problem);
    }

    // Check one field and show or clear its message. Returns true if valid.
    function checkField(field) {
        customCheck(field);
        const message = field.validity.valid ? '' : (field.dataset.error || field.validationMessage);
        errorBoxFor(field).textContent = message;
        field.setAttribute('aria-invalid', message === '' ? 'false' : 'true');
        return message === '';
    }

    // The fields to check: everything the user fills in, inside a .field box.
    function fields() {
        return form.querySelectorAll('.field input:not([type="hidden"]):not([type="radio"]), .field select, .field textarea');
    }

    // On submit: check all fields; stop and focus the first problem.
    form.addEventListener('submit', function (event) {
        let firstProblem = null;
        fields().forEach(function (field) {
            if (!checkField(field) && firstProblem === null) {
                firstProblem = field;
            }
        });

        if (firstProblem !== null) {
            event.preventDefault();
            firstProblem.focus();
            return;
        }

        // Valid: disable the button so a double-click can't save twice.
        const button = form.querySelector('button[type="submit"]');
        if (button) {
            button.disabled = true;
            button.classList.add('is-busy');
        }
    });

    // When leaving a field that has something in it, check it.
    form.addEventListener('focusout', function (event) {
        const field = event.target;
        if (field.closest('.field') && field.value !== '') {
            checkField(field);
        }
    });

    // While fixing a field marked wrong, re-check it on every change.
    form.addEventListener('input', function (event) {
        const field = event.target;
        if (field.getAttribute('aria-invalid') === 'true') {
            checkField(field);
        }
        // Changing "From" can make "To" right or wrong, so re-check fields that compare to it.
        form.querySelectorAll('[data-different-from="' + field.id + '"]').forEach(function (other) {
            if (other.value !== '') {
                checkField(other);
            }
        });
    });
});
