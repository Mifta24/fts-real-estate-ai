<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProductionCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_content_runs_once_on_an_empty_database_without_a_demo_login(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('realty:seed-demo-content')->assertFailed();
        $this->assertSame(0, Agency::count());

        $this->artisan('realty:seed-demo-content', ['--confirm-production' => true])->assertSuccessful();

        $this->assertSame(1, Agency::count());
        $this->assertGreaterThan(0, Property::count());
        $this->assertSame(0, User::count(), 'No account with a known password is created.');

        $properties = Property::query()->orderBy('id')->get(['id', 'price', 'updated_at'])->toArray();
        $this->artisan('realty:seed-demo-content', ['--confirm-production' => true])->assertFailed();
        $this->assertSame($properties, Property::query()->orderBy('id')->get(['id', 'price', 'updated_at'])->toArray());
    }

    public function test_create_admin_reads_the_password_from_the_prompt_and_attaches_the_owner(): void
    {
        $agency = Agency::create(['name' => 'Demo', 'slug' => 'demo', 'public_status' => 'published']);

        $this->artisan('realty:create-admin', ['--email' => 'Owner@Example.test', '--name' => 'Owner', '--agency' => 'demo'])
            ->expectsQuestion('Password (minimum 12 characters)', 'a-strong-password')
            ->expectsQuestion('Confirm password', 'a-strong-password')
            ->doesntExpectOutputToContain('a-strong-password')
            ->assertSuccessful();

        $user = User::query()->where('email', 'owner@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('a-strong-password', $user->password));
        $this->assertSame('owner', $agency->users()->first()->pivot->role);
    }

    public function test_create_admin_refuses_weak_passwords_unknown_agencies_and_existing_emails(): void
    {
        Agency::create(['name' => 'Demo', 'slug' => 'demo', 'public_status' => 'published']);
        User::factory()->create(['email' => 'taken@example.test']);

        $this->artisan('realty:create-admin', ['--email' => 'a@example.test', '--name' => 'A', '--agency' => 'nowhere'])->assertFailed();
        $this->artisan('realty:create-admin', ['--email' => 'taken@example.test', '--name' => 'A', '--agency' => 'demo'])->assertFailed();
        $this->artisan('realty:create-admin', ['--email' => 'a@example.test', '--name' => 'A', '--agency' => 'demo'])
            ->expectsQuestion('Password (minimum 12 characters)', 'short')
            ->expectsQuestion('Confirm password', 'short')
            ->assertFailed();

        $this->assertSame(1, User::count());
    }
}
