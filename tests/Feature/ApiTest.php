<?php

namespace Tests\Feature;

use Illuminate\Support\Str;
use Tests\TestCase;

final class ApiTest extends TestCase
{
    public function test_health_without_session(): void
    {
        $this->withHeader('Origin', 'http://127.0.0.1:3000')->get('/api/v1/health')->assertOk()->assertExactJson(['data' => ['status' => 'ok']])->assertCookieMissing('nara_session')->assertCookieMissing('XSRF-TOKEN');
    }

    public function test_guest_and_bearer_rejected(): void
    {
        $response = $this->withToken('demo')->get('/api/v1/me')->assertUnauthorized()->assertJsonStructure(['message', 'errors', 'request_id']);
        $this->assertTrue(Str::isUuid($response->json('request_id')));
        $this->assertIsObject(json_decode($response->getContent())->errors);
    }

    public function test_unknown_host(): void
    {
        $this->get('http://asing.invalid/api/v1/health')->assertForbidden();
    }

    public function test_csrf_session(): void
    {
        $this->get('/sanctum/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN')->assertCookie('nara_session');
    }
}
