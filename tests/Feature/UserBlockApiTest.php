<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use Tests\TestCase;

/** Blocking from chat: shared block list, private push filtering, group messages. */
final class UserBlockApiTest extends TestCase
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
        config(['mobile_permissions' => require __DIR__.'/../../config/mobile_permissions.php', 'app_security.mode' => 'disabled']);
        Schema::create('companies', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('departments', function (Blueprint $t) { $t->id(); $t->string('dept_name'); });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->softDeletes(); $t->string('name'); $t->string('username')->nullable(); $t->string('avatar')->nullable();
            $t->integer('company_id')->nullable(); $t->integer('role_id')->nullable(); $t->integer('department_id')->nullable();
            $t->boolean('is_active')->default(true); $t->string('status')->default('verified'); $t->string('fcm_token')->nullable();
        });
        Schema::create('general_settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('slug'); });
        Schema::create('permission_group_types', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('slug'); });
        Schema::create('permission_groups', function (Blueprint $t) { $t->id(); $t->string('name'); $t->integer('group_type_id'); });
        Schema::create('permissions', function (Blueprint $t) { $t->id(); $t->string('name')->unique(); $t->string('permission_key')->unique(); $t->integer('permission_groups_id'); });
        Schema::create('permission_roles', function (Blueprint $t) { $t->integer('permission_id'); $t->integer('role_id'); });
        DB::table('companies')->insert([['id' => 1, 'name' => 'One'], ['id' => 2, 'name' => 'Two']]);
        DB::table('roles')->insert(['id' => 2, 'name' => 'Employee', 'slug' => 'employee']);
        DB::table('users')->insert([
            ['id' => 10, 'name' => 'Rude', 'username' => 'rude', 'company_id' => 1, 'role_id' => 2],
            ['id' => 11, 'name' => 'Me', 'username' => 'me', 'company_id' => 1, 'role_id' => 2],
            ['id' => 12, 'name' => 'Elsewhere', 'username' => 'elsewhere', 'company_id' => 2, 'role_id' => 2],
            ['id' => 13, 'name' => 'Friend', 'username' => 'friend', 'company_id' => 1, 'role_id' => 2],
        ]);
        (require __DIR__.'/../../database/migrations/2026_06_24_000001_create_group_chat_tables.php')->up();
        (require __DIR__.'/../../database/migrations/2026_12_04_000001_create_group_chat_message_reads_table.php')->up();
        (require __DIR__.'/../../database/migrations/2026_12_17_000001_create_social_user_blocks.php')->up();
        Gate::before(fn () => true);
        Passport::actingAs(User::findOrFail(11));
    }

    public function test_any_employee_can_block_and_unblock_without_feed_permission(): void
    {
        Gate::before(fn () => false);
        $this->postJson('/api/user-blocks/11')->assertStatus(422);
        $this->postJson('/api/user-blocks/12')->assertNotFound();
        $this->postJson('/api/user-blocks/10')->assertOk()->assertJsonPath('blocked', true);
        $this->postJson('/api/user-blocks/10')->assertOk();
        $this->getJson('/api/user-blocks')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 10)
            ->assertJsonPath('data.0.username', 'rude');

        $this->deleteJson('/api/user-blocks/10')->assertOk()->assertJsonPath('blocked', false);
        $this->getJson('/api/user-blocks')->assertOk()->assertJsonCount(0, 'data');

        $this->postJson('/api/user-blocks', ['username' => 'rude'])->assertOk()->assertJsonPath('blocked', true);
        $this->postJson('/api/user-blocks', ['username' => 'elsewhere'])->assertNotFound();
        $this->postJson('/api/user-blocks', [])->assertStatus(422);
        $this->getJson('/api/user-blocks')->assertOk()->assertJsonPath('data.0.username', 'rude');
    }

    public function test_block_by_body_stays_in_the_callers_company(): void
    {
        DB::table('users')->insert([
            ['id' => 9, 'name' => 'Other Friend', 'username' => 'friend', 'company_id' => 2, 'role_id' => 2],
            ['id' => 15, 'name' => 'No Username', 'username' => null, 'company_id' => 1, 'role_id' => 2],
        ]);

        $this->postJson('/api/user-blocks', ['user_id' => 0])->assertStatus(422);
        $this->postJson('/api/user-blocks', ['username' => 'friend'])->assertOk();
        $this->getJson('/api/user-blocks')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 13);
    }

    public function test_chat_push_is_silently_skipped_for_recipients_who_blocked_the_sender(): void
    {
        DB::table('social_user_blocks')->insert(['company_id' => 1, 'user_id' => 11, 'blocked_user_id' => 10, 'created_at' => now(), 'updated_at' => now()]);
        Passport::actingAs(User::findOrFail(10));

        $this->postJson('/api/employee/push', [
            'title' => 'Rude', 'message' => 'hello', 'conversation_id' => 'c1', 'type' => 'chat',
            'usernames' => json_encode(['me']),
        ])->assertOk()->assertJsonPath('status', true);
    }

    public function test_group_messages_hide_senders_the_reader_blocked(): void
    {
        DB::table('group_chats')->insert(['id' => 1, 'name' => 'Team', 'creator_id' => 13, 'group_code' => 'G1', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([10, 11, 13] as $id) {
            DB::table('group_chat_members')->insert(['group_chat_id' => 1, 'user_id' => $id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('group_chat_messages')->insert([
            ['group_chat_id' => 1, 'sender_id' => 10, 'message' => 'insult', 'message_type' => 'text', 'created_at' => now(), 'updated_at' => now()],
            ['group_chat_id' => 1, 'sender_id' => 13, 'message' => 'hello', 'message_type' => 'text', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->postJson('/api/user-blocks/10')->assertOk();

        $messages = $this->getJson('/api/chat/groups/1/messages')->assertOk()->json();
        $text = json_encode($messages);
        $this->assertStringContainsString('hello', $text);
        $this->assertStringNotContainsString('insult', $text);

        Passport::actingAs(User::findOrFail(13));
        $this->assertStringContainsString('insult', json_encode($this->getJson('/api/chat/groups/1/messages')->assertOk()->json()));
    }
}
