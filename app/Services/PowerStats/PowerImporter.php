<?php
namespace App\Services\PowerStats;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PowerImporter
{
    public function import($mode = 'manual')
    {
        $run = DB::table('power_sync_runs')->insertGetId(['status'=>'running','mode'=>$mode,'started_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $seen = 0; $saved = 0;
        try {
            $username = config('power_stats.username'); $password = config('power_stats.password');
            $login = config('power_stats.login_url'); $history = config('power_stats.history_url');
            if (!$username || !$password) throw new RuntimeException('Power portal credentials have not been configured.');
            foreach ([$login, $history] as $url) {
                if (!filter_var($url, FILTER_VALIDATE_URL)) throw new RuntimeException('Invalid portal URL.');
                if (parse_url($url, PHP_URL_SCHEME) !== 'https' && !config('power_stats.allow_insecure_http')) {
                    throw new RuntimeException('The vendor portal uses HTTP. Explicitly enable insecure HTTP only after accepting the credential exposure risk or configure HTTPS.');
                }
            }
            // The portal uses a legacy login form and an iframe-based report. The actual
            // authenticated iframe URL / POST fields / paging protocol have not yet been
            // verified. Never mark a run successful or invent rows before confirming them.
            throw new RuntimeException('Portal connector pending: inspect authenticated login form, iframe source and transaction pagination before enabling automatic import. Manual CSV import is available.');
        } catch (\Throwable $e) {
            DB::table('power_sync_runs')->where('id',$run)->update(['status'=>'failed','message'=>substr($e->getMessage(),0,2000),'records_seen'=>$seen,'records_saved'=>$saved,'finished_at'=>now(),'updated_at'=>now()]);
            throw $e;
        }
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
