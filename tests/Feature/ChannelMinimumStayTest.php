<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Channex\MinimumStayController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ChannelMinimumStayTest extends TestCase
{
    public function test_only_an_explicit_all_selection_can_send_a_property_wide_rule(): void
    {
        config([
            'services.channexpro.base_url' => 'https://channexpro.example',
            'services.channexpro.restrictions_key' => 'restrictions-test',
            'services.channexpro.restrictions_property_id' => 1,
        ]);
        Http::fake(['https://channexpro.example/*' => Http::response(['publication' => 'queued'], 201)]);
        $controller = app(MinimumStayController::class);
        $data = ['channel' => 'Expedia', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31', 'min_stay_arrival' => 14];
        try {
            $controller->store(Request::create('/', 'POST', $data));
            $this->fail('A missing apartment selection must not target the whole property.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('room_type_id', $e->errors());
        }
        Http::assertNothingSent();
        foreach (['23', 'all'] as $selection) {
            $controller->store(Request::create('/', 'POST', $data + ['room_type_id' => $selection]));
            Http::assertSent(fn ($request) => $request->url() === 'https://channexpro.example/api/v1/properties/1/arrival-minimums'
                && $request->hasHeader('Authorization', 'Bearer restrictions-test')
                && array_key_exists('room_type_id', $request->data())
                && $request->data()['room_type_id'] === ($selection === 'all' ? null : 23)
                && $request->data()['min_stay_arrival'] === 14);
        }
        $controller->store(Request::create('/', 'POST', array_merge($data, [
            'channel' => 'all', 'room_type_id' => '23', 'expected_channels' => ['Expedia', 'BookingCom'],
        ])));
        Http::assertSent(fn ($request) => $request->data()['channel'] === 'all'
            && $request->data()['expected_channels'] === ['Expedia', 'BookingCom'] && $request->data()['room_type_id'] === 23);
    }
    public function test_rule_reversal_and_retry_use_the_scoped_channexpro_api(): void
    {
        config([
            'services.channexpro.base_url' => 'https://channexpro.example',
            'services.channexpro.restrictions_key' => 'restrictions-test',
            'services.channexpro.restrictions_property_id' => 1,
        ]);
        Http::fake(['https://channexpro.example/*' => Http::response(['publication' => 'queued'], 202)]);
        $controller = app(MinimumStayController::class);
        $controller->destroy(42);
        $controller->publish(43);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && $request->url() === 'https://channexpro.example/api/v1/properties/1/arrival-minimums/42'
            && $request->hasHeader('Authorization', 'Bearer restrictions-test'));
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://channexpro.example/api/v1/properties/1/arrival-minimums/43/publish'
            && $request->hasHeader('Authorization', 'Bearer restrictions-test'));
    }
}
