(function () {
    'use strict';

    const page = document.querySelector('.utility-stats');
    const miscItems = document.getElementById('us-misc-items');
    const miscTemplate = document.getElementById('us-misc-template');
    const receiptDialog = document.getElementById('us-receipt-dialog');
    const receiptTitle = document.getElementById('us-receipt-title');
    const receiptStatus = document.getElementById('us-receipt-status');
    const receiptImage = document.getElementById('us-receipt-image');
    const openReceipt = document.getElementById('us-open-receipt');
    const objectUrls = new WeakMap();
    const number = new Intl.NumberFormat('en-NG', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const money = value => '₦' + number.format(value);
    let nextIndex = 1;
    let mutationPending = false;

    const addMisc = document.getElementById('us-add-misc');
    if (addMisc) addMisc.addEventListener('click', () => {
        if (miscItems.children.length >= 100) return;
        miscItems.insertAdjacentHTML('beforeend', miscTemplate.innerHTML.replaceAll('__index__', String(nextIndex++)));
        addMisc.disabled = miscItems.children.length >= 100;
        miscItems.lastElementChild.querySelector('input').focus();
    });

    miscItems?.addEventListener('click', event => {
        const remove = event.target.closest('[data-us-remove-misc]');
        if (!remove) return;
        const item = remove.closest('.us-misc-item');
        const nextField = item.nextElementSibling?.querySelector('input');
        clearReceiptUrls(item.querySelector('.us-receipt-input'));
        item.remove();
        addMisc.disabled = false;
        (nextField || addMisc).focus();
    });

    function clearReceiptUrls(input) {
        for (const url of objectUrls.get(input) || []) URL.revokeObjectURL(url);
        objectUrls.delete(input);
    }

    function showReceiptStatus(message) {
        receiptStatus.textContent = message;
        receiptStatus.hidden = !message;
    }

    receiptImage.addEventListener('load', () => {
        if (!receiptDialog.open) return;
        receiptImage.hidden = false;
        openReceipt.hidden = false;
        showReceiptStatus('');
    });
    receiptImage.addEventListener('error', () => {
        if (!receiptDialog.open) return;
        showReceiptStatus('This image could not be opened.');
    });
    receiptDialog.addEventListener('close', () => {
        if (receiptDialog.open) return;
        receiptImage.removeAttribute('src');
        openReceipt.removeAttribute('href');
    });

    function showFiles(input) {
        const picker = input.closest('[data-us-receipt-picker]');
        const list = picker.querySelector('[data-us-receipt-list]');
        const clear = picker.querySelector('[data-us-receipt-clear]');
        const files = Array.from(input.files);
        clearReceiptUrls(input);
        list.replaceChildren();
        list.hidden = files.length === 0;
        clear.hidden = files.length === 0;

        let error = '';
        const maxCount = Number(picker.dataset.maxReceipts);
        const maxUploadMb = Number(picker.dataset.maxUploadMb);
        if (files.length > maxCount || files.reduce((size, file) => size + file.size, 0) > maxUploadMb * 1024 * 1024) {
            error = 'Select up to ' + maxCount + ' receipts, ' + maxUploadMb + ' MB per upload.';
        } else if (files.some(file => !/\.(pdf|jpe?g|png)$/i.test(file.name))) {
            error = 'Select PDF, JPG or PNG receipts.';
        }
        input.setCustomValidity(error);

        const urls = [];
        for (const file of files) {
            const item = document.createElement('li');
            if (!error && /\.(jpe?g|png)$/i.test(file.name)) {
                const url = URL.createObjectURL(file);
                urls.push(url);
                const thumbnail = document.createElement('button');
                thumbnail.type = 'button';
                thumbnail.className = 'us-receipt-thumb';
                thumbnail.dataset.usPreviewImage = file.name;
                thumbnail.dataset.imageUrl = url;
                thumbnail.setAttribute('aria-label', 'Preview ' + file.name);
                const image = document.createElement('img');
                image.alt = '';
                image.src = url;
                thumbnail.append(image);
                item.append(thumbnail);
            }
            if (!error && /\.pdf$/i.test(file.name)) {
                const url = URL.createObjectURL(new Blob([file], {type: 'application/pdf'}));
                urls.push(url);
                const preview = document.createElement('a');
                preview.href = url;
                preview.target = '_blank';
                preview.rel = 'noopener';
                preview.textContent = file.name;
                preview.setAttribute('aria-label', 'Preview PDF ' + file.name);
                item.append(preview);
            } else {
                item.append(file.name);
            }
            list.append(item);
        }
        if (urls.length) objectUrls.set(input, urls);

        if (error) {
            const item = document.createElement('li');
            item.className = 'text-danger';
            item.textContent = error;
            list.append(item);
        }
    }

    page.addEventListener('change', event => {
        if (event.target.matches('.us-receipt-input')) showFiles(event.target);
    });
    page.addEventListener('click', event => {
        const thumbnail = event.target.closest('[data-us-preview-image]');
        if (thumbnail) {
            event.preventDefault();
            const url = thumbnail.dataset.imageUrl || thumbnail.href;
            const name = thumbnail.dataset.usPreviewImage;
            receiptImage.hidden = true;
            openReceipt.hidden = true;
            receiptTitle.textContent = name;
            receiptImage.alt = 'Receipt image ' + name;
            showReceiptStatus('Loading image…');
            if (typeof receiptDialog.showModal === 'function') receiptDialog.showModal();
            else { window.open(url, '_blank', 'noopener'); return; }
            openReceipt.href = url;
            receiptImage.src = url;
            return;
        }

        const clear = event.target.closest('[data-us-receipt-clear]');
        if (!clear) return;
        const input = clear.closest('[data-us-receipt-picker]').querySelector('input');
        input.value = '';
        showFiles(input);
        input.focus();
    });
    page.addEventListener('dragover', event => {
        const drop = event.target.closest('.us-drop');
        if (!drop || !event.dataTransfer.types.includes('Files')) return;
        event.preventDefault();
        drop.classList.add('is-dragging');
    });
    page.addEventListener('dragleave', event => {
        const drop = event.target.closest('.us-drop');
        if (drop && !drop.contains(event.relatedTarget)) drop.classList.remove('is-dragging');
    });
    page.addEventListener('drop', event => {
        const drop = event.target.closest('.us-drop');
        if (!drop || !event.dataTransfer.files.length) return;
        event.preventDefault();
        drop.classList.remove('is-dragging');
        const input = document.getElementById(drop.htmlFor);
        if (input.disabled) return;
        try {
            input.files = event.dataTransfer.files;
            showFiles(input);
        } catch {
            input.click();
        }
    });

    function addExpenseRow(rows, html) {
        const template = document.createElement('template');
        template.innerHTML = html.trim();
        const row = template.content.firstElementChild;
        rows.querySelector('[data-us-expense-empty]')?.remove();
        const next = Array.from(rows.rows).find(existing => existing.dataset.date < row.dataset.date ||
            (existing.dataset.date === row.dataset.date && Number(existing.dataset.id) < Number(row.dataset.id)));
        rows.insertBefore(row, next || null);
    }

    function deleteExpenseRow(form, section, rows) {
        const row = form.closest('tr');
        row.querySelectorAll('.us-receipt-input').forEach(clearReceiptUrls);
        row.remove();
        if (!rows.rows.length) {
            const empty = section.querySelector('[data-us-empty-template]');
            rows.append(empty.content.cloneNode(true));
        }
    }

    async function attachReceipts(form, button) {
        const entry = form.closest('[data-us-receipt-entry]');
        const status = entry.querySelector('[data-us-receipt-upload-status]');
        const input = form.querySelector('.us-receipt-input');
        const picker = input.closest('[data-us-receipt-picker]');
        const clear = picker.querySelector('[data-us-receipt-clear]');
        const body = new FormData(form);
        const buttonLabel = button.textContent;
        mutationPending = true;
        input.disabled = clear.disabled = button.disabled = true;
        button.textContent = 'Attaching…';
        status.hidden = false;
        status.classList.remove('text-danger', 'text-success');
        status.textContent = 'Uploading receipts…';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body,
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                redirect: 'error',
            });
            if (response.status === 413) {
                throw new Error('The server rejected the upload size. Try attaching smaller files.');
            }
            if (response.status === 419) {
                throw new Error('Your session expired. Reload the report before attaching receipts.');
            }
            const json = (response.headers.get('content-type') || '').includes('application/json');
            const data = json ? await response.json() : null;
            if (!response.ok || typeof data?.receipts_html !== 'string') {
                throw new Error(data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message);
            }

            clearReceiptUrls(input);
            entry.querySelector('[data-us-saved-receipts]').innerHTML = data.receipts_html;
            status.classList.add('text-success');
            status.textContent = data.message;
            status.focus({preventScroll: true});
        } catch (error) {
            status.classList.add('text-danger');
            status.textContent = error instanceof TypeError || !error.message
                ? 'Could not confirm the upload. Reload the report and check for the receipt before trying again.'
                : error.message;
        } finally {
            input.disabled = clear.disabled = button.disabled = false;
            button.textContent = buttonLabel;
            mutationPending = false;
        }
    }

    page.addEventListener('submit', async event => {
        const form = event.target;
        const removing = form.matches('[data-us-delete]');
        const ajaxSave = form.matches('[data-us-save-expense]');
        const attaching = form.matches('[data-us-attach-receipts]');
        if (!removing && !ajaxSave && !attaching && !form.matches('[data-us-once]')) return;

        if (mutationPending || form.dataset.submitted) {
            event.preventDefault();
            return;
        }

        const button = event.submitter || form.querySelector('button[type="submit"]');
        if (attaching) {
            event.preventDefault();
            await attachReceipts(form, button);
            return;
        }

        const section = form.closest('[data-us-expense-section]');
        const name = section?.dataset.expenseName;

        if (removing && !window.confirm('Delete this ' + name + ' and its receipts?')) {
            event.preventDefault();
            return;
        }

        if (page.hasAttribute('data-edit-report') || (!removing && !ajaxSave)) {
            form.dataset.submitted = 'true';
            button.disabled = true;
            button.textContent = form.hasAttribute('data-us-report-save') ? 'Regenerating PDF…' : (removing ? 'Deleting…' : 'Saving…');
            return;
        }

        event.preventDefault();
        mutationPending = true;
        const body = new FormData(form);
        body.set('report_start_date', page.dataset.reportStart);
        body.set('report_end_date', page.dataset.reportEnd);
        body.set('report_draft', page.dataset.reportDraft);
        const controls = Array.from(form.querySelectorAll('input:not([type="hidden"]):enabled, button:enabled'));
        controls.forEach(control => { control.disabled = true; });
        const status = section.querySelector('[data-us-expense-status]');
        const rows = section.querySelector('[data-us-expense-rows]');
        const buttonLabel = button.textContent;
        button.textContent = removing ? 'Deleting…' : 'Saving…';
        status.classList.remove('text-danger', 'text-success');
        status.textContent = removing ? 'Deleting ' + name + '…' : 'Saving ' + name + '…';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body,
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                redirect: 'error',
            });
            if (response.status === 413) throw new Error('Upload is too large.');
            const json = (response.headers.get('content-type') || '').includes('application/json');
            const data = json ? await response.json() : null;
            if (!response.ok || !data?.totals) {
                throw new Error(data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message);
            }

            if (removing) {
                deleteExpenseRow(form, section, rows);
            } else {
                if (data.row_html) addExpenseRow(rows, data.row_html);
                form.reset();
                form.querySelectorAll('.us-receipt-input').forEach(showFiles);
            }
            page.querySelectorAll('[data-us-expense-total]').forEach(node => {
                node.textContent = money(data.totals[node.dataset.usExpenseTotal]);
            });
            status.classList.add('text-success');
            status.textContent = data.message;
        } catch (error) {
            status.classList.add('text-danger');
            status.textContent = error.message || 'Could not confirm the change. Check the expense list before trying again.';
        } finally {
            controls.forEach(control => { control.disabled = false; });
            button.textContent = buttonLabel;
            mutationPending = false;
        }
    });
}());
