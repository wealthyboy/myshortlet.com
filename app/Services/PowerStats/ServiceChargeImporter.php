<?php

namespace App\Services\PowerStats;

use App\Support\UtilityStats;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class ServiceChargeImporter
{
    private $portal;

    public function __construct(PowerImporter $portal)
    {
        $this->portal = $portal;
    }

    public function import(string $mode = 'manual'): int
    {
        $lock = Cache::lock('avm-service-charge-import', 3600);
        if (!$lock->get()) {
            throw new RuntimeException('Service Charge is already refreshing.');
        }
        try {
            $run = DB::table('service_charge_sync_runs')->insertGetId(['mode' => $mode, 'status' => 'running',
                'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $records = [];
            $message = 'Unable to sign in to the vendor. Check the shared Utility Stats credentials and connection settings.';
            try {
                $endpoint = config('power_stats.service_charge_url');
                if (!is_string($endpoint) || $endpoint === '') throw new RuntimeException('Missing endpoint.');
                $client = $this->portal->authenticatedClient($endpoint);
                $size = min(500, max(1, (int) config('power_stats.page_size', 500)));
                $maxPages = max(1, (int) config('power_stats.max_pages', 1000));
                $pages = null;
                $expected = null;
                for ($page = 1; $pages === null || $page <= $pages; $page++) {
                    $message = 'Service Charge download failed or returned incomplete data on page '.$page.'. Refresh again after checking the vendor.';
                    $response = $client->get($endpoint, [
                        'query' => ['grid_id' => 'list2', '_search' => 'false', 'rows' => $size,
                            'jqgrid_page' => $page, 'sidx' => 'acctid asc, transid', 'sord' => 'asc'],
                        'headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'],
                        'allow_redirects' => false,
                    ]);
                    if ($response->getStatusCode() !== 200) throw new RuntimeException('Unexpected vendor status.');
                    $data = json_decode((string) $response->getBody(), true, 64, JSON_THROW_ON_ERROR);
                    $reportedPages = filter_var($data['total'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $maxPages]]);
                    $reportedRecords = filter_var($data['records'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $size * $maxPages]]);
                    if ($reportedPages === false || $reportedRecords === false || !is_array($data['rows'] ?? null)
                        || (isset($data['page']) && (int) $data['page'] !== $page)
                        || ($pages !== null && ($reportedPages !== $pages || $reportedRecords !== $expected))
                        || ($reportedRecords > 0 && ($reportedPages < 1 || !$data['rows']))
                        || count($data['rows']) > $size) {
                        throw new RuntimeException('Inconsistent jqGrid response.');
                    }
                    $pages = $reportedPages;
                    $expected = $reportedRecords;
                    foreach ($data['rows'] as $raw) {
                        if (!is_array($raw)) throw new RuntimeException('Invalid transaction row.');
                        $record = $this->normalise($raw);
                        if (isset($records[$record['transid']])) throw new RuntimeException('Repeated row in page feed.');
                        $records[$record['transid']] = $record;
                    }
                }
                if (count($records) !== $expected) throw new RuntimeException('The vendor row count did not match.');

                $message = 'The download completed but the transactions could not be saved. No partial import was applied.';
                DB::transaction(function () use ($records, $run) {
                    foreach (array_chunk($records, 50) as $chunk) {
                        DB::table('service_charge_transactions')->upsert($chunk, ['transid'], [
                            'acctid', 'apartment_key', 'description', 'credit', 'debit', 'balance', 'inputedby', 'tstamp', 'raw_record', 'updated_at',
                        ]);
                    }
                    DB::table('service_charge_sync_runs')->where('id', $run)->update([
                        'status' => 'completed', 'records_seen' => count($records), 'message' => null,
                        'finished_at' => now(), 'updated_at' => now(),
                    ]);
                });
                return count($records);
            } catch (Throwable $error) {
                DB::table('service_charge_sync_runs')->where('id', $run)->update(['status' => 'failed',
                    'records_seen' => count($records), 'message' => $message, 'finished_at' => now(), 'updated_at' => now()]);
                // Do not propagate underlying HTTP exceptions, request bodies or vendor responses.
                throw new RuntimeException($message);
            }
        } finally {
            $lock->release();
        }
    }

    private function normalise(array $raw): array
    {
        $row = $raw['cell'] ?? $raw;
        if (!is_array($row)) throw new RuntimeException('Invalid vendor transaction.');
        $id = trim((string) ($row['transid'] ?? ''));
        $account = trim((string) ($row['acctid'] ?? ''));
        $date = trim((string) ($row['tstamp'] ?? ''));
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date);
        if (!preg_match('/\A[0-9]{1,64}\z/', $id) || $account === '' || strlen($account) > 100
            || !isset($row['description']) || !is_string($row['description'])
            || !$parsed || $parsed->format('Y-m-d H:i:s') !== $date
            || !array_key_exists('inputedby', $row) || ($row['inputedby'] !== null && (!is_scalar($row['inputedby']) || strlen((string) $row['inputedby']) > 255))) {
            throw new RuntimeException('Invalid vendor transaction fields.');
        }
        return [
            'transid' => $id, 'acctid' => $account, 'apartment_key' => UtilityStats::normalized($account),
            'description' => $row['description'], 'credit' => $this->money($row['credit'] ?? null),
            'debit' => $this->money($row['debit'] ?? null), 'balance' => $this->money($row['balance'] ?? null),
            'inputedby' => $row['inputedby'], 'tstamp' => $date,
            'raw_record' => json_encode($raw, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ];
    }

    private function money($value): string
    {
        $number = is_numeric($value) || is_string($value) ? trim((string) $value) : '';
        if (!preg_match('/\A-?(?:[0-9]+|[0-9]{1,3}(?:,[0-9]{3})+)(?:\.[0-9]{1,2})?\z/', $number)) {
            throw new RuntimeException('Invalid vendor amount.');
        }
        $number = str_replace(',', '', $number);
        if (strlen(ltrim(explode('.', $number)[0], '-0')) > 16) throw new RuntimeException('Vendor amount exceeds capacity.');
        return $number;
    }
}
