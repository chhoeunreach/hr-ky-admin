<?php

namespace Tests\Feature;

use App\Helpers\AppHelper;
use App\Models\Certificate;
use App\Models\Complaint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PublicEndpointHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array', 'logging.default' => 'null']);
        DB::purge('sqlite');

        Schema::create('certificates', function ($table) {
            $table->id();
            foreach ((new Certificate())->getFillable() as $column) {
                $table->text($column)->nullable();
            }
            $table->timestamps();
            $table->softDeletes();
        });
        DB::table('certificates')->insert([
            'id' => 2, 'credential_id' => 'KY-REAL-01', 'recipient_name' => 'Real Person',
        ]);
    }

    public function test_unauthenticated_device_and_telegram_routes_are_gone(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map->uri()->all();

        foreach (['iclock/cdata', 'add-user', 'remove-user/{id}', 'telegram/notify', 'telegram/test'] as $uri) {
            $this->assertNotContains($uri, $uris);
        }
        $this->assertContains('telegram/webhook', $uris);
        $this->assertContains('api/telegram/notify', $uris);
    }

    public function test_only_issued_certificates_are_reported_as_valid(): void
    {
        foreach (['KY-REAL-01', '2'] as $id) {
            $this->getJson("/verify/$id")->assertOk()
                ->assertJson(['valid' => true, 'credential_id' => 'KY-REAL-01', 'recipient_name' => 'Real Person']);
        }

        foreach (['NOT-REAL', '2-FAKE', '999', 'KY-TL-2026-02'] as $id) {
            foreach (["/verify/$id", "/cert/$id", "/certificates/verify/$id", "/certificates/$id/verify", "/certificates/$id", "/certificates/$id/download-pdf"] as $url) {
                $this->getJson($url)->assertNotFound();
            }
        }
    }

    public function test_unknown_urls_return_404(): void
    {
        $this->get('/no-such-page')->assertNotFound();
        $this->get('/api/no-such-endpoint')->assertNotFound()->assertJson(['status' => false, 'status_code' => 404]);
    }

    public function test_complaint_text_cannot_inject_html(): void
    {
        $this->assertSame("One & two\nThree", AppHelper::htmlToPlainText('<p>One &amp; two</p><p>Three</p>'));
        $this->assertSame('', AppHelper::htmlToPlainText(null));

        $source = file_get_contents(resource_path('views/admin/complaint/show.blade.php'));
        preg_match('/\{!! nl2br.*?!!\}/', $source, $message);
        preg_match('/<textarea.*?<\/textarea>/', $source, $reply);

        foreach (['<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;', '<img src=x onerror=alert(1)>', '</textarea><script>alert(1)</script>'] as $payload) {
            $complaintDetail = new Complaint();
            $complaintDetail->setRawAttributes(['message' => $payload]);
            $html = \Illuminate\Support\Facades\Blade::render($message[0], compact('complaintDetail'))
                . \Illuminate\Support\Facades\Blade::render($reply[0], ['response' => (object) ['message' => $payload]]);

            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('<img', $html);
            $this->assertSame(1, substr_count($html, '</textarea>'));
        }
    }
}
