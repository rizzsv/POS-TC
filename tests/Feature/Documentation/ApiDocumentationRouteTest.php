<?php

namespace Tests\Feature\Documentation;

use Tests\TestCase;

/**
 * Kontrak route dokumentasi API (Swagger UI + OpenAPI).
 *
 * Dua hal yang dijaga:
 * 1. Di `APP_ENV=local` spesifikasi tersaji dan berupa YAML valid.
 * 2. Di luar `local` route tidak terdaftar sama sekali, sehingga tidak bisa
 *    diakses di production walau URL-nya diketahui.
 */
class ApiDocumentationRouteTest extends TestCase
{
    public function test_swagger_ui_and_spec_are_available_in_local_environment(): void
    {
        $this->app['env'] = 'local';

        $this->get('/docs/api')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertSee('/docs/api/openapi.yaml', false);

        $spec = $this->get('/docs/api/openapi.yaml');

        $spec->assertOk();
        $this->assertStringStartsWith('application/yaml', $spec->headers->get('Content-Type'));
        $this->assertStringContainsString('openapi:', $spec->getContent());
        $this->assertStringContainsString('paths:', $spec->getContent());
    }

    public function test_documentation_routes_are_absent_outside_local_environment(): void
    {
        $this->app['env'] = 'production';

        // Route didaftarkan lewat `then` + middleware `env:local`, jadi di luar
        // environment local middleware menolak dengan 404 dan URL dokumentasi
        // praktis tidak bisa dipakai.
        $this->get('/docs/api/openapi.yaml')->assertNotFound();
        $this->get('/docs/api')->assertNotFound();
    }
}
