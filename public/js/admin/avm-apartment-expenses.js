(function () {
    'use strict';

    const panel = document.querySelector('[data-apartment-expenses]');
    if (!panel || typeof fetch !== 'function') return;

    const form = panel.querySelector('form');
    const items = form.querySelector('[data-expense-items]');
    const template = items.firstElementChild.cloneNode(true);
    const fields = form.querySelector('[data-expense-fields]');
    const add = form.querySelector('[data-expense-add]');
    const status = form.querySelector('[data-expense-status]');
    const rows = panel.querySelector('[data-expense-rows]');
    const total = panel.querySelector('[data-expense-total]');
    const number = new Intl.NumberFormat('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const money = value => '₦' + number.format(value);
    function renumber() {
        const children = Array.from(items.children);
        children.forEach((item, index) => {
            for (const input of item.querySelectorAll('[data-field]')) {
                input.name = 'items[' + index + '][' + input.dataset.field + ']';
            }
            item.querySelector('[data-expense-remove]').hidden = children.length === 1;
        });
        add.disabled = children.length >= 50;
    }
    add.hidden = false;
    add.addEventListener('click', () => {
        if (items.children.length >= 50) return;
        const item = template.cloneNode(true);
        items.append(item);
        renumber();
        item.querySelector('input').focus();
    });
    items.addEventListener('click', event => {
        if (!event.target.matches('[data-expense-remove]') || items.children.length < 2) return;
        event.target.closest('[data-expense-item]').remove();
        renumber();
        add.focus();
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (fields.disabled || !form.reportValidity()) return;
        const body = new FormData(form);
        fields.disabled = true;
        status.className = 'mt-2 mb-0';
        status.textContent = 'Saving expenses…';
        let message = 'Could not confirm the save. Check the saved expenses before trying again.';
        try {
            const response = await fetch(form.action, {
                method: 'POST', body, credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (response.status === 401 || response.status === 419 || response.redirected) {
                message = 'Your session expired. Sign in again before saving.';
                throw new Error(message);
            }
            const result = await response.json();
            if (!response.ok) {
                if (response.status === 422 && result.errors) message = Object.values(result.errors).flat().join(' ');
                throw new Error(message);
            }
            if (panel.hasAttribute('data-edit-report')) {
                window.location.reload();
                return;
            }
            rows.replaceChildren();
            for (const expense of result.rows) {
                const row = rows.insertRow();
                [expense.display_date || expense.expense_date, expense.description, money(expense.amount)].forEach(value => {
                    row.insertCell().textContent = value;
                });
            }
            total.textContent = money(result.total);
            items.replaceChildren(template.cloneNode(true));
            renumber();
            status.classList.add('text-success');
            status.textContent = result.message;
        } catch (_) {
            status.classList.add('text-danger');
            status.textContent = message;
        } finally {
            fields.disabled = false;
        }
    });
}());
