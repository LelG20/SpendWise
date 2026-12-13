// =============================================================
// Sign-up form validation (runs in the browser).
// Catches mistakes instantly, before the form is sent.
// PHP checks everything again on the server, because JavaScript
// can be switched off or bypassed.
// =============================================================

const form = document.querySelector('#register-form');

// We show our own messages, so turn off the browser's pop-ups.
// This is set here rather than in the HTML so that, if JavaScript
// is off, the browser's own checks (required, minlength...) still work.
form.noValidate = true;

// One rule per field (keyed by the input's name).
// Each returns an error message, or '' if the value is fine.
const rules = {
    full_name(value) {
        if (value.trim() === '') return 'Enter your name.';
        if (value.trim().length < 2) return 'Your name must be at least 2 characters.';
        return '';
    },
    email(value) {
        if (value.trim() === '') return 'Enter your email address.';
        // Pattern: some text, @, some text, a dot, some text, with no spaces.
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.trim())) return 'Enter an email like name@example.com.';
        return '';
    },
    password(value) {
        if (value === '') return 'Enter a password.';
        if (value.length < 8) return 'Use at least 8 characters.';
        return '';
    },
    confirm_password(value) {
        if (value === '') return 'Type your password again.';
        if (value !== form.elements.password.value) return "The passwords don't match.";
        return '';
    },
};

// Check one field: show or clear its message. Returns true if it is valid.
function checkField(input) {
    const message = rules[input.name](input.value);
    document.getElementById(input.name + '-error').textContent = message;

    // aria-invalid tells screen readers the field has a problem,
    // and the CSS uses it to turn the border red.
    input.setAttribute('aria-invalid', message === '' ? 'false' : 'true');
    return message === '';
}

// 1. On submit: check every field. If any is wrong, stop the form
//    being sent and move the cursor to the first problem.
form.addEventListener('submit', function (event) {
    let firstProblem = null;

    for (const name in rules) {
        const input = form.elements[name];
        if (!checkField(input) && firstProblem === null) {
            firstProblem = input;
        }
    }

    if (firstProblem !== null) {
        event.preventDefault();
        firstProblem.focus();
    }
});

// 2. When leaving a field the person has typed in, check it.
//    (Empty fields are skipped so tabbing past them shows no errors.)
form.addEventListener('focusout', function (event) {
    const input = event.target;
    if (input.name in rules && input.value !== '') {
        checkField(input);
    }
});

// 3. While typing in a field already marked wrong, re-check it so the
//    message disappears the moment it is fixed.
form.addEventListener('input', function (event) {
    const input = event.target;
    if (input.getAttribute('aria-invalid') === 'true') {
        checkField(input);
    }
    // Changing the password can make "confirm password" right or wrong.
    const confirm = form.elements.confirm_password;
    if (input.name === 'password' && confirm.value !== '') {
        checkField(confirm);
    }
});
