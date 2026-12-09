import { Head, router, useForm } from '@inertiajs/react';
import { AppShell } from '@/layouts/app-shell';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';

type NamedRow = { id: string; name: string };

type UnitRow = { id: string; code: string; name: string; allows_decimal: boolean };

type ProductUnitRow = {
    id: string;
    unit_id: string;
    conversion_factor: string;
    is_base_unit: boolean;
    purchase_price?: string;
    sale_price: string;
    unit: { id: string; code: string; name: string } | null;
};

type ProductRow = {
    id: string;
    sku: string;
    name: string;
    description: string | null;
    minimum_stock: string;
    is_active: boolean;
    category: { id: string; name: string } | null;
    base_unit: { id: string; code: string; name: string } | null;
    product_units: ProductUnitRow[];
};

type Paginated = {
    data: ProductRow[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Props = {
    products: Paginated;
    categories: NamedRow[];
    units: UnitRow[];
    filters: { search: string; category: string | null };
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
        manage_units: boolean;
        manage_categories: boolean;
        view_cost: boolean;
    };
};

export default function ProductsIndex({ products, categories, units, filters, can }: Props) {
    const [editing, setEditing] = useState<ProductRow | null>(null);
    const [unitsFor, setUnitsFor] = useState<ProductRow | null>(null);
    const [search, setSearch] = useState(filters.search);

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get('/products', search ? { search } : {}, { preserveState: true, replace: true });
    };

    return (
        <>
            <Head title="Produk" />

            <AppShell
                title="Produk"
                subtitle="Kelola barang, satuan, dan harga pada business Anda."
                actions={
                    can.manage_categories || can.manage_units ? (
                        <div className="flex gap-2">
                            {can.manage_categories ? (
                                <Button type="button" size="sm" variant="outline" onClick={() => router.get('/categories')}>
                                    Kategori
                                </Button>
                            ) : null}

                            {can.manage_units ? (
                                <Button type="button" size="sm" variant="outline" onClick={() => router.get('/units')}>
                                    Satuan
                                </Button>
                            ) : null}
                        </div>
                    ) : undefined
                }
            >
                <div className="flex flex-col gap-6">

                <form onSubmit={submitSearch} className="flex flex-wrap gap-2">
                    <input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Cari nama atau SKU"
                        aria-label="Cari produk"
                        className="h-9 flex-1 rounded-md border bg-background px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <Button type="submit" variant="outline">
                        Cari
                    </Button>
                    {can.create ? (
                        <Button
                            id="products-import-link"
                            type="button"
                            variant="outline"
                            onClick={() => router.get('/products/import')}
                        >
                            Impor CSV
                        </Button>
                    ) : null}
                </form>

                {can.create ? (
                    <CreateProductForm
                        categories={categories}
                        units={units}
                        canViewPurchasePrice={can.view_cost}
                    />
                ) : null}

                <section className="space-y-3">
                    <h2 className="text-lg font-medium">Daftar produk</h2>

                    {products.data.length === 0 ? (
                        <p className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                            Belum ada produk yang dapat Anda lihat.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">SKU</th>
                                        <th className="px-3 py-2 font-medium">Nama</th>
                                        <th className="px-3 py-2 font-medium">Kategori</th>
                                        <th className="px-3 py-2 font-medium">Satuan dasar</th>
                                        <th className="px-3 py-2 font-medium">Stok min.</th>
                                        <th className="px-3 py-2 font-medium">Status</th>
                                        <th className="px-3 py-2 font-medium">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {products.data.map((product) => {
                                        const base = product.product_units.find((row) => row.is_base_unit);

                                        return (
                                            <tr key={product.id} className="border-t">
                                                <td className="px-3 py-2 font-mono text-xs">{product.sku}</td>
                                                <td className="px-3 py-2">{product.name}</td>
                                                <td className="px-3 py-2 text-muted-foreground">
                                                    {product.category?.name ?? '—'}
                                                </td>
                                                <td className="px-3 py-2">
                                                    {product.base_unit?.code ?? '—'}
                                                    {base ? (
                                                        <span className="ml-2 text-xs text-muted-foreground">
                                                            jual {formatMoney(base.sale_price)}
                                                        </span>
                                                    ) : null}
                                                </td>
                                                <td className="px-3 py-2">{formatQty(product.minimum_stock)}</td>
                                                <td className="px-3 py-2">
                                                    {product.is_active ? 'Aktif' : 'Nonaktif'}
                                                </td>
                                                <td className="px-3 py-2">
                                                    <div className="flex gap-2">
                                                        {can.update ? (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => {
                                                                    setUnitsFor(null);
                                                                    setEditing(product);
                                                                }}
                                                            >
                                                                Ubah
                                                            </Button>
                                                        ) : null}

                                                        {can.update ? (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() => {
                                                                    setEditing(null);
                                                                    setUnitsFor(product);
                                                                }}
                                                            >
                                                                Satuan
                                                            </Button>
                                                        ) : null}

                                                        {can.delete ? (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() => {
                                                                    if (
                                                                        confirm(
                                                                            `Hapus produk ${product.sku}? Tindakan ini permanen.`,
                                                                        )
                                                                    ) {
                                                                        router.delete(`/products/${product.id}`, {
                                                                            preserveScroll: true,
                                                                        });
                                                                    }
                                                                }}
                                                            >
                                                                Hapus
                                                            </Button>
                                                        ) : null}
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}

                    <Pagination paginated={products} />
                </section>

                {editing ? (
                    <UpdateProductForm
                        product={editing}
                        categories={categories}
                        canViewPurchasePrice={can.view_cost}
                        onClose={() => setEditing(null)}
                    />
                ) : null}

                {unitsFor ? (
                    <ProductUnitsPanel
                        product={unitsFor}
                        units={units}
                        canUpdate={can.update}
                        canViewPurchasePrice={can.view_cost}
                        onClose={() => setUnitsFor(null)}
                    />
                ) : null}
                </div>
            </AppShell>
        </>
    );
}

function Pagination({ paginated }: { paginated: Paginated }) {
    if (paginated.last_page <= 1) {
        return null;
    }

    return (
        <div className="flex items-center justify-between text-sm text-muted-foreground">
            <span>
                Halaman {paginated.current_page} dari {paginated.last_page} — {paginated.total} produk
            </span>
            <div className="flex gap-2">
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={paginated.prev_page_url === null}
                    onClick={() => paginated.prev_page_url && router.get(paginated.prev_page_url)}
                >
                    Sebelumnya
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={paginated.next_page_url === null}
                    onClick={() => paginated.next_page_url && router.get(paginated.next_page_url)}
                >
                    Berikutnya
                </Button>
            </div>
        </div>
    );
}

function FieldError({ message }: { message?: string }) {
    if (!message) {
        return null;
    }

    return <p className="text-sm text-destructive">{message}</p>;
}

function CreateProductForm({
    categories,
    units,
    canViewPurchasePrice,
}: {
    categories: NamedRow[];
    units: UnitRow[];
    canViewPurchasePrice: boolean;
}) {
    const { data, setData, post, processing, errors, reset, transform } = useForm({
        sku: '',
        name: '',
        description: '',
        category_id: '',
        base_unit_id: '',
        minimum_stock: '0',
        purchase_price: '0',
        sale_price: '0',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        transform((formData) => {
            if (canViewPurchasePrice) {
                return formData;
            }

            const { purchase_price: _omitted, ...rest } = formData;
            return rest;
        });

        post('/products', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <section className="space-y-3 rounded-md border p-4">
            <h2 className="text-lg font-medium">Tambah produk</h2>

            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                <div className="space-y-1.5">
                    <label htmlFor="create-sku" className="text-sm font-medium">
                        SKU
                    </label>
                    <input
                        id="create-sku"
                        value={data.sku}
                        onChange={(e) => setData('sku', e.target.value)}
                        aria-invalid={errors.sku ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 font-mono text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                    />
                    <FieldError message={errors.sku} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="create-name" className="text-sm font-medium">
                        Nama
                    </label>
                    <input
                        id="create-name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        aria-invalid={errors.name ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                    />
                    <FieldError message={errors.name} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="create-category" className="text-sm font-medium">
                        Kategori
                    </label>
                    <select
                        id="create-category"
                        value={data.category_id}
                        onChange={(e) => setData('category_id', e.target.value)}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                    >
                        <option value="">Tanpa kategori</option>
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </select>
                    <FieldError message={errors.category_id} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="create-base-unit" className="text-sm font-medium">
                        Satuan dasar
                    </label>
                    <select
                        id="create-base-unit"
                        value={data.base_unit_id}
                        onChange={(e) => setData('base_unit_id', e.target.value)}
                        aria-invalid={errors.base_unit_id ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                    >
                        <option value="">Pilih satuan</option>
                        {units.map((unit) => (
                            <option key={unit.id} value={unit.id}>
                                {unit.code} — {unit.name}
                            </option>
                        ))}
                    </select>
                    <FieldError message={errors.base_unit_id} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="create-min" className="text-sm font-medium">
                        Stok minimum
                    </label>
                    <input
                        id="create-min"
                        value={data.minimum_stock}
                        onChange={(e) => setData('minimum_stock', e.target.value)}
                        inputMode="decimal"
                        aria-invalid={errors.minimum_stock ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                    />
                    <FieldError message={errors.minimum_stock} />
                </div>

                {canViewPurchasePrice ? (
                    <div className="space-y-1.5">
                        <label htmlFor="create-purchase" className="text-sm font-medium">
                            Harga beli acuan
                        </label>
                        <input
                            id="create-purchase"
                            value={data.purchase_price}
                            onChange={(e) => setData('purchase_price', e.target.value)}
                            inputMode="decimal"
                            aria-invalid={errors.purchase_price ? true : undefined}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                        />
                        <FieldError message={errors.purchase_price} />
                    </div>
                ) : null}

                <div className="space-y-1.5">
                    <label htmlFor="create-sale" className="text-sm font-medium">
                        Harga jual
                    </label>
                    <input
                        id="create-sale"
                        value={data.sale_price}
                        onChange={(e) => setData('sale_price', e.target.value)}
                        inputMode="decimal"
                        aria-invalid={errors.sale_price ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                    />
                    <FieldError message={errors.sale_price} />
                </div>

                <div className="flex items-end">
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Menyimpan…' : 'Simpan produk'}
                    </Button>
                </div>
            </form>
        </section>
    );
}

function UpdateProductForm({
    product,
    categories,
    canViewPurchasePrice,
    onClose,
}: {
    product: ProductRow;
    categories: NamedRow[];
    canViewPurchasePrice: boolean;
    onClose: () => void;
}) {
    const base = product.product_units.find((row) => row.is_base_unit);

    const { data, setData, put, processing, errors, transform } = useForm({
        sku: product.sku,
        name: product.name,
        description: product.description ?? '',
        category_id: product.category?.id ?? '',
        minimum_stock: product.minimum_stock,
        is_active: product.is_active,
        purchase_price: base?.purchase_price ?? '0',
        sale_price: base?.sale_price ?? '0',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        transform((formData) => {
            if (canViewPurchasePrice) {
                return formData;
            }

            const { purchase_price: _omitted, ...rest } = formData;
            return rest;
        });

        put(`/products/${product.id}`, { preserveScroll: true, onSuccess: () => onClose() });
    };

    return (
        <section className="space-y-3 rounded-md border p-4">
            <div className="flex items-center justify-between">
                <h2 className="text-lg font-medium">Ubah produk {product.sku}</h2>
                <Button type="button" variant="ghost" size="sm" onClick={onClose}>
                    Tutup
                </Button>
            </div>

            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                <div className="space-y-1.5">
                    <label htmlFor="update-sku" className="text-sm font-medium">
                        SKU
                    </label>
                    <input
                        id="update-sku"
                        value={data.sku}
                        onChange={(e) => setData('sku', e.target.value)}
                        aria-invalid={errors.sku ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 font-mono text-sm aria-invalid:border-destructive"
                    />
                    <FieldError message={errors.sku} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="update-name" className="text-sm font-medium">
                        Nama
                    </label>
                    <input
                        id="update-name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        aria-invalid={errors.name ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                    />
                    <FieldError message={errors.name} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="update-category" className="text-sm font-medium">
                        Kategori
                    </label>
                    <select
                        id="update-category"
                        value={data.category_id}
                        onChange={(e) => setData('category_id', e.target.value)}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                    >
                        <option value="">Tanpa kategori</option>
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </select>
                    <FieldError message={errors.category_id} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="update-min" className="text-sm font-medium">
                        Stok minimum
                    </label>
                    <input
                        id="update-min"
                        value={data.minimum_stock}
                        onChange={(e) => setData('minimum_stock', e.target.value)}
                        inputMode="decimal"
                        aria-invalid={errors.minimum_stock ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                    />
                    <FieldError message={errors.minimum_stock} />
                </div>

                {canViewPurchasePrice ? (
                    <div className="space-y-1.5">
                        <label htmlFor="update-purchase" className="text-sm font-medium">
                            Harga beli acuan
                        </label>
                        <input
                            id="update-purchase"
                            value={data.purchase_price}
                            onChange={(e) => setData('purchase_price', e.target.value)}
                            inputMode="decimal"
                            aria-invalid={errors.purchase_price ? true : undefined}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                        />
                        <FieldError message={errors.purchase_price} />
                    </div>
                ) : null}

                <div className="space-y-1.5">
                    <label htmlFor="update-sale" className="text-sm font-medium">
                        Harga jual
                    </label>
                    <input
                        id="update-sale"
                        value={data.sale_price}
                        onChange={(e) => setData('sale_price', e.target.value)}
                        inputMode="decimal"
                        aria-invalid={errors.sale_price ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                    />
                    <FieldError message={errors.sale_price} />
                </div>

                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={data.is_active}
                        onChange={(e) => setData('is_active', e.target.checked)}
                    />
                    Aktif
                </label>

                <div className="flex items-end gap-2">
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Menyimpan…' : 'Simpan perubahan'}
                    </Button>
                </div>
            </form>
        </section>
    );
}

function ProductUnitsPanel({
    product,
    units,
    canUpdate,
    canViewPurchasePrice,
    onClose,
}: {
    product: ProductRow;
    units: UnitRow[];
    canUpdate: boolean;
    canViewPurchasePrice: boolean;
    onClose: () => void;
}) {
    return (
        <section className="space-y-3 rounded-md border p-4">
            <div className="flex items-center justify-between">
                <h2 className="text-lg font-medium">Satuan produk {product.sku}</h2>
                <Button type="button" variant="ghost" size="sm" onClick={onClose}>
                    Tutup
                </Button>
            </div>

            <div className="overflow-x-auto rounded-md border">
                <table className="w-full text-left text-sm">
                    <thead className="bg-muted text-muted-foreground">
                        <tr>
                            <th className="px-3 py-2 font-medium">Satuan</th>
                            <th className="px-3 py-2 font-medium">Faktor</th>
                            {canViewPurchasePrice ? (
                                <th className="px-3 py-2 font-medium">Harga beli</th>
                            ) : null}
                            <th className="px-3 py-2 font-medium">Harga jual</th>
                            <th className="px-3 py-2 font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        {product.product_units.map((row) => (
                            <tr key={row.id} className="border-t">
                                <td className="px-3 py-2">
                                    {row.unit?.code ?? '—'}
                                    {row.is_base_unit ? (
                                        <span className="ml-2 text-xs text-muted-foreground">dasar</span>
                                    ) : null}
                                </td>
                                <td className="px-3 py-2 font-mono text-xs">
                                    {Number(row.conversion_factor)}
                                </td>
                                {canViewPurchasePrice ? (
                                    <td className="px-3 py-2">
                                        {row.purchase_price !== undefined
                                            ? formatMoney(row.purchase_price)
                                            : '—'}
                                    </td>
                                ) : null}
                                <td className="px-3 py-2">{formatMoney(row.sale_price)}</td>
                                <td className="px-3 py-2">
                                    {canUpdate && !row.is_base_unit ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => {
                                                if (confirm(`Hapus satuan ini dari ${product.sku}?`)) {
                                                    router.delete(
                                                        `/products/${product.id}/units/${row.id}`,
                                                        { preserveScroll: true },
                                                    );
                                                }
                                            }}
                                        >
                                            Hapus
                                        </Button>
                                    ) : (
                                        <span className="text-xs text-muted-foreground">—</span>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {canUpdate ? (
                <AddUnitForm product={product} units={units} existing={product.product_units} />
            ) : null}
        </section>
    );
}

function AddUnitForm({
    product,
    units,
    existing,
}: {
    product: ProductRow;
    units: UnitRow[];
    existing: ProductUnitRow[];
}) {
    const taken = new Set(existing.map((row) => row.unit_id));
    const available = units.filter((unit) => !taken.has(unit.id));

    const { data, setData, post, processing, errors, reset } = useForm({
        unit_id: '',
        conversion_factor: '12',
        purchase_price: '0',
        sale_price: '0',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        post(`/products/${product.id}/units`, {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    if (available.length === 0) {
        return (
            <p className="rounded-md border border-dashed px-4 py-3 text-center text-sm text-muted-foreground">
                Semua satuan sudah terpasang pada produk ini.
            </p>
        );
    }

    return (
        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5" noValidate>
            <div className="space-y-1.5 sm:col-span-2">
                <label htmlFor="add-unit" className="text-sm font-medium">
                    Satuan kemasan
                </label>
                <select
                    id="add-unit"
                    value={data.unit_id}
                    onChange={(e) => setData('unit_id', e.target.value)}
                    aria-invalid={errors.unit_id ? true : undefined}
                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                >
                    <option value="">Pilih satuan</option>
                    {available.map((unit) => (
                        <option key={unit.id} value={unit.id}>
                            {unit.code} — {unit.name}
                        </option>
                    ))}
                </select>
                <FieldError message={errors.unit_id} />
            </div>

            <div className="space-y-1.5">
                <label htmlFor="add-factor" className="text-sm font-medium">
                    Faktor
                </label>
                <input
                    id="add-factor"
                    value={data.conversion_factor}
                    onChange={(e) => setData('conversion_factor', e.target.value)}
                    inputMode="numeric"
                    aria-invalid={errors.conversion_factor ? true : undefined}
                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                />
                <FieldError message={errors.conversion_factor} />
            </div>

            <div className="space-y-1.5">
                <label htmlFor="add-sale" className="text-sm font-medium">
                    Harga jual
                </label>
                <input
                    id="add-sale"
                    value={data.sale_price}
                    onChange={(e) => setData('sale_price', e.target.value)}
                    inputMode="decimal"
                    aria-invalid={errors.sale_price ? true : undefined}
                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                />
                <FieldError message={errors.sale_price} />
            </div>

            <div className="flex items-end">
                <Button type="submit" disabled={processing}>
                    Tambah
                </Button>
            </div>
        </form>
    );
}

function formatMoney(value: string | number): string {
    const numeric = typeof value === 'number' ? value : Number(value);

    if (Number.isNaN(numeric)) {
        return String(value);
    }

    return numeric.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 4 });
}

function formatQty(value: string | number): string {
    const numeric = typeof value === 'number' ? value : Number(value);

    if (Number.isNaN(numeric)) {
        return String(value);
    }

    return numeric.toLocaleString('id-ID', { maximumFractionDigits: 6 });
}
