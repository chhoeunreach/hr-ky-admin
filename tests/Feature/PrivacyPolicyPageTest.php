<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class PrivacyPolicyPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.sqlite.database' => ':memory:', 'app_security.mode' => 'disabled']);
        DB::purge('sqlite');
        Schema::create('companies', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->timestamps(); });
        Schema::create('company_content_management', function (Blueprint $t) {
            $t->id(); $t->integer('company_id')->nullable(); $t->string('title')->nullable(); $t->string('title_slug')->nullable();
            $t->string('content_type'); $t->text('description')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        DB::table('companies')->insert(['id' => 1, 'name' => 'Knea Yerng', 'email' => 'hr@example.com']);
    }

    public function test_default_policy_is_public_when_hr_has_not_written_one(): void
    {
        $this->get('/privacy')->assertOk()
            ->assertSee('Privacy Policy')
            ->assertSee('Knea Yerng')
            ->assertSee('hr@example.com')
            ->assertSee('including when the app is closed or not in use', false);
    }

    public function test_hr_written_policy_takes_precedence(): void
    {
        DB::table('company_content_management')->insert([
            'company_id' => 1, 'content_type' => 'app-policy', 'description' => '<p>Custom policy text</p>',
        ]);

        $this->get('/privacy')->assertOk()->assertSee('Custom policy text', false);
    }

    public function test_inactive_hr_policy_falls_back_to_the_default(): void
    {
        DB::table('company_content_management')->insert([
            'company_id' => 1, 'content_type' => 'app-policy', 'description' => '<p>Old draft</p>', 'is_active' => 0,
        ]);

        $this->get('/privacy')->assertOk()->assertDontSee('Old draft', false)->assertSee('Information we collect');
    }

    public function test_blank_hr_policy_falls_back_to_the_default(): void
    {
        DB::table('company_content_management')->insert([
            'company_id' => 1, 'content_type' => 'app-policy', 'description' => '<p>&nbsp;<br></p>', 'is_active' => 1,
        ]);

        $this->get('/privacy')->assertOk()->assertSee('Information we collect');
    }

    public function test_hr_policy_renders_safely_when_company_relation_is_missing(): void
    {
        DB::table('company_content_management')->insert([
            'company_id' => null, 'title' => 'Company App Policy', 'content_type' => 'app-policy', 'description' => '<p>Policy body without company</p>', 'is_active' => 1,
        ]);

        $this->get('/privacy')->assertOk()
            ->assertSee('Company App Policy')
            ->assertSee('Policy body without company', false)
            ->assertSee('Knea Yerng');
    }

    public function test_default_policy_includes_khmer_section_and_deletion_guidance(): void
    {
        $this->get('/privacy')->assertOk()
            ->assertSee('គោលការណ៍ឯកជនភាព')
            ->assertSee('Your choices, rights, and account deletion')
            ->assertSee('Official Android App Download');
    }
}
