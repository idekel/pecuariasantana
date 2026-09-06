<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Worker Bee',
            'email' => 'worker@example.com',
            'phone' => '+1 555 010 2020',
            'password' => 'super-secret-password',
        ], $overrides);
    }

    public function test_owner_can_create_a_worker(): void
    {
        Notification::fake();
        $owner = User::factory()->owner()->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/users', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('user.name', 'Worker Bee')
            ->assertJsonPath('user.email', 'worker@example.com')
            ->assertJsonPath('user.phone', '+1 555 010 2020')
            ->assertJsonPath('user.role', 'worker')
            ->assertJsonMissingPath('user.password');

        $this->assertDatabaseHas('users', [
            'email' => 'worker@example.com',
            'phone' => '+1 555 010 2020',
            'role' => 'worker',
            'email_verified_at' => null,
        ]);
    }

    public function test_created_worker_password_is_hashed(): void
    {
        Notification::fake();
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->postJson('/api/users', $this->payload())->assertCreated();

        $user = User::where('email', 'worker@example.com')->firstOrFail();
        $this->assertNotSame('super-secret-password', $user->password);
        $this->assertTrue(Hash::check('super-secret-password', $user->password));
    }

    public function test_created_worker_receives_an_email_verification_notification(): void
    {
        Notification::fake();
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->postJson('/api/users', $this->payload())->assertCreated();

        $user = User::where('email', 'worker@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_role_cannot_be_overridden_through_the_payload(): void
    {
        Notification::fake();
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->postJson('/api/users', $this->payload(['role' => 'owner']))->assertCreated();

        $this->assertSame(
            UserRole::Worker,
            User::where('email', 'worker@example.com')->firstOrFail()->role
        );
    }

    public function test_worker_cannot_create_users(): void
    {
        Notification::fake();
        Sanctum::actingAs(User::factory()->create());

        $response = $this->postJson('/api/users', $this->payload());

        $response->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'worker@example.com']);
    }

    public function test_guest_cannot_create_users(): void
    {
        $response = $this->postJson('/api/users', $this->payload());

        $response->assertUnauthorized();
        $this->assertDatabaseMissing('users', ['email' => 'worker@example.com']);
    }

    public function test_name_email_phone_and_password_are_required(): void
    {
        Sanctum::actingAs(User::factory()->owner()->create());

        $response = $this->postJson('/api/users', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'phone', 'password']);
    }

    public function test_email_must_be_unique(): void
    {
        Sanctum::actingAs(User::factory()->owner()->create());
        User::factory()->create(['email' => 'worker@example.com']);

        $response = $this->postJson('/api/users', $this->payload());

        $response->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_a_created_worker_can_verify_their_email_through_the_signed_link(): void
    {
        Notification::fake();
        Sanctum::actingAs(User::factory()->owner()->create());
        $this->postJson('/api/users', $this->payload())->assertCreated();
        $user = User::where('email', 'worker@example.com')->firstOrFail();

        $verificationUrl = null;
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$verificationUrl) {
            $verificationUrl = $notification->toMail($user)->actionUrl;

            return true;
        });

        $this->getJson($verificationUrl)->assertOk();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_email_verification_fails_with_a_tampered_signature(): void
    {
        $user = User::factory()->unverified()->create();

        $url = "/api/email/verify/{$user->id}/".sha1($user->email).'?signature=bogus&expires=9999999999';

        $this->getJson($url)->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
