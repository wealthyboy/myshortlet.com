<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Letters\LetterController;
use App\Http\Controllers\Admin\Letters\LetterheadController;
use App\Models\LetterheadSetting;
use App\Models\OfficialLetter;
use App\Support\LetterAssets;
use App\Support\LetterBody;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvmLettersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'letters_test', 'database.connections.letters_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('letters_test');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('system_settings', function (Blueprint $table) { $table->id(); });
        require_once database_path('migrations/2027_01_03_000001_create_avm_letters_tables.php');
        (new \CreateAvmLettersTables)->up();
        Storage::fake('avm_letters');
        $this->app->instance(\App\Http\ViewComposer\NavComposer::class, new class { public function compose($view) {} });
        $this->app->instance(\App\Http\Helper::class, new class { public function active_link(array $urls) { return ''; } });
    }

    private function settings(array $data = [])
    {
        return array_replace([
            'company_name' => 'Avenue Montaigne', 'address' => 'Lagos, Nigeria', 'email' => 'office@example.com',
            'phone' => '08000000000', 'signer_name' => 'AVM Manager', 'signer_title' => 'Manager',
            'top_mm' => 52, 'bottom_mm' => 32, 'side_mm' => 17,
        ], $data);
    }

    private function data(array $data = [])
    {
        return array_replace([
            'date' => '2027-01-03', 'recipient' => "Director\nExample Ltd\nLagos", 'subject' => 'Service notice',
            'body' => '<p>Dear Sir/Madam,</p><p><strong>Thank you</strong> for your support.</p>',
            'closing' => 'Yours faithfully,', 'show_signature' => 1, 'show_stamp' => 1,
        ], $data);
    }

    private function saveLetter(array $data = [])
    {
        (new LetterController)->store(Request::create('/', 'POST', $this->data($data)));
        return OfficialLetter::latest('id')->firstOrFail();
    }

    private function uploadSettings()
    {
        $request = Request::create('/', 'PUT', $this->settings(), [], [
            'letterhead_file' => UploadedFile::fake()->image('letterhead.png', 210, 297),
            'signature_file' => UploadedFile::fake()->image('signature.png', 120, 40),
            'stamp_file' => UploadedFile::fake()->image('stamp.png', 90, 90),
        ]);
        (new LetterheadController)->update($request);
        return LetterheadSetting::current();
    }

    public function test_settings_uploads_are_private_and_accessible_only_by_known_asset_types()
    {
        $settings = $this->uploadSettings();
        $this->assertSame(1, (int) $settings->id);
        $this->assertSame(1, LetterheadSetting::count());
        foreach (['letterhead', 'signature', 'stamp'] as $type) {
            Storage::disk('avm_letters')->assertExists($settings->getAttribute($type.'_path'));
            $response = (new LetterheadController)->asset($type);
            $this->assertSame('image/png', $response->headers->get('Content-Type'));
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        }
        $this->assertStringContainsString('storage/app/private', config('filesystems.disks.avm_letters.root'));
    }

    public function test_old_letters_keep_original_signature_and_branding_when_settings_change()
    {
        $settings = $this->uploadSettings();
        $letter = $this->saveLetter();
        (new LetterheadController)->update(Request::create('/', 'PUT', $this->settings(['signer_name' => 'New Manager', 'remove_signature' => 1])));
        $this->assertNull(LetterheadSetting::current()->signature_path);
        $this->assertSame('AVM Manager', $letter->fresh()->branding['signer_name']);
        $this->assertSame($settings->signature_path, $letter->branding['signature_path']);
        $this->assertSame(200, (new LetterController)->asset($letter, 'signature')->getStatusCode());
        (new LetterController)->update(Request::create('/', 'PUT', $this->data(['subject' => 'Updated'])), $letter);
        $this->assertSame('AVM Manager', $letter->fresh()->branding['signer_name']);
        (new LetterController)->update(Request::create('/', 'PUT', $this->data(['use_current_branding' => 1])), $letter);
        $this->assertSame('New Manager', $letter->fresh()->branding['signer_name']);
        $this->assertNull($letter->fresh()->branding['signature_path']);
    }

    public function test_html_is_sanitized_and_supported_formatting_is_preserved()
    {
        $letter = $this->saveLetter(['body' => '<script>alert(1)</script><p onclick="alert(1)" class="ql-align-center"><strong>Welcome</strong><img src="https://evil.invalid/a"><a href="javascript:alert(1)">link</a></p>']);
        $this->assertStringNotContainsString('<script', $letter->body);
        $this->assertStringNotContainsString('onclick', $letter->body);
        $this->assertStringNotContainsString('<img', $letter->body);
        $this->assertStringNotContainsString('javascript:', $letter->body);
        $this->assertStringContainsString('text-align:center', $letter->body);
        $this->assertStringContainsString('<strong>Welcome</strong>', $letter->body);
        $this->assertStringContainsString('<br', LetterBody::html("First line\nSecond line"));
        $this->assertStringContainsString('Two words', LetterBody::html('<p>Two&nbsp;words</p>'));
    }

    public function test_empty_or_script_only_body_and_invalid_upload_are_rejected()
    {
        foreach (['<p><br></p>', '<script>alert(1)</script>'] as $body) {
            try { $this->saveLetter(['body' => $body]); $this->fail('Expected validation'); }
            catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey('body', $e->errors()); }
        }
        $request = Request::create('/', 'PUT', $this->settings(), [], ['signature_file' => UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')]);
        try { (new LetterheadController)->update($request); $this->fail('SVG must not be accepted'); }
        catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey('signature_file', $e->errors()); }
        $this->assertSame(0, LetterheadSetting::count());
    }

    public function test_pdf_supports_multiple_pages_with_signature_and_stamp()
    {
        $this->uploadSettings();
        $letter = $this->saveLetter(['body' => str_repeat('<p>AVM long letter paragraph with enough content to test automatic pagination, safe margins and readable text.</p>', 65)]);
        $pdf = (new LetterController)->pdf($letter);
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        preg_match_all('~/Type\s*/Page\b~', $pdf->getContent(), $pages);
        $this->assertGreaterThan(1, count($pages[0]));
        $this->assertStringContainsString($letter->reference, $pdf->headers->get('Content-Disposition'));
        $branding = $letter->branding;
        $html = view('admin.letters.pdf', [
            'letter' => $letter, 'branding' => $branding,
            'letterhead' => LetterAssets::data($branding['letterhead_path']),
            'signature' => LetterAssets::data($branding['signature_path']),
            'stamp' => LetterAssets::data($branding['stamp_path']),
        ])->render();
        $this->assertStringContainsString('alt="Signature"', $html);
        $this->assertStringContainsString('alt="Stamp"', $html);
        $this->assertStringContainsString('position:fixed', $html);
    }

    public function test_signature_and_stamp_can_be_omitted_from_pdf()
    {
        $this->uploadSettings();
        $letter = $this->saveLetter(['show_signature' => 0, 'show_stamp' => 0]);
        Storage::disk('avm_letters')->delete([$letter->branding['signature_path'], $letter->branding['stamp_path']]);
        // Omitted assets must not even be read by the PDF generator.
        $this->assertStringStartsWith('%PDF-', (new LetterController)->pdf($letter)->getContent());
    }

    public function test_admin_pages_render_and_search_filters_letters()
    {
        $user = new \App\Models\User;
        $user->forceFill(['id' => 1, 'name' => 'Admin', 'email' => 'admin@example.com']);
        $this->actingAs($user)->withoutMiddleware(\App\Http\Middleware\Admin::class);
        $this->get('/admin/letterhead-settings')->assertOk()->assertSee('Letterhead Settings');
        $editorResponse = $this->get('/admin/letters/create')->assertOk()->assertSee('Live Preview');
        // Optional fixtures let the browser regression exercise the real Blade output.
        if ($directory = getenv('AVM_LETTER_PREVIEW_DIR')) {
            if (!is_dir($directory)) { mkdir($directory, 0700, true); }
            file_put_contents($directory.'/editor.html', $editorResponse->getContent());
            file_put_contents($directory.'/settings.html', $this->get('/admin/letterhead-settings')->getContent());
        }
        $letter = $this->saveLetter(['subject' => '</script><script>alert(1)</script>']);
        $this->get('/admin/letters/'.$letter->id.'/edit')->assertOk()->assertSee('&lt;script&gt;', false);
        $view = (new LetterController)->index(Request::create('/', 'GET', ['search' => 'missing']));
        $this->assertSame(0, $view->getData()['letters']->total());
        $this->get('/admin/letters')->assertOk()->assertSee('Download PDF');
    }

    public function test_all_letter_routes_are_protected_for_anonymous_users()
    {
        $this->withoutExceptionHandling();
        foreach ([['GET','/admin/letters'], ['POST','/admin/letters'], ['GET','/admin/letterhead-settings'], ['PUT','/admin/letterhead-settings'], ['GET','/admin/letterhead-settings/assets/signature']] as $route) {
            try { $this->call($route[0], $route[1]); $this->fail('Admin access is required'); }
            catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(404, $e->getStatusCode()); }
        }
    }

    public function test_private_asset_paths_cannot_traverse_outside_the_asset_directory()
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        LetterAssets::bytes('../../.env');
    }
}
