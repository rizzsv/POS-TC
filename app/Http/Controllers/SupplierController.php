<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\MapsDomainErrors;
use App\Http\Requests\Partners\StoreSupplierRequest;
use App\Http\Requests\Partners\UpdateSupplierRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master pemasok (FT-03).
 *
 * Seluruh query dibatasi `business_id` aktor; objek dari business lain
 * ditolak service sebagai 404 `BUSINESS_SCOPE_DENIED` agar keberadaannya
 * tidak bocor lewat 403.
 */
class SupplierController extends Controller
{
    use MapsDomainErrors;

    public function __construct(private readonly SupplierService $suppliers) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $suppliers = Supplier::query()
            ->where('business_id', $actor->business_id)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'phone', 'email', 'is_active']);

        return Inertia::render('partners/Suppliers', [
            'suppliers' => $suppliers,
            'can' => [
                'manage' => $actor->hasPermission('suppliers.manage'),
            ],
        ]);
    }

    public function store(StoreSupplierRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->suppliers->create($actor, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('suppliers.index')->with('status', 'Pemasok berhasil dibuat.');
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->suppliers->update($actor, $supplier, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('suppliers.index')->with('status', 'Pemasok berhasil diperbarui.');
    }

    public function destroy(Request $request, Supplier $supplier): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->suppliers->delete($actor, $supplier);
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('suppliers.index')->with('status', 'Pemasok berhasil dihapus.');
    }
}
