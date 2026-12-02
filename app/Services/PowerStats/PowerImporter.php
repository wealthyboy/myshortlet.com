<?php
namespace App\Services\PowerStats;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PowerImporter
{
    public function import($mode = 'manual')
    {
        $run = DB::table('power_sync_runs')->insertGetId([
            'status'=>'running','mode'=>$mode,'started_at'=>now(),'created_at'=>now(),'updated_at'=>now()
        ]);
        $seen = 0; $saved = 0;
        try {
            $client = $this->authenticatedClient();
            $url = config('power_stats.history_url');
            $page = 1;
            $totalPages = null;
            $maxPages = (int) config('power_stats.max_pages', 1000);
            $pageSize = min(500, max(1, (int) config('power_stats.page_size', 500)));
            do {
                $response = $client->get($url, ['query'=>[
                    'grid_id'=>'list2', '_search'=>'false', 'nd'=>(string)round(microtime(true)*1000),
                    'rows'=>$pageSize, 'jqgrid_page'=>$page,
                    'sidx'=>'acctno asc, tokenid', 'sord'=>'desc'
                ], 'headers'=>['Accept'=>'application/json','X-Requested-With'=>'XMLHttpRequest']]);
                $payload = json_decode((string)$response->getBody(), true);
                if (!is_array($payload) || !isset($payload['rows']) || !is_array($payload['rows']) || !isset($payload['total'], $payload['records'])) {
                    throw new RuntimeException('Vending endpoint did not return valid jqGrid JSON; authentication may have expired.');
                }
                $pages = (int)$payload['total'];
                $records = (int)$payload['records'];
                if ($pages < 0 || $pages > $maxPages || $records < 0) {
                    throw new RuntimeException('Vending endpoint reported an unexpected page/record count.');
                }
                if ($totalPages === null) $totalPages = $pages;
                // If records were added while paging, allow total to grow, bounded by max_pages.
                $totalPages = max($totalPages, $pages);
                if ($page <= $totalPages && !$payload['rows'] && $records > 0) {
                    throw new RuntimeException('Unexpected empty vending page '.$page.'; refusing to mark import complete.');
                }
                foreach ($payload['rows'] as $row) {
                    if (!is_array($row) || empty($row['tokenid'])) {
                        throw new RuntimeException('Vending response contains a record without tokenid; stopped to prevent data loss.');
                    }
                    $seen++;
                    $this->saveVendingRow($row);
                    $saved++;
                }
                DB::table('power_sync_runs')->where('id',$run)->update([
                    'records_seen'=>$seen,'records_saved'=>$saved,'message'=>'Downloaded page '.$page.' of '.$totalPages,
                    'updated_at'=>now()
                ]);
                $page++;
            } while ($page <= $totalPages);
            DB::table('power_sync_runs')->where('id',$run)->update([
                'status'=>'completed','records_seen'=>$seen,'records_saved'=>$saved,
                'message'=>'Downloaded '.$seen.' records; existing token IDs were updated without duplication.',
                'finished_at'=>now(),'updated_at'=>now()
            ]);
            return $seen;
        } catch (\Throwable $e) {
            DB::table('power_sync_runs')->where('id',$run)->update([
                'status'=>'failed','message'=>substr($e->getMessage(),0,2000),
                'records_seen'=>$seen,'records_saved'=>$saved,'finished_at'=>now(),'updated_at'=>now()
            ]);
            throw $e;
        }
    }

    public function authenticatedClient(?string $endpoint = null)
    {
        $login = config('power_stats.login_url');
        $history = $endpoint ?? config('power_stats.history_url');
        $username = config('power_stats.username');
        $password = config('power_stats.password');
        if (!$username || !$password) throw new RuntimeException('Set POWER_STATS_USERNAME and POWER_STATS_PASSWORD in .env.');
        foreach ([$login, $history] as $url) {
            if (!filter_var($url, FILTER_VALIDATE_URL)) throw new RuntimeException('Invalid portal URL.');
            if (parse_url($url, PHP_URL_SCHEME) !== 'https' && !config('power_stats.allow_insecure_http')) {
                throw new RuntimeException('Vendor uses unencrypted HTTP. Set POWER_STATS_ALLOW_INSECURE_HTTP=true only if you accept this risk.');
            }
        }
        if (parse_url($login, PHP_URL_HOST) !== parse_url($history, PHP_URL_HOST)) {
            throw new RuntimeException('Login and vending hosts must match.');
        }
        $redirects = ['max'=>8];
        if ($endpoint !== null) {
            $origin = static function ($url) {
                $p = parse_url($url);
                return strtolower(($p['scheme'] ?? '').'://'.($p['host'] ?? '').':'.($p['port'] ?? (($p['scheme'] ?? '') === 'https' ? 443 : 80)));
            };
            if ($origin($login) !== $origin($endpoint)) throw new RuntimeException('Vendor login and endpoint must share an origin.');
            $redirects['on_redirect'] = static function ($request, $response, $uri) use ($origin, $login) {
                if ($origin((string) $uri) !== $origin($login)) throw new RuntimeException('Unexpected vendor redirect.');
            };
        }
        $client = new Client([
            'cookies'=>new CookieJar(), 'allow_redirects'=>$redirects,
            'timeout'=>45, 'connect_timeout'=>12, 'http_errors'=>true,
            'headers'=>['User-Agent'=>'AVM-PowerStats/1.0','Accept'=>'text/html,application/json']
        ]);
        $html = (string)$client->get($login)->getBody();
        $form = $this->loginForm($html, $login);
        if ($endpoint !== null && $origin($form['action']) !== $origin($login)) throw new RuntimeException('Unexpected vendor login form origin.');
        $fields = $form['fields'];
        $fields[config('power_stats.username_field') ?: $form['username_field']] = $username;
        $fields[config('power_stats.password_field') ?: $form['password_field']] = $password;
        $client->post($form['action'], ['form_params'=>$fields, 'headers'=>['Referer'=>$login]]);
        return $client;
    }

    private function loginForm($html, $baseUrl)
    {
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $forms = $dom->getElementsByTagName('form');
        $chosen = null;
        foreach ($forms as $form) {
            foreach ($form->getElementsByTagName('input') as $input) {
                if (strtolower($input->getAttribute('type')) === 'password') { $chosen=$form; break 2; }
            }
        }
        if (!$chosen) throw new RuntimeException('Login page did not contain a password form.');
        $fields = []; $userField = null; $passField = null;
        foreach ($chosen->getElementsByTagName('input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type'));
            if (!$name || in_array($type,['submit','button','image','file'],true)) continue;
            if ($type === 'password') $passField=$name;
            elseif (!$userField && in_array($type,['text','email',''],true)) $userField=$name;
            else $fields[$name]=$input->getAttribute('value');
        }
        if (!$passField || !$userField) throw new RuntimeException('Could not determine login input names; configure POWER_STATS_USERNAME_FIELD and POWER_STATS_PASSWORD_FIELD.');
        $action = $chosen->getAttribute('action');
        $action = $action ?: $baseUrl;
        // Only resolve relative form actions on the configured login host.
        if (!preg_match('#^https?://#i',$action)) {
            $parts=parse_url($baseUrl);
            $origin=$parts['scheme'].'://'.$parts['host'].(isset($parts['port'])?':'.$parts['port']:'');
            $path=$parts['path'] ?? '/';
            $action=$origin.($action[0]==='/'?$action:substr($path,0,strrpos($path,'/')+1).$action);
        }
        if (parse_url($action, PHP_URL_HOST) !== parse_url($baseUrl, PHP_URL_HOST)) throw new RuntimeException('Unexpected login action host.');
        return ['action'=>$action,'fields'=>$fields,'username_field'=>$userField,'password_field'=>$passField];
    }

    private function saveVendingRow(array $row)
    {
        $id = trim((string)$row['tokenid']);
        if (!preg_match('/^\d+$/',$id)) throw new RuntimeException('Invalid vending tokenid.');
        $date = trim((string)($row['transtime'] ?? ''));
        $dateTime = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date);
        if (!$dateTime || $dateTime->format('Y-m-d H:i:s') !== $date) throw new RuntimeException('Invalid transaction date for token '.$id);
        $account = trim((string)($row['acctno'] ?? ''));
        $meter = trim((string)($row['meterno'] ?? ''));
        $label = $account !== '' ? $account : ($meter !== '' ? $meter : 'Unmapped');
        // The upstream VIEW MORE HTML can refer to a previous row; never trust it.
        unset($row['VIEW MORE']);
        $data = [
            'account'=>$account ?: null, 'meter_number'=>$meter ?: null, 'external_label'=>$label,
            'amount'=>$this->number($row['amount_tendered'] ?? null),
            'cost'=>$this->number($row['cost_of_unit'] ?? null),
            'tariff'=>$this->number($row['rate'] ?? null),
            'kwh'=>$this->number($row['units_vended'] ?? null),
            'token_date'=>$date,
            'payment_ref'=>($row['paymt_reference'] ?? null) ?: null,
            'token'=>($row['vended_token'] ?? null) ?: null,
            'token_reference'=>($row['flw_ref'] ?? null) ?: null,
            'raw_fields'=>json_encode($row, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES),
            'imported_at'=>now(), 'updated_at'=>now()
        ];
        // Stable external token ID; preserves existing data on re-download.
        DB::table('power_transactions')->updateOrInsert(['source_key'=>hash('sha256','vendinghx:'.$id)],$data+['created_at'=>now()]);
    }

    private function number($value)
    {
        if ($value === null || $value === '') return null;
        $value = str_replace(',','',trim((string)$value));
        if (!is_numeric($value)) return null;
        return $value;
    }

    public function importCsv($path)
    {
        $fh = fopen($path, 'r');
        if (!$fh) throw new RuntimeException('Cannot open CSV.');
        $header = fgetcsv($fh);
        if (!$header) throw new RuntimeException('CSV has no header.');
        $header = array_map(function($v){return strtolower(trim(preg_replace('/[^a-z0-9]+/i','_',trim($v)),'_'));},$header);
        $count = 0;
        while (($cells = fgetcsv($fh)) !== false) {
            if (count($cells) !== count($header)) continue;
            $raw = array_combine($header,$cells);
            $get = function($names) use ($raw) {foreach($names as $name) if(isset($raw[$name]) && trim($raw[$name])!=='') return trim($raw[$name]);return null;};
            $label=$get(['external_label','unit','apartment','account']);
            $meter=$get(['meter_no','meter_number','meter']);
            $date=$get(['token_date','date','transaction_date']);
            $amount=$get(['amount','amo']);
            $cost=$get(['cost']);
            $reference=$get(['payment_ref','payment_reference','reference']);
            $token=$get(['token']);
            if (!$date || (!$reference && !$token && !$meter)) continue;
            $dateValue = strtotime($date);
            if (!$dateValue) continue;
            $fingerprint=hash('sha256',implode('|',[$reference,$meter,$date,$amount,$cost,$token]));
            $money=function($v){return $v===null?null:(float)str_replace([',','₦',' '],'',$v);};
            $data=['account'=>$get(['account']),'meter_number'=>$meter,'external_label'=>$label,'amount'=>$money($amount),'cost'=>$money($cost),'tariff'=>$money($get(['tariff'])),'kwh'=>$money($get(['kwh'])),'token_date'=>date('Y-m-d H:i:s',$dateValue),'payment_ref'=>$reference,'token'=>$token,'token_reference'=>$get(['token_r','token_reference']),'raw_fields'=>json_encode($raw),'imported_at'=>now(),'updated_at'=>now()];
            DB::table('power_transactions')->updateOrInsert(['source_key'=>$fingerprint],$data+['created_at'=>now()]);
            $count++;
        }
        fclose($fh);
        return $count;
    }
}
