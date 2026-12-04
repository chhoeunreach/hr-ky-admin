<?php

namespace Tests\Feature;

use App\Models\SocialPost;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Covers the public share link (…/p/{id}) plus the Android/iOS verification
 * files that let a tap open the link inside the mobile app.
 */
class SocialPostShareLinkTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) {
            $app['config']->set('database.default', 'sqlite');
            $app['config']->set('database.connections.sqlite.database', ':memory:');
        });
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('dept_name');
            $t->integer('company_id')->nullable();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->softDeletes();
            $t->string('name');
            $t->string('avatar')->nullable();
            $t->integer('company_id')->nullable();
            $t->integer('role_id')->nullable();
            $t->integer('branch_id')->nullable();
            $t->integer('department_id')->nullable();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug');
        });
        Schema::create('permission_group_types', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug');
        });
        Schema::create('permission_groups', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->integer('group_type_id');
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('permission_key')->unique();
            $t->integer('permission_groups_id');
        });
        Schema::create('permission_roles', function (Blueprint $t) {
            $t->integer('permission_id');
            $t->integer('role_id');
        });
        DB::table('roles')->insert(['id' => 2, 'name' => 'Employee', 'slug' => 'employee']);
        DB::table('departments')->insert(['id' => 4, 'dept_name' => 'Operations', 'company_id' => 1]);
        DB::table('users')->insert(['id' => 10, 'name' => 'Author', 'company_id' => 1, 'role_id' => 2, 'department_id' => 4]);

        (require __DIR__.'/../../database/migrations/2026_11_11_000002_create_flash_views_and_social_feed.php')->up();
        (require __DIR__.'/../../database/migrations/2026_11_11_000005_expand_social_feed_features.php')->up();
        (require __DIR__.'/../../database/migrations/2026_11_12_000003_add_social_video_metadata.php')->up();
        (require __DIR__.'/../../database/migrations/2026_11_14_000001_add_social_post_background.php')->up();
    }

    private function makePost(array $attributes = []): SocialPost
    {
        return SocialPost::create($attributes + [
            'user_id' => 10,
            'company_id' => 1,
            'body' => 'Harvest celebration this Friday',
            'media_type' => 'text',
        ]);
    }

    public function test_share_link_renders_the_post_preview(): void
    {
        $post = $this->makePost();

        $response = $this->get('/p/'.$post->id);

        $response->assertOk();
        $response->assertSee('Harvest celebration this Friday');
        $response->assertSee('Author');
        $response->assertSee('Open in App', false);
        $response->assertSee(url('/p/'.$post->id), false);
        // The button must use the custom scheme so it reaches an installed app
        // even before the https links have been verified by Android or iOS.
        $response->assertSee('href="kneayerng://p/'.$post->id.'"', false);
        $response->assertSee('open-app-hint', false);
    }

    public function test_share_link_404s_for_missing_posts(): void
    {
        $this->get('/p/999999')->assertNotFound();
    }

    public function test_share_link_renders_post_media(): void
    {
        $post = $this->makePost([
            'body' => 'Safety briefing clip',
            'media_type' => 'video',
            'media_url' => 'https://hr.kytech.info/storage/community/briefing.mp4',
        ]);

        $response = $this->get('/p/'.$post->id);

        $response->assertOk();
        $response->assertSee('Safety briefing clip');
        $response->assertSee('<video', false);
        $response->assertSee('https://hr.kytech.info/storage/community/briefing.mp4', false);
    }

    public function test_android_assetlinks_lists_the_package_and_signer(): void
    {
        config(['app_security.package_name' => 'com.kneayerng.hrms']);
        config(['app_security.trusted_signing_sha256' => '']);

        $response = $this->getJson('/.well-known/assetlinks.json')->assertOk();
        $response->assertHeader('Content-Type', 'application/json');
        $this->assertSame('com.kneayerng.hrms', $response->json('0.target.package_name'));

        $fingerprints = $response->json('0.target.sha256_cert_fingerprints');
        $this->assertNotEmpty($fingerprints);
        foreach ($fingerprints as $fingerprint) {
            $this->assertMatchesRegularExpression('/^[0-9A-F]{64}$/', $fingerprint);
        }
    }

    public function test_ios_app_site_association_targets_the_post_path(): void
    {
        $details = $this->getJson('/.well-known/apple-app-site-association')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->json('applinks.details');

        $this->assertSame(['229899R96H.com.kneayerng.kycheck'], array_column($details, 'appID'));
        $this->assertSame(['/p/*'], $details[0]['paths']);
    }
}
