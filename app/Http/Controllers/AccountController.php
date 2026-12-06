<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\MapsDomainErrors;
use App\Http\Requests\Partners\StoreAccountRequest;
use App\Http\Requests\Partners\UpdateAccountRequest;
use App\Models\Account;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master akun kas/bank (FT-03).
 *
 * Seluruh query dibatasi `business_id` aktor; objek dari business lain
 * ditolak service sebagai 404 `BUSINESS_SCOPE_DENIED` agar keberadaannya
 * tidak bocor lewat 403.
 */
class AccountController extends Controller
{
    use MapsDomainErrors;

    public function __construct(private readonly AccountService $accounts) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $accounts = Account::query()
            ->where('business_id', $actor->business_id)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'account_type', 'is_active']);

        return Inertia::render('partners/Accounts', [
            'accounts' => $accounts,
            'can' => [
                'manage' => $actor->hasPermission('accounts.manage'),
            ],
        ]);
    }

    public function store(StoreAccountRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->accounts->create($actor, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('accounts.index')->with('status', 'Akun berhasil dibuat.');
    }

    public function update(UpdateAccountRequest $request, Account $account): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->accounts->update($actor, $account, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('accounts.index')->with('status', 'Akun berhasil diperbarui.');
    }

    public function destroy(Request $request, Account $account): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->accounts->delete($actor, $account);
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('accounts.index')->with('status', 'Akun berhasil dihapus.');
    }
}
