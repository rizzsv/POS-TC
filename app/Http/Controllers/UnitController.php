<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Requests\Products\StoreUnitRequest;
use App\Http\Requests\Products\UpdateUnitRequest;
use App\Models\Unit;
use App\Models\User;
use App\Services\UnitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function __construct(private readonly UnitService $units) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $units = Unit::query()
            ->where('business_id', $actor->business_id)
            ->withCount('productUnits')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'allows_decimal']);

        return Inertia::render('units/Index', [
            'units' => $units,
            'can' => [
                'manage' => $actor->hasPermission('units.manage'),
            ],
        ]);
    }

    public function store(StoreUnitRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->units->create($actor, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('units.index')->with('status', 'Satuan berhasil dibuat.');
    }

    public function update(UpdateUnitRequest $request, Unit $unit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->units->update($actor, $unit, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('units.index')->with('status', 'Satuan berhasil diperbarui.');
    }

    public function destroy(Request $request, Unit $unit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->units->delete($actor, $unit);
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('units.index')->with('status', 'Satuan berhasil dihapus.');
    }

    /**
     * Memetakan domain error ke pesan validasi pada field yang tepat.
     *
     * `DomainException` FT-01 merender pesan pada key `authorization` lewat
     * `back()->withErrors()`, yang tidak di-share ke props Inertia sehingga
     * pengguna hanya melihat 422 tanpa penjelasan. `ValidationException`
     * memakai jalur validasi standar dan menaruh pesan pada field yang benar.
     */
    private function fail(DomainException $e): never
    {
        $field = match ($e->errorCode) {
            'CATEGORY_NAME_DUPLICATE' => 'name',
            'CATEGORY_IN_USE' => 'name',
            'UNIT_CODE_DUPLICATE' => 'code',
            'UNIT_IN_USE' => 'code',
            default => 'authorization',
        };

        throw ValidationException::withMessages([$field => $e->getMessage()]);
    }
}
