<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class UtilityExpenseReceipts
{
    public const MAX_FILES = 10;
    public const MAX_UPLOAD_MB = 20;
    private const FILE_RULES = 'file|mimes:pdf,jpg,jpeg,png|max:'.(self::MAX_UPLOAD_MB * 1024);
    public const LIST_RULE = 'nullable|array|max:'.self::MAX_FILES;
    public const REQUIRED_LIST_RULE = 'required|array|min:1|max:'.self::MAX_FILES;
    public const FILE_RULE = 'required|'.self::FILE_RULES;
    public const OPTIONAL_FILE_RULE = 'nullable|'.self::FILE_RULES;

    public static function forExpense(?object $expense): array
    {
        if (empty($expense->receipt_path)) {
            return [];
        }

        return array_merge(
            [['path' => $expense->receipt_path, 'name' => $expense->receipt_name ?: 'receipt']],
            json_decode($expense->receipt_attachments ?? '[]', true) ?? []
        );
    }

    public static function links(string $kind, object $expense): array
    {
        $links = [];
        foreach (self::forExpense($expense) as $index => $file) {
            $route = $kind === 'diesel' ? 'admin.utility-stats.receipt' : 'admin.utility-stats.expenses.receipt';
            $parameters = ['id' => $expense->id] + ($kind === 'diesel' ? [] : ['kind' => $kind]);
            if ($index) {
                $parameters['attachment'] = $index;
            }
            $type = self::previewType($file);
            $links[] = [
                'name' => $file['name'],
                'url' => route($route, $parameters),
                'preview_url' => $type ? route($route, $parameters + ['preview' => 1]) : null,
                'preview_type' => $type,
            ];
        }

        return $links;
    }

    public static function previewType(array $file): ?string
    {
        foreach ([$file['path'], $file['name']] as $name) {
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($extension === 'pdf') {
                return 'pdf';
            }
            if (in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
                return 'image';
            }
        }

        return null;
    }

    public static function store(array $uploads, array &$storedPaths, array $existing = [], string $field = 'receipts'): array
    {
        if (count($uploads) + count($existing) > self::MAX_FILES) {
            throw ValidationException::withMessages([$field => 'An entry can have up to '.self::MAX_FILES.' receipts.']);
        }
        if (array_sum(array_map(static fn (UploadedFile $file) => $file->getSize(), $uploads)) > self::MAX_UPLOAD_MB * 1024 * 1024) {
            throw ValidationException::withMessages([$field => 'Receipts must be '.self::MAX_UPLOAD_MB.' MB or less per upload.']);
        }

        foreach ($uploads as $file) {
            $path = $file->store('utility-stats/expense-receipts', 'local');
            abort_unless($path, 500, 'Unable to save receipt.');
            $storedPaths[] = $path;
            $existing[] = ['path' => $path, 'name' => mb_substr($file->getClientOriginalName(), 0, 255)];
        }

        if (!$existing) {
            return [];
        }

        return [
            'receipt_path' => $existing[0]['path'],
            'receipt_name' => $existing[0]['name'],
            'receipt_attachments' => count($existing) > 1
                ? json_encode(array_slice($existing, 1), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)
                : null,
        ];
    }
}
