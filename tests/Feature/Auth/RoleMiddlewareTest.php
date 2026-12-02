<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\SubscriptionTierSeeder;
use Illuminate\Support\Facades\Hash;

test('admin can access admin dashboard', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    $response = $this->actingAs($admin)->get('/admin/dashboard');

    $response->assertOk();
    $response->assertSee('Admin Dashboard');
});

test('regular user cannot access admin dashboard', function () {
    $user = User::factory()->create([
        'role' => 'user',
        'email_verified_at' => now(),
    ]);

    $response = $this->actingAs($user)->get('/admin/dashboard');

    $response->assertForbidden();
});

test('unverified user cannot access user dashboard', function () {
    $user = User::factory()->unverified()->create([
        'role' => 'user',
    ]);

    $response = $this->actingAs($user)->get('/dashboard');

    $response->assertRedirect(route('verification.notice'));
});

test('verified user can access dashboard and sees tier info', function () {
    $user = User::factory()->create([
        'role' => 'user',
        'email_verified_at' => now(),
    ]);

    $response = $this->actingAs($user)->get('/dashboard');

    $response->assertOk();
    $response->assertSee('Selamat datang, '.$user->name);
});

test('admin user seeder creates admin account with updated simple credentials', function () {
    $this->seed(SubscriptionTierSeeder::class);
    $this->seed(AdminUserSeeder::class);

    $admin = User::where('email', 'admin@admin.com')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->name)->toBe('admin')
        ->and($admin->role)->toBe('admin')
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and(Hash::check('Password123#', $admin->password))->toBeTrue();
});
