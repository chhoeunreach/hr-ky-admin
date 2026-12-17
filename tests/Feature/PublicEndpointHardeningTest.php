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

    public function test_advance_salary_and_asset_notes_cannot_inject_html(): void
    {
        $advanceSalary = file_get_contents(resource_path('views/admin/payroll/advanceSalary/show.blade.php'));
        $assetReturns = file_get_contents(resource_path('views/admin/assetManagement/assetDetail/return_list.blade.php'));

        $this->assertSame(1, preg_match('/\{!! nl2br.*?!!\}/', $advanceSalary, $description));
        $this->assertSame(2, preg_match_all('/data-notes="[^"]*"/', $assetReturns, $notes));
        $this->assertStringNotContainsString('{!!', implode('', $notes[0]));

        foreach (['<script>alert(1)</script>', '&lt;img src=x onerror=alert(1)&gt;', '" onmouseover="alert(1)'] as $payload) {
            $html = \Illuminate\Support\Facades\Blade::render($description[0], ['advanceSalaryDetail' => (object) ['description' => $payload]]);
            $this->assertDoesNotMatchRegularExpression('/<(script|img)/', $html);

            foreach ($notes[0] as $attribute) {
                $html = \Illuminate\Support\Facades\Blade::render("<a $attribute></a>", ['value' => (object) ['notes' => $payload]]);
                $document = new \DOMDocument();
                $document->loadHTML($html);
                $link = $document->getElementsByTagName('a')->item(0);

                $this->assertSame(1, $link->attributes->length);
                $this->assertSame($payload, $link->getAttribute('data-notes'));
            }
        }
    }

    public function test_resignation_and_tada_text_cannot_inject_html(): void
    {
        foreach (['resignation' => ['resignationDetail', 'reason'], 'tada' => ['tadaDetail', 'description']] as $view => [$variable, $field]) {
            $source = file_get_contents(resource_path("views/admin/$view/show.blade.php"));
            $this->assertStringNotContainsString("{!! \$$variable->$field", preg_replace('/\s+/', ' ', $source));
            $this->assertSame(1, preg_match('/\{!! nl2br.*?!!\}/', $source, $output));

            foreach (['<script>alert(1)</script>', '&lt;img src=x onerror=alert(1)&gt;'] as $payload) {
                $html = \Illuminate\Support\Facades\Blade::render($output[0], [$variable => (object) [$field => $payload]]);
                $this->assertDoesNotMatchRegularExpression('/<(script|img)/', $html);
            }
        }
    }

    public function test_url_filters_cannot_break_out_of_page_scripts(): void
    {
        $payload = "'+alert(1)+'</script><script>alert(1)</script>";
        $filters = array_fill_keys(['members', 'assigned_member', 'department_id', 'employee_id', 'participator', 'notice_receiver'], [$payload]);

        foreach (['project', 'task', 'trainingManagement/training', 'complaint', 'event', 'notice', 'teamMeeting'] as $module) {
            $source = file_get_contents(resource_path("views/admin/$module/common/scripts.blade.php"));
            $this->assertGreaterThan(0, preg_match_all('/^.*\$filterParameters\[.*\?\? \[\]\).*$/m', $source, $lines), $module);

            $html = \Illuminate\Support\Facades\Blade::render(implode("\n", $lines[0]), ['filterParameters' => $filters]);

            $this->assertStringContainsString('alert(1)', $html, $module);
            $this->assertStringNotContainsString("'+alert", $html, $module);
            $this->assertStringNotContainsString('</script>', $html, $module);
        }
    }

    public function test_profile_names_cannot_contain_html(): void
    {
        $rules = ['name' => (new \App\Requests\User\Api\UserProfileUpdateApiRequest())->rules()['name']];
        $passes = fn (string $name) => validator(['name' => $name], $rules)->passes();

        $this->assertTrue($passes('សុខ វិបុល'));
        $this->assertTrue($passes("Anne-Marie O'Neil"));
        $this->assertFalse($passes('<img src=x onerror=alert(1)>'));
    }

    public function test_project_task_and_training_descriptions_are_shown_as_text(): void
    {
        foreach (['project' => 'projectDetail', 'task' => 'taskDetail', 'trainingManagement/training' => 'trainingDetail'] as $view => $variable) {
            $source = file_get_contents(resource_path("views/admin/$view/show.blade.php"));
            $this->assertSame(1, preg_match('/\{!! nl2br.*?!!\}/', $source, $output));
            $html = \Illuminate\Support\Facades\Blade::render($output[0], [$variable => (object) ['description' => '&lt;script&gt;alert(1)&lt;/script&gt;']]);
            $this->assertStringNotContainsString('<script', $html);
        }
    }

    public function test_leave_reasons_cannot_break_out_of_the_monthly_attendance_cell(): void
    {
        $source = file_get_contents(resource_path('views/admin/attendance/partials/monthly-rows.blade.php'));
        $this->assertSame(1, preg_match('/^\s*data-details=.*$/m', $source, $line));

        foreach (["Pending - I'm sick", "x' onmouseover='alert(1)", 'ឈឺ "ក្បាល" & ក្អក'] as $reason) {
            $html = \Illuminate\Support\Facades\Blade::render($line[0], ['day' => ['label' => 'Absent', 'details' => [$reason]]]);
            $document = new \DOMDocument();
            $document->loadHTML('<button ' . $html . '></button>');
            $button = $document->getElementsByTagName('button')->item(0);

            $this->assertSame(1, $button->attributes->length);
            $this->assertSame([$reason], json_decode($button->getAttribute('data-details'), true));
        }
    }
}
