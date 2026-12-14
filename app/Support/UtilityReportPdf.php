<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class UtilityReportPdf
{
    public static function render(array $data): string
    {
        $disk = Storage::disk('local');
        $attachments = [];
        foreach (['billRows', 'dieselRows', 'miscRows', 'estimatedBillRows'] as $key) {
            foreach ($data[$key] as $row) {
                foreach (UtilityExpenseReceipts::forExpense($row) as $file) {
                    if (UtilityExpenseReceipts::previewType($file) === 'pdf' && $disk->exists($file['path'])) {
                        $attachments[$file['path']] = $disk->path($file['path']);
                    }
                }
            }
        }
        if (!$attachments) {
            return self::report($data, []);
        }

        $finder = new ExecutableFinder();
        $info = $finder->find('pdfinfo', null, ['/usr/bin', '/usr/local/bin']);
        $merge = $finder->find('pdfunite', null, ['/usr/bin', '/usr/local/bin']);
        if (!$info || !$merge) {
            Log::warning('PDF receipt pages could not be appended because Poppler is unavailable.');

            return self::report($data, []);
        }

        $appendable = array_filter($attachments, static function (string $path) use ($info): bool {
            try {
                $process = new Process([$info, $path], null, ['LC_ALL' => 'C'], null, 15);
                $process->run();
                $metadata = $process->getOutput();

                return $process->isSuccessful()
                    && preg_match('/^Pages:\s+[1-9][0-9]*\s*$/m', $metadata)
                    && preg_match('/^Encrypted:\s+no\s*$/m', $metadata);
            } catch (ExceptionInterface) {
                return false;
            }
        });

        $report = self::report($data, $appendable);
        if (!$appendable) {
            return $report;
        }

        try {
            return self::append($merge, $report, array_values($appendable));
        } catch (RuntimeException | ExceptionInterface) {
            Log::warning('PDF receipt pages could not be appended. Original receipt links were kept.');

            return self::report($data, []);
        }
    }

    private static function report(array $data, array $appended): string
    {
        return app('dompdf.wrapper')->loadView('admin.power-stats.pdf', $data + ['appendedPdfReceipts' => $appended])
            ->setPaper('a4', 'landscape')->output();
    }

    private static function append(string $merge, string $report, array $attachments): string
    {
        $input = null;
        $output = null;
        try {
            $input = tempnam(sys_get_temp_dir(), 'avm-pdf-');
            $output = tempnam(sys_get_temp_dir(), 'avm-pdf-');
            if (!$input || !$output || file_put_contents($input, $report) !== strlen($report)) {
                throw new RuntimeException('Could not prepare the utility report PDF.');
            }

            (new Process([$merge, $input, ...$attachments, $output], null, null, null, 60))->mustRun();
            $contents = file_get_contents($output);
            if (!$contents || !str_starts_with($contents, '%PDF-')) {
                throw new RuntimeException('Could not read the combined utility report PDF.');
            }

            return $contents;
        } finally {
            foreach ([$input, $output] as $path) {
                if ($path && is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
}
