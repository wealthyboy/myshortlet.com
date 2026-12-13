(function () {
    'use strict';

    const filters = document.getElementById('us-filter');
    const month = document.getElementById('us-month');
    const from = document.getElementById('us-from');
    const to = document.getElementById('us-to');
    const scope = document.getElementById('us-scope');
    const unit = document.getElementById('us-unit');
    const unitWrap = document.getElementById('us-unit-wrap');
    const preview = document.getElementById('us-preview-dialog');
    const frame = document.getElementById('us-preview-frame');
    const status = document.getElementById('us-preview-status');
    const openPdf = document.getElementById('us-open-preview');
    const save = document.getElementById('us-save-report');
    const saveButton = save.querySelector('button');
    const fields = save.querySelector('[data-us-preview-fields]');
    let currentRequest;
    let pdfUrl;

    month.addEventListener('change', () => {
        const [year, selectedMonth] = month.value.split('-').map(Number);
        if (!year || !selectedMonth) return;
        const last = new Date(year, selectedMonth, 0).getDate();
        from.value = month.value + '-01';
        to.value = month.value + '-' + last;
    });

    function toggleUnit() {
        const individual = scope.value === 'apartment';
        unitWrap.hidden = !individual;
        unit.required = individual;
        unit.disabled = !individual;
    }
    scope.addEventListener('change', toggleUnit);
    toggleUnit();

    function withFilters(url, data) {
        const result = new URL(url);
        result.search = new URLSearchParams(data).toString();
        return result;
    }

    // CSV export was removed from Create Report. Keep the preview handler active
    // even when optional report actions are absent.
    const csvLink = document.getElementById('us-csv');
    if (csvLink) {
        csvLink.addEventListener('click', event => {
            const link = event.currentTarget;
            link.href = withFilters(link.href, new FormData(filters)).href;
        });
    }

    document.getElementById('us-refresh').addEventListener('submit', event => {
        const button = event.currentTarget.querySelector('button');
        button.disabled = true;
        button.textContent = 'Refreshing…';
    });

    function resetPreview() {
        currentRequest?.abort();
        if (pdfUrl) URL.revokeObjectURL(pdfUrl);
        pdfUrl = null;
        frame.removeAttribute('src');
        frame.hidden = true;
        openPdf.removeAttribute('href');
        openPdf.hidden = true;
        save.hidden = true;
        saveButton.disabled = false;
        saveButton.textContent = 'Generate & Save PDF';
        fields.replaceChildren();
    }

    document.getElementById('us-preview-report').addEventListener('click', async () => {
        if (!filters.reportValidity()) return;
        if (from.value > to.value) {
            to.setCustomValidity('The end date must be on or after the start date.');
            to.reportValidity();
            to.setCustomValidity('');
            return;
        }

        resetPreview();
        const selection = new FormData(filters);
        const controller = new AbortController();
        currentRequest = controller;
        status.textContent = 'Preparing PDF preview…';
        preview.showModal();

        try {
            const response = await fetch(withFilters(preview.dataset.previewUrl, selection), {
                headers: {Accept: 'application/pdf, application/json;q=0.9'},
                redirect: 'error',
                signal: controller.signal,
            });
            if (!response.ok || !(response.headers.get('content-type') || '').includes('application/pdf')) {
                throw new Error('Unable to prepare the PDF preview.');
            }
            const pdf = await response.blob();
            if (controller.signal.aborted || !preview.open) return;

            pdfUrl = URL.createObjectURL(pdf);
            frame.src = pdfUrl;
            frame.hidden = false;
            openPdf.href = pdfUrl;
            openPdf.hidden = false;
            for (const [key, value] of selection.entries()) {
                const field = document.createElement('input');
                field.type = 'hidden';
                field.name = key;
                field.value = value;
                fields.append(field);
            }
            save.hidden = false;
            status.textContent = 'PDF preview ready.';
        } catch {
            if (!controller.signal.aborted && preview.open) {
                status.textContent = 'Could not load the PDF preview. Close this window and try again.';
            }
        }
    });

    preview.addEventListener('close', () => {
        if (!preview.open) resetPreview();
    });
    save.addEventListener('submit', event => {
        if (save.hidden || saveButton.disabled) {
            event.preventDefault();
            return;
        }
        saveButton.disabled = true;
        saveButton.textContent = 'Saving report…';
    });
}());
