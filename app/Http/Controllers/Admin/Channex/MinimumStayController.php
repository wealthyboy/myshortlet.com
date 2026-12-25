<?php

namespace App\Http\Controllers\Admin\Channex;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class MinimumStayController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user() && $request->user()->users_permission && User::userHasPermission(2), 403);
            return $next($request);
        });
    }

    private function call(string $method, string $suffix = '', array $data = []): array
    {
        $key = config('services.channexpro.restrictions_key');
        $property = config('services.channexpro.restrictions_property_id');
        $base = rtrim(config('services.channexpro.base_url'), '/');
        if (! $key || ! ctype_digit((string) $property) || strpos($base, 'https://') !== 0) {
            throw ValidationException::withMessages(['channel' => 'Configure the ChannexPro restrictions key and property ID first.']);
        }
        try {
            $response = Http::withToken($key)->acceptJson()->withoutRedirecting()->timeout(15)
                ->send($method, $base.'/api/v1/properties/'.$property.($method === 'GET' ? '/connected-otas' : '/arrival-minimums'.$suffix), $data ? ['json' => $data] : []);
        } catch (ConnectionException $e) {
            throw ValidationException::withMessages(['channel' => 'ChannexPro did not respond. Refresh the rules before retrying.']);
        }
        if ($response->status() === 422 && is_array($response->json('errors'))) {
            throw ValidationException::withMessages($response->json('errors'));
        }
        if (! $response->successful() || ($response->status() !== 204 && ! is_array($response->json()))) {
            throw ValidationException::withMessages(['channel' => 'Could not confirm the request. Check the property, key permissions and connection.']);
        }
        return $response->json() ?? [];
    }

    public function index()
    {
        return view('admin.channex.minimum_stays', $this->panel());
    }

    public function panel(): array
    {
        if (!auth()->user() || !auth()->user()->users_permission || !User::userHasPermission(2)) {
            return ['problem' => 'Apartment management permission is required to manage channel minimum stays.'];
        }
        try {
            $report = $this->call('GET');
            if (!isset($report['channels'], $report['rooms'], $report['data'], $report['today'])) {
                return ['problem' => 'The connected OTA list could not be verified.'];
            }
            $sourceId = (string) config('services.channexpro.ari_source_property_id');
            if ($sourceId !== '' && $sourceId !== (string) ($report['source_property_id'] ?? '')) {
                return ['problem' => 'The connected property does not match the AVM source property. Check the integration settings.'];
            }
        } catch (ValidationException $e) {
            return ['problem' => $e->validator->errors()->first()];
        }
        return compact('report');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'channel' => 'required|string|max:96',
            'expected_channels' => 'required_if:channel,all|array|min:1|max:100',
            'expected_channels.*' => 'string|distinct|max:96',
            'room_type_id' => ['required', 'regex:/^(all|[1-9][0-9]*)$/D'],
            'starts_on' => 'required|date_format:Y-m-d',
            'ends_on' => 'required|date_format:Y-m-d|after_or_equal:starts_on',
            'min_stay_arrival' => 'required|integer|min:1|max:65535',
        ]);
        $data['room_type_id'] = $data['room_type_id'] === 'all' ? null : (int) $data['room_type_id'];
        $data['name'] = $data['min_stay_arrival'].' nights · '.$data['channel'];
        return $this->submit('POST', '', $data);
    }

    public function destroy(int $rule)
    {
        return $this->submit('DELETE', '/'.$rule);
    }

    public function publish(int $rule)
    {
        return $this->submit('POST', '/'.$rule.'/publish');
    }

    private function submit(string $method, string $suffix, array $data = [])
    {
        $result = $this->call($method, $suffix, $data);
        return redirect()->back()->with('success',
            ($result['publication'] ?? null) === 'queued'
                ? 'Queued for Channex. Check the channel status and confirm delivery in the OTA calendar.'
                : 'Expired rule removed.');
    }
}
