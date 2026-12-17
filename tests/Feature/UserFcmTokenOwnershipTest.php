<?php

namespace Tests\Feature;

use App\Enums\FcmPlatform;
use App\Http\Requests\TokenStoreRequest;
use App\Models\User;
use App\Models\UserFcmToken;
use App\Services\UserFcmTokenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class UserFcmTokenOwnershipTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalSchema();
    }

    private function createMinimalSchema(): void
    {
        Schema::dropIfExists('user_fcm_tokens');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('web_token', 512)->nullable();
            $table->string('device_token', 512)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('user_fcm_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('token', 512)->unique();
            $table->string('platform', 20)->default('web');
            $table->string('device_name')->nullable();
            $table->string('device_id', 100)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    private function makeUser(array $extra = []): User
    {
        $user = new User();
        $user->forceFill(array_merge([
            'name' => 'Test',
            'email' => uniqid('u_', true) . '@example.com',
            'password' => Hash::make('password'),
            'web_token' => null,
            'device_token' => null,
        ], $extra));
        $user->save();

        return $user->fresh();
    }

    private function makeRequest(array $data): TokenStoreRequest
    {
        $base = Request::create('/api/frontend/device-token/web', 'POST', $data);
        $form = TokenStoreRequest::createFrom($base);
        $form->setContainer($this->app)->setRedirector($this->app['redirect']);
        $form->validateResolved();

        return $form;
    }

    public function test_ownership_transfer_clears_previous_user_legacy_token(): void
    {
        $userA = $this->makeUser();
        $userB = $this->makeUser();

        $token = str_repeat('a', 40);
        $service = app(UserFcmTokenService::class);

        $service->register($userA, $this->makeRequest([
            'token' => $token,
            'platform' => FcmPlatform::WEB,
            'device_id' => 'device-1',
            'device_name' => 'Chrome',
        ]));

        $userA->refresh();
        $this->assertSame($token, $userA->web_token);

        $service->register($userB, $this->makeRequest([
            'token' => $token,
            'platform' => FcmPlatform::WEB,
            'device_id' => 'device-1',
            'device_name' => 'Chrome',
        ]));

        $userA->refresh();
        $userB->refresh();
        $row = UserFcmToken::where('token', $token)->first();

        $this->assertSame($userB->id, $row->user_id);
        $this->assertTrue((bool) $row->is_active);
        $this->assertNull($userA->web_token);
        $this->assertSame($token, $userB->web_token);
    }

    public function test_multi_device_tokens_coexist(): void
    {
        $user = $this->makeUser();
        $service = app(UserFcmTokenService::class);

        $service->register($user, $this->makeRequest([
            'token' => str_repeat('b', 40),
            'platform' => FcmPlatform::WEB,
            'device_id' => 'd1',
        ]));
        $service->register($user, $this->makeRequest([
            'token' => str_repeat('c', 40),
            'platform' => FcmPlatform::WEB,
            'device_id' => 'd2',
        ]));

        $this->assertSame(2, UserFcmToken::where('user_id', $user->id)->where('is_active', true)->count());
    }

    public function test_revoke_current_cannot_affect_other_user_token(): void
    {
        $userA = $this->makeUser();
        $userB = $this->makeUser();
        $token = str_repeat('d', 40);

        UserFcmToken::create([
            'user_id' => $userA->id,
            'token' => $token,
            'platform' => FcmPlatform::WEB,
            'is_active' => true,
            'last_used_at' => now(),
        ]);

        app(UserFcmTokenService::class)->revokeByTokenString($userB, $token);

        $this->assertTrue(UserFcmToken::where('token', $token)->where('is_active', true)->exists());
    }
}
