(function () {
    'use strict';

    if (typeof FormDataEvent !== 'function') return;

    const selector = 'input[data-grouped-number]';
    const numeric = document.createElement('input');
    numeric.type = 'number';

    const withoutCommas = value => value.replace(/,/g, '');
    const submissionValue = value => withoutCommas(value).replace(/\.$/, '');

    function format(input) {
        const raw = withoutCommas(input.value);
        if (!/^\d*(?:\.\d*)?$/.test(raw)) {
            input.setCustomValidity('Enter a number using a decimal point for fractions.');
            return;
        }

        const value = raw.startsWith('.') ? '0' + raw : raw;
        const formatted = value.replace(/^\d+/, digits => digits.replace(/\B(?=(\d{3})+(?!\d))/g, ','));
        if (formatted !== input.value) {
            const afterCaret = withoutCommas(input.value.slice(input.selectionStart)).length;
            const beforeCaret = value.length - afterCaret;
            let caret = 0;
            for (let count = 0; count < beforeCaret; caret++) {
                if (formatted[caret] !== ',') count++;
            }

            input.value = formatted;
            input.setSelectionRange(caret, caret);
        }

        numeric.min = input.min;
        numeric.max = input.max;
        numeric.step = input.step;
        numeric.value = submissionValue(value);
        input.setCustomValidity(value && !numeric.value ? 'Enter a valid number.' : numeric.validationMessage);
    }

    document.addEventListener('focusin', event => {
        const input = event.target;
        if (!input.matches(selector) || input.type !== 'number') return;

        input.type = 'text';
        format(input);
    });

    document.addEventListener('input', event => {
        if (event.target.matches(selector) && event.target.type === 'text') {
            format(event.target);
        }
    });

    // Native submissions and AJAX FormData requests both use the unformatted value.
    document.addEventListener('formdata', event => {
        for (const input of event.target.querySelectorAll(selector + '[type="text"]:enabled')) {
            if (event.formData.has(input.name)) {
                event.formData.set(input.name, submissionValue(input.value));
            }
        }
    }, true);
}());
