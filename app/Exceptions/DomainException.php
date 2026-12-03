<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Domain error FT-01 yang dipetakan ke HTTP 403/422 tanpa membocorkan
 * detail internal. Pesan sengaja generik dan tidak menyebut ID objek.
 */
class DomainException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = Response::HTTP_FORBIDDEN,
    ) {
        parent::__construct($message);
    }

    public static function lastOwner(): self
    {
        return new self(
            'Tidak dapat melakukan aksi ini: business harus memiliki minimal satu Owner aktif.',
            'LAST_OWNER_PROTECTED',
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }

    public static function crossBusiness(): self
    {
        return new self(
            'Objek tidak ditemukan pada business Anda.',
            'BUSINESS_SCOPE_DENIED',
            Response::HTTP_NOT_FOUND,
        );
    }

    public static function locationScope(): self
    {
        return new self(
            'Anda tidak memiliki akses ke lokasi tersebut.',
            'LOCATION_SCOPE_DENIED',
        );
    }

    public static function privilegeEscalation(): self
    {
        return new self(
            'Anda tidak dapat memberikan hak akses yang tidak Anda miliki.',
            'PRIVILEGE_ESCALATION_DENIED',
        );
    }

    public function render(Request $request): Response|JsonResponse
    {
        $payload = [
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
        ];

        if ($request->expectsJson()) {
            return response()->json($payload, $this->status);
        }

        return back()->withErrors(['authorization' => $this->getMessage()])
            ->setStatusCode($this->status);
    }
}
