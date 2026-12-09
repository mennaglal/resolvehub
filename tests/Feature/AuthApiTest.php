<?php

use App\Enums\Role;
use App\Models\User;

it('registers a customer and returns a token', function () {
    $response = $this->postJson('/api/register', [
        'name' => 'Menna',
        'email' => 'menna@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.user.email', 'menna@example.com')
        ->assertJsonPath('data.user.role', 'customer')
        ->assertJsonPath('data.user.locale', 'en')
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonStructure(['data' => ['token']]);

    expect(User::where('email', 'menna@example.com')->first()->role)->toBe(Role::Customer);
});

it('ignores a role sent during registration', function () {
    $this->postJson('/api/register', [
        'name' => 'Eve',
        'email' => 'eve@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => 'admin',
    ])->assertCreated()
        ->assertJsonPath('data.user.role', 'customer');
});

it('rejects an invalid registration', function () {
    $this->postJson('/api/register', [
        'name' => '',
        'email' => 'not-an-email',
        'password' => 'short',
    ])->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrors(['name', 'email', 'password'], 'errors');
});

it('rejects a duplicate email', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson('/api/register', [
        'name' => 'Someone',
        'email' => 'taken@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertUnprocessable();
});

it('logs in with valid credentials', function () {
    User::factory()->create(['email' => 'user@example.com']);

    $this->postJson('/api/login', [
        'email' => 'user@example.com',
        'password' => 'password',
    ])->assertOk()
        ->assertJsonPath('data.user.email', 'user@example.com')
        ->assertJsonStructure(['data' => ['token']]);
});

it('rejects wrong credentials', function () {
    User::factory()->create(['email' => 'user@example.com']);

    $this->postJson('/api/login', [
        'email' => 'user@example.com',
        'password' => 'wrong-password',
    ])->assertUnprocessable()
        ->assertJsonPath('success', false);
});

it('returns the authenticated user profile', function () {
    $user = User::factory()->supportAgent()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.role', 'support_agent');
});

it('rejects unauthenticated access to protected routes', function () {
    $this->getJson('/api/user')
        ->assertUnauthorized()
        ->assertJsonPath('success', false);
});

it('revokes the token on logout', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/logout')->assertOk();

    expect($user->tokens()->count())->toBe(0);
});
