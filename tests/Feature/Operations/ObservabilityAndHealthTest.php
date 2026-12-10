<?php

namespace Tests\Feature\Operations;

use App\Http\Middleware\AttachRequestId;
use App\Jobs\GenerateReportExport;
use App\Logging\SensitiveDataRedactor;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Monolog\Level;
use Monolog\LogRecord;
use RuntimeException;
use Tests\TestCase;

/**
 * Pengujian FT-21 Wave 1: Request ID, redaksi log terpusat, health check
 * liveness/readiness, dan penyelarasan konfigurasi queue/Redis.
 */
class ObservabilityAndHealthTest extends TestCase
{
    public function test_sensitive_data_redactor_masks_secrets_in_context_extra_and_messages(): void
    {
        $redactor = new SensitiveDataRedactor;

        $record = new LogRecord(
            datetime: new \DateTimeImmutable,
            channel: 'testing',
            level: Level::Error,
            message: 'Gagal konek pgsql://admin:SuperSecret99@db.internal:5432/pos dengan Bearer eyJhbGciOiJIUzI1NiJ9.abc.def dan laravel_session=sess12345',
            context: [
                'password' => 'rahasia-123',
                'password_hash' => '$2y$12$hash',
                'authorization' => 'Bearer tok_live_xyz',
                'cookie' => 'XSRF-TOKEN=abc; laravel_session=def',
                'db_dsn' => 'postgres://u:p@host/db',
                'nested' => [
                    'api_token' => 'tok_nested',
                    'safe_field' => 'nilai-aman',
                ],
            ],
            extra: [
                'redis_password' => 'redis-pass',
                'request_id' => 'req-12345678',
            ],
        );

        $sanitized = $redactor($record);

        $this->assertStringNotContainsString('SuperSecret99', $sanitized->message);
        $this->assertStringNotContainsString('eyJhbGciOiJIUzI1NiJ9', $sanitized->message);
        $this->assertStringNotContainsString('sess12345', $sanitized->message);
        $this->assertStringContainsString(SensitiveDataRedactor::MASK, $sanitized->message);

        $this->assertSame(SensitiveDataRedactor::MASK, $sanitized->context['password']);
        $this->assertSame(SensitiveDataRedactor::MASK, $sanitized->context['password_hash']);
        $this->assertSame(SensitiveDataRedactor::MASK, $sanitized->context['authorization']);
        $this->assertSame(SensitiveDataRedactor::MASK, $sanitized->context['cookie']);
        $this->assertSame(SensitiveDataRedactor::MASK, $sanitized->context['db_dsn']);
        $this->assertSame(SensitiveDataRedactor::MASK, $sanitized->context['nested']['api_token']);
        $this->assertSame('nilai-aman', $sanitized->context['nested']['safe_field']);

        $this->assertSame(SensitiveDataRedactor::MASK, $sanitized->extra['redis_password']);
        $this->assertSame('req-12345678', $sanitized->extra['request_id']);
    }

    public function test_request_id_header_is_generated_preserved_and_attached_to_context(): void
    {
        $response = $this->get('/health/live');
        $response->assertOk();

        $generated = $response->headers->get(AttachRequestId::HEADER);
        $this->assertNotNull($generated);
        $this->assertGreaterThanOrEqual(8, strlen($generated));
        $this->assertSame($generated, Context::get('request_id'));

        $customId = 'req-ft21-trace-001';
        $preserved = $this->withHeaders([AttachRequestId::HEADER => $customId])->get('/health/live');
        $preserved->assertOk();
        $preserved->assertHeader(AttachRequestId::HEADER, $customId);
        $this->assertSame($customId, Context::get('request_id'));

        // Header tidak valid (mengandung newline/spasi/karakter berbahaya) harus diganti UUID baru.
        $invalid = $this->withHeaders([AttachRequestId::HEADER => 'bad id <script>'])->get('/health/live');
        $invalid->assertOk();
        $this->assertNotSame('bad id <script>', $invalid->headers->get(AttachRequestId::HEADER));
    }

    public function test_liveness_endpoint_returns_minimal_ok_without_db_or_redis(): void
    {
        DB::shouldReceive('connection')->never();
        Redis::shouldReceive('connection')->never();

        $response = $this->getJson('/health/live');

        $response->assertOk();
        $response->assertExactJson(['status' => 'ok']);
    }

    public function test_readiness_endpoint_returns_ok_when_db_and_redis_healthy(): void
    {
        $redisConn = \Mockery::mock();
        $redisConn->shouldReceive('ping')->once()->andReturn('PONG');
        Redis::shouldReceive('connection')->with('default')->once()->andReturn($redisConn);

        $response = $this->getJson('/health/ready');

        $response->assertOk();
        $response->assertExactJson([
            'status' => 'ok',
            'checks' => [
                'database' => 'ok',
                'redis' => 'ok',
            ],
        ]);
    }

    public function test_readiness_endpoint_returns_503_with_minimal_payload_when_dependency_fails(): void
    {
        $redisConn = \Mockery::mock();
        $redisConn->shouldReceive('ping')->once()->andThrow(new RuntimeException('redis://:topsecret@10.0.0.5:6379 refused'));
        Redis::shouldReceive('connection')->with('default')->once()->andReturn($redisConn);

        $response = $this->getJson('/health/ready');

        $response->assertStatus(503);
        $response->assertExactJson([
            'status' => 'degraded',
            'checks' => [
                'database' => 'ok',
                'redis' => 'fail',
            ],
        ]);

        // Pastikan tidak ada detail internal atau secret yang bocor pada respons publik.
        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('topsecret', $body);
        $this->assertStringNotContainsString('10.0.0.5', $body);
        $this->assertStringNotContainsString('refused', $body);
    }

    public function test_queue_and_redis_timeouts_are_aligned(): void
    {
        $job = new GenerateReportExport('test-id', false);

        $this->assertGreaterThan($job->timeout, (int) config('queue.connections.database.retry_after'));
        $this->assertTrue((bool) config('queue.connections.database.after_commit'));

        $this->assertGreaterThan($job->timeout, (int) config('queue.connections.redis.retry_after'));
        $this->assertTrue((bool) config('queue.connections.redis.after_commit'));

        $this->assertGreaterThan(0.0, (float) config('database.redis.default.timeout'));
        $this->assertLessThanOrEqual(5.0, (float) config('database.redis.default.timeout'));
    }
}
