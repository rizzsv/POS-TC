<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\MapsDomainErrors;
use App\Http\Requests\Partners\StorePaymentMethodRequest;
use App\Http\Requests\Partners\UpdatePaymentMethodRequest;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\PaymentMethodService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master metode pembayaran (FT-03).
 *
 * Seluruh query dibatasi `business_id` aktor; objek dari business lain
 * ditolak service sebagai 404 `BUSINESS_SCOPE_DENIED` agar keberadaannya
 * tidak bocor lewat 403.
 */
class PaymentMethodController extends Controller
{
    use MapsDomainErrors;

    public function __construct(private readonly PaymentMethodService $paymentMethods) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $paymentMethods = PaymentMethod::query()
            ->where('business_id', $actor->business_id)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'method_type', 'is_active']);

        return Inertia::render('partners/PaymentMethods', [
            'paymentMethods' => $paymentMethods,
            'can' => [
                'manage' => $actor->hasPermission('payment_methods.manage'),
            ],
        ]);
    }

    public function store(StorePaymentMethodRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->paymentMethods->create($actor, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('payment-methods.index')->with('status', 'Metode pembayaran berhasil dibuat.');
    }

    public function update(UpdatePaymentMethodRequest $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->paymentMethods->update($actor, $paymentMethod, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('payment-methods.index')->with('status', 'Metode pembayaran berhasil diperbarui.');
    }

    public function destroy(Request $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->paymentMethods->delete($actor, $paymentMethod);
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('payment-methods.index')->with('status', 'Metode pembayaran berhasil dihapus.');
    }
}
