<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Endpoint health check terpisah (FT-21):
 *
 * - `/health/live`: liveness probe — TIDAK menyentuh database maupun Redis.
 * - `/health/ready`: readiness probe — memeriksa PostgreSQL dan Redis dengan
 *   timeout singkat. Respons publik minimal tanpa detail internal.
 */
class HealthController extends Controller
{
    public function live(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
        ], Response::HTTP_OK);
    }

    public function ready(): JsonResponse
    {
        $databaseOk = $this->checkDatabase();
        $redisOk = $this->checkRedis();

        $ready = $databaseOk && $redisOk;

        return response()->json([
            'status' => $ready ? 'ok' : 'degraded',
            'checks' => [
                'database' => $databaseOk ? 'ok' : 'fail',
                'redis' => $redisOk ? 'ok' : 'fail',
            ],
        ], $ready ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE);
    }

    private function checkDatabase(): bool
    {
        try {
            $connection = DB::connection();

            if ($connection->getDriverName() === 'pgsql') {
                $connection->statement("SET LOCAL statement_timeout = '2000ms'");
            }

            $connection->select('SELECT 1');

            return true;
        } catch (Throwable $e) {
            Log::warning('health.readiness.database_failed', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function checkRedis(): bool
    {
        try {
            $pong = Redis::connection('default')->ping();

            return $pong === true || $pong === 'PONG' || (is_string($pong) && str_contains(strtoupper($pong), 'PONG'));
        } catch (Throwable $e) {
            Log::warning('health.readiness.redis_failed', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
