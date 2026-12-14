@php
    $maxReceipts = \App\Support\UtilityExpenseReceipts::MAX_FILES;
    $maxUploadMb = \App\Support\UtilityExpenseReceipts::MAX_UPLOAD_MB;
@endphp
<div class="us-receipt-picker" data-us-receipt-picker data-max-receipts="{{ $maxReceipts }}" data-max-upload-mb="{{ $maxUploadMb }}">
    <input class="us-receipt-input" type="file" name="{{ $field ?? 'receipts[]' }}"
           accept=".pdf,.jpg,.jpeg,.png" id="{{ $inputId }}" multiple
           aria-describedby="{{ $inputId }}-help" @if(!empty($required)) required @endif>
    <label for="{{ $inputId }}" class="us-drop">
        <span>
            <strong>Upload receipts</strong><br>
            <small id="{{ $inputId }}-help" class="us-muted">Browse or drop PDF, JPG or PNG files. Up to {{ $maxReceipts }} receipts per entry, {{ $maxUploadMb }} MB per upload.</small>
        </span>
    </label>
    <ul data-us-receipt-list class="us-receipt-list" aria-live="polite" hidden></ul>
    <button type="button" class="btn btn-default btn-sm" data-us-receipt-clear hidden>Clear receipts</button>
</div>
