<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SeedStoreDemoDataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Own in-memory database: the shared SQLite test file holds tables
        // left by other tests with different columns.
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Storage::fake('local');
        Carbon::setTestNow('2026-12-17 19:00:00');

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('username')->nullable();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->unsignedBigInteger('department_id')->nullable();
            $t->unsignedBigInteger('office_time_id')->nullable();
            $t->boolean('is_active')->default(1);
            $t->softDeletes();
        });
        Schema::create('office_times', function (Blueprint $t) {
            $t->id();
            $t->time('opening_time');
            $t->time('closing_time');
        });
        Schema::create('holidays', function (Blueprint $t) {
            $t->id();
            $t->date('event_date');
        });
        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('company_id');
            $t->date('attendance_date');
            $t->time('check_in_at');
            $t->time('check_out_at')->nullable();
            $t->boolean('attendance_status')->default(1);
            $t->string('check_in_type')->default('wifi');
            $t->integer('worked_hour')->nullable();
            $t->integer('overtime')->nullable();
            $t->integer('undertime')->nullable();
            $t->unsignedBigInteger('office_time_id')->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
        });
        Schema::create('leave_types', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->boolean('is_active')->default(1);
        });
        Schema::create('leave_requests_master', function (Blueprint $t) {
            $t->id();
            $t->integer('no_of_days');
            $t->unsignedBigInteger('leave_type_id');
            $t->dateTime('leave_requested_date');
            $t->dateTime('leave_from');
            $t->dateTime('leave_to');
            $t->string('status');
            $t->text('reasons');
            $t->text('admin_remark')->nullable();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('requested_by');
            $t->timestamps();
        });
        Schema::create('time_leaves', function (Blueprint $t) {
            $t->id();
            $t->date('issue_date');
            $t->time('start_time');
            $t->time('end_time');
            $t->string('status');
            $t->text('reasons');
            $t->unsignedBigInteger('requested_by');
            $t->timestamps();
        });
        Schema::create('employee_payslips', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('employee_id');
            $t->string('status');
            $t->string('salary_cycle');
            $t->date('salary_from');
            $t->date('salary_to');
            $t->double('gross_salary');
            $t->double('tds');
            $t->double('advance_salary');
            $t->double('tada');
            $t->double('net_salary');
            $t->boolean('is_bs_enabled')->default(0);
            $t->timestamps();
        });
        Schema::create('social_posts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('company_id')->nullable();
            $t->text('body')->nullable();
            $t->string('media_type')->default('text');
            $t->string('background')->nullable();
            $t->boolean('is_announcement')->default(0);
            $t->timestamps();
        });
        Schema::create('social_reactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('social_post_id');
            $t->unsignedBigInteger('user_id');
            $t->string('reaction');
            $t->timestamps();
            $t->unique(['social_post_id', 'user_id']);
        });
        Schema::create('social_comments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('social_post_id');
            $t->unsignedBigInteger('user_id');
            $t->text('body');
            $t->timestamps();
        });
        Schema::create('chat_conversations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('admin_id')->nullable();
            $t->unsignedBigInteger('peer_user_id')->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->timestamps();
        });
        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('conversation_id');
            $t->string('sender_type');
            $t->unsignedBigInteger('sender_id');
            $t->string('message_type');
            $t->text('message')->nullable();
            $t->boolean('is_read_by_admin')->default(0);
            $t->boolean('is_read_by_user')->default(0);
            $t->timestamps();
        });

        DB::table('office_times')->insert(['id' => 1, 'opening_time' => '08:00:00', 'closing_time' => '17:00:00']);
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Admin', 'username' => 'admin', 'company_id' => 1, 'office_time_id' => null],
            ['id' => 2, 'name' => 'Dara', 'username' => 'KY0001', 'company_id' => 1, 'office_time_id' => 1],
            ['id' => 3, 'name' => 'Sok', 'username' => 'KY0002', 'company_id' => 1, 'office_time_id' => 1],
        ]);
        DB::table('leave_types')->insert(['id' => 1, 'company_id' => 1, 'is_active' => 1]);
        DB::table('chat_conversations')->insert(['id' => 1, 'user_id' => 2, 'admin_id' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_creates_demo_data_for_the_employee(): void
    {
        $this->artisan('demo:seed-store-data', ['username' => 'KY0001', '--force' => true])->assertSuccessful();

        // Weekdays from 1 Nov to 16 Dec 2026 (33), less one leave day and one absence.
        $this->assertSame(31, DB::table('attendances')->where('user_id', 2)->count());
        $this->assertSame(0, DB::table('attendances')->where('attendance_date', '2026-12-17')->count());
        $this->assertSame(0, DB::table('attendances')->whereIn(DB::raw("strftime('%w', attendance_date)"), ['0', '6'])->count());
        $this->assertSame(1, DB::table('leave_requests_master')->where('status', 'approved')->count());
        $this->assertSame(1, DB::table('time_leaves')->where('status', 'approved')->count());
        $this->assertSame(['2026-10-01', '2026-11-01'],
            DB::table('employee_payslips')->where('status', 'paid')->orderBy('salary_from')->pluck('salary_from')->all());
        $this->assertSame(4, DB::table('social_posts')->count());
        $this->assertSame(0, DB::table('social_posts')->where('user_id', 2)->count(), 'Colleagues write the posts.');
        $this->assertSame(1, DB::table('chat_messages')->where('sender_type', 'admin')->count());
        Storage::disk('local')->assertExists('store-demo/KY0001.json');
    }

    public function test_running_again_remakes_the_data_without_duplicates_and_keeps_real_rows(): void
    {
        DB::table('attendances')->insert([
            'user_id' => 2, 'company_id' => 1, 'attendance_date' => '2026-12-17',
            'check_in_at' => '08:01:00', 'created_by' => 2,
        ]);
        DB::table('social_posts')->insert(['user_id' => 2, 'company_id' => 1, 'body' => 'Real post']);

        $this->artisan('demo:seed-store-data', ['username' => 'KY0001', '--force' => true])->assertSuccessful();
        $first = DB::table('attendances')->count();
        $this->artisan('demo:seed-store-data', ['username' => 'KY0001', '--force' => true])->assertSuccessful();

        $this->assertSame($first, DB::table('attendances')->count());
        $this->assertSame(5, DB::table('social_posts')->count());
        $this->assertSame(2, DB::table('employee_payslips')->count());

        $this->artisan('demo:seed-store-data', ['username' => 'KY0001', '--purge' => true, '--force' => true])
            ->assertSuccessful();

        $this->assertSame(1, DB::table('attendances')->count(), 'The real check-in stays.');
        $this->assertSame(['Real post'], DB::table('social_posts')->pluck('body')->all());
        $this->assertSame(0, DB::table('employee_payslips')->count());
        $this->assertSame(0, DB::table('chat_messages')->count());
        Storage::disk('local')->assertMissing('store-demo/KY0001.json');
    }

    public function test_it_fails_for_an_unknown_username(): void
    {
        $this->artisan('demo:seed-store-data', ['username' => 'NOPE', '--force' => true])->assertFailed();
    }
}
