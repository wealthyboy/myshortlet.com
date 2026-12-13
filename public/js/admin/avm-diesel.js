(function () {
    'use strict';

    const form = document.querySelector('[data-us-diesel-form]');
    if (!form) return;

    const receipt = form.elements.receipt;
    const drop = form.querySelector('.us-drop');
    const preview = form.querySelector('[data-us-receipt-preview]');
    const filename = form.querySelector('[data-us-receipt-name]');
    const status = form.querySelector('[data-us-diesel-status]');
    const button = form.querySelector('button[type="submit"]');
    const rows = document.querySelector('[data-us-diesel-rows]');
    const number = new Intl.NumberFormat('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const money = value => '₦' + number.format(value);
    let previewUrl;

    function updatePreview() {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        preview.hidden = true;
        preview.removeAttribute('src');
        const file = receipt.files[0];
        filename.textContent = file ? file.name : '';
        if (file && /\.(jpe?g|png)$/i.test(file.name) && file.size <= 10 * 1024 * 1024) {
            previewUrl = URL.createObjectURL(file);
            preview.src = previewUrl;
            preview.hidden = false;
        }
    }

    preview.addEventListener('error', () => { preview.hidden = true; });
    receipt.addEventListener('change', updatePreview);
    drop.addEventListener('dragover', event => {
        event.preventDefault();
        if (!receipt.disabled) drop.classList.add('is-dragging');
    });
    drop.addEventListener('dragleave', () => { drop.classList.remove('is-dragging'); });
    drop.addEventListener('drop', event => {
        event.preventDefault();
        drop.classList.remove('is-dragging');
        if (!receipt.disabled && event.dataTransfer.files.length === 1) {
            try {
                receipt.files = event.dataTransfer.files;
                updatePreview();
            } catch (_) {
                filename.textContent = 'Select the receipt using the file picker.';
            }
        }
    });

    function addRow(purchase) {
        const row = rows.insertRow();
        row.dataset.date = purchase.purchase_date;
        row.dataset.id = purchase.id;
        [purchase.display_date || purchase.purchase_date, purchase.litres, money(purchase.total_cost), purchase.supplier].forEach(
            value => { row.insertCell().textContent = value == null ? '' : value; }
        );
        const cell = row.insertCell();
        if (purchase.receipt_url) {
            const link = document.createElement('a');
            link.href = purchase.receipt_url;
            link.textContent = 'Download receipt';
            cell.append(link);
        } else {
            cell.textContent = '—';
        }
        const empty = rows.querySelector('[data-us-diesel-empty]');
        if (empty) empty.remove();
        const next = Array.from(rows.rows).find(existing => existing !== row &&
            (existing.dataset.date < row.dataset.date ||
             (existing.dataset.date === row.dataset.date && Number(existing.dataset.id) < purchase.id)));
        rows.insertBefore(row, next || null);
    }

    function updateTotals(totals) {
        document.querySelectorAll('[data-us-diesel-total]').forEach(node => { node.textContent = money(totals.diesel); });
        document.querySelectorAll('[data-us-diesel-expenditure]').forEach(node => { node.textContent = money(totals.expenditure); });
        document.querySelectorAll('[data-us-diesel-balance]').forEach(node => {
            const balance = Math.round(Number(totals.balance) * 100) / 100;
            const label = balance < 0 ? 'Negative' : balance > 0 ? 'Positive' : 'Zero';
            node.textContent = (balance < 0 ? '−' : '') + money(Math.abs(balance)) + ' (' + label + ')';
            node.style.color = balance < 0 ? '#c0392b' : '#1e824c';
        });
    }

    if (typeof fetch !== 'function') return;
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (button.disabled) return;
        const data = new FormData(form);
        const inputs = Array.from(form.querySelectorAll('input:not([type="hidden"])'));
        inputs.forEach(input => { input.disabled = true; });
        button.disabled = true;
        status.className = 'mt-2 mb-0';
        status.textContent = 'Saving diesel purchase…';
        let message = 'Could not confirm the save. Check the purchase list before trying again.';
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: data, credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (response.status === 401 || response.status === 419 || response.redirected) {
                message = 'Your session expired. Sign in again before saving.';
                throw new Error(message);
            }
            if (response.status === 413) message = 'Receipt is too large. The limit is 10 MB.';
            const result = await response.json();
            if (!response.ok) {
                if (response.status === 422 && result.errors) message = Object.values(result.errors).flat().join(' ');
                throw new Error(message);
            }
            if (result.in_period) addRow(result.purchase);
            if (result.totals) updateTotals(result.totals);
            form.reset();
            updatePreview();
            status.classList.add('text-success');
            status.textContent = result.message;
        } catch (_) {
            status.classList.add('text-danger');
            status.textContent = message;
        } finally {
            inputs.forEach(input => { input.disabled = false; });
            button.disabled = false;
        }
    });
}());
