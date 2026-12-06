<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\MapsDomainErrors;
use App\Http\Requests\Expenses\StoreExpenseRequest;
use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\CashService;
use App\Services\ExpenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Biaya operasional (FT-15).
 *
 * Saldo akun selalu diturunkan dari ledger `cash_movements`; halaman ini tidak
 * menyimpan maupun mengedit saldo. Keputusan Owner: saldo boleh negatif, dan
 * tanggal pembayaran tidak boleh melewati hari ini.
 */
class ExpenseController extends Controller
{
    use MapsDomainErrors;

    public function __construct(
        private readonly ExpenseService $expenses,
        private readonly CashService $cash,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $search = trim($request->string('search')->value());
        $categoryId = $request->string('category')->value();
        $from = $request->string('from')->value();
        $to = $request->string('to')->value();

        $expenses = Expense::query()
            ->where('business_id', $actor->business_id)
            ->when($search !== '', fn ($q) => $q->where('document_number', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%"))
            ->when($categoryId !== '', fn ($q) => $q->where('expense_category_id', $categoryId))
            ->when($from !== '', fn ($q) => $q->whereDate('paid_at', '>=', $from))
            ->when($to !== '', fn ($q) => $q->whereDate('paid_at', '<=', $to))
            ->orderByDesc('paid_at')
            ->orderByDesc('document_number')
            ->limit(100)
            ->get(['id', 'document_number', 'paid_at', 'amount', 'description', 'expense_category_id', 'account_id'])
            ->map(static fn (Expense $e): array => [
                'id' => $e->id,
                'document_number' => $e->document_number,
                'paid_at' => (string) $e->getAttribute('paid_at'),
                'amount' => (string) $e->amount,
                'description' => $e->description,
            ]);

        // Saldo akun diturunkan dari ledger; saldo negatif ditampilkan apa adanya.
        $accounts = Account::query()
            ->where('business_id', $actor->business_id)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'account_type'])
            ->map(fn (Account $a): array => [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'account_type' => $a->account_type,
                'balance' => (string) $this->cash->balanceOf($a),
            ]);

        return Inertia::render('expenses/Index', [
            'expenses' => $expenses,
            'accounts' => $accounts,
            'categories' => ExpenseCategory::query()
                ->where('business_id', $actor->business_id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'is_operating_expense']),
            'filters' => [
                'search' => $search,
                'category' => $categoryId,
                'from' => $from,
                'to' => $to,
            ],
            'today' => now($actor->business?->timezone ?: 'Asia/Jakarta')->toDateString(),
        ]);
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $expense = $this->expenses->create(
                $actor,
                $request->category(),
                $request->account(),
                $request->string('paid_at')->value(),
                $request->string('amount')->value(),
                $request->string('description')->value(),
                $request->string('idempotency_key')->value(),
            );
        } catch (DomainException $e) {
            $this->fail($e, [
                'EXPENSE_AMOUNT_INVALID' => 'amount',
                'EXPENSE_DATE_FUTURE' => 'paid_at',
                'EXPENSE_DESCRIPTION_REQUIRED' => 'description',
                'EXPENSE_CATEGORY_INACTIVE' => 'expense_category_id',
                'EXPENSE_ACCOUNT_INACTIVE' => 'account_id',
                'EXPENSE_IDEMPOTENCY_MISMATCH' => 'idempotency_key',
                'EXPENSE_IN_PROGRESS' => 'idempotency_key',
            ]);
        }

        return redirect()->route('expenses.index')
            ->with('status', "Biaya {$expense->document_number} berhasil dicatat.");
    }

    /**
     * Detail satu biaya.
     */
    public function show(Request $request, Expense $expense): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($expense->business_id !== $actor->business_id) {
            abort(404);
        }

        $expense->load(['category:id,name', 'account:id,code,name', 'createdBy:id,name']);

        return Inertia::render('expenses/Show', [
            'expense' => [
                'id' => $expense->id,
                'document_number' => $expense->document_number,
                'paid_at' => (string) $expense->getAttribute('paid_at'),
                'amount' => (string) $expense->amount,
                'description' => $expense->description,
                'category' => (string) ($expense->category?->getAttribute('name') ?? ''),
                'account' => (string) ($expense->account?->getAttribute('name') ?? ''),
                'recorded_by' => (string) ($expense->createdBy?->getAttribute('name') ?? ''),
            ],
        ]);
    }
}
