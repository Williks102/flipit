<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        return array_merge([
            'full_name' => 'Awa Koné',
            'email' => 'awa@example.com',
            'phone' => '+2250700000000',
            'password' => 'motdepasse123',
            'accept_terms' => true,
        ], $override);
    }

    public function test_user_can_register(): void
    {
        $response = $this->postJson('/api/auth/register', $this->payload());

        $response->assertCreated()
            ->assertJsonStructure(['user' => ['id', 'full_name', 'email'], 'token'])
            ->assertJsonMissingPath('user.password_hash');

        $user = User::first();
        $this->assertNotSame('motdepasse123', $user->password_hash);
        $this->assertSame('Abidjan', $user->city);
    }

    public function test_register_rejects_duplicates_and_weak_password(): void
    {
        $this->postJson('/api/auth/register', $this->payload())->assertCreated();

        $this->postJson('/api/auth/register', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'phone']);

        $this->postJson('/api/auth/register', $this->payload([
            'email' => 'autre@example.com',
            'phone' => '+2250100000000',
            'password' => 'court',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['password']);
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $this->postJson('/api/auth/register', $this->payload());

        $this->postJson('/api/auth/login', [
            'email' => 'AWA@example.com',
            'password' => 'motdepasse123',
        ])->assertOk()->assertJsonStructure(['user', 'token']);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $this->postJson('/api/auth/register', $this->payload());

        $this->postJson('/api/auth/login', [
            'email' => 'awa@example.com',
            'password' => 'mauvais',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_protected_routes_require_a_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/api/auth/logout')->assertUnauthorized();
    }

    public function test_protected_routes_return_401_without_json_accept_header(): void
    {
        $this->get('/api/auth/me', ['Accept' => 'text/html'])->assertUnauthorized();
    }

    public function test_me_and_logout_with_token(): void
    {
        $token = $this->postJson('/api/auth/register', $this->payload())->json('token');

        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()->assertJsonPath('user.email', 'awa@example.com');

        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * Régression : avec SESSION_DRIVER=database et sans table `sessions` (cas de la production), les pages
     * « web » plantaient en 500. Elles ne doivent dépendre d'aucune session.
     */
    public function test_web_pages_do_not_need_the_sessions_table(): void
    {
        config(['session.driver' => 'database']);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('sessions'));

        $this->get('/')->assertOk()->assertJsonPath('name', 'Flipit API');
        $this->get('/payment/return')->assertOk()->assertSee('Retournez dans l’application', false);
        $this->get('/up')->assertOk();
    }
}
