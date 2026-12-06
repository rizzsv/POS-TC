import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';

type NamedRow = { id: string; name: string };

type UserRow = {
    id: string;
    name: string;
    email: string;
    is_active: boolean;
    roles: string[];
    locations: string[];
};

type Props = {
    users: UserRow[];
    roles: NamedRow[];
    locations: NamedRow[];
    can: {
        create: boolean;
        update: boolean;
        manage_access: boolean;
    };
};

export default function UsersIndex({ users, roles, locations, can }: Props) {
    const [editing, setEditing] = useState<UserRow | null>(null);
    const [accessFor, setAccessFor] = useState<UserRow | null>(null);

    return (
        <>
            <Head title="Pengguna" />

            <main className="mx-auto flex min-h-screen w-full max-w-5xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Pengguna</h1>
                        <p className="text-sm text-muted-foreground">
                            Kelola akun, role, dan akses lokasi pada business Anda.
                        </p>
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.post('/logout');
                        }}
                    >
                        <Button type="submit" variant="outline">
                            Keluar
                        </Button>
                    </form>
                </header>

                {can.create ? <CreateUserForm roles={roles} locations={locations} /> : null}

                <section className="space-y-3">
                    <h2 className="text-lg font-medium">Daftar pengguna</h2>

                    {users.length === 0 ? (
                        <p className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                            Belum ada pengguna yang dapat Anda lihat.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Nama</th>
                                        <th className="px-3 py-2 font-medium">Email</th>
                                        <th className="px-3 py-2 font-medium">Status</th>
                                        <th className="px-3 py-2 font-medium">Role</th>
                                        <th className="px-3 py-2 font-medium">Lokasi</th>
                                        <th className="px-3 py-2 font-medium">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {users.map((user) => (
                                        <tr key={user.id} className="border-t">
                                            <td className="px-3 py-2">{user.name}</td>
                                            <td className="px-3 py-2 text-muted-foreground">{user.email}</td>
                                            <td className="px-3 py-2">
                                                {user.is_active ? 'Aktif' : 'Nonaktif'}
                                            </td>
                                            <td className="px-3 py-2">{user.roles.join(', ') || '—'}</td>
                                            <td className="px-3 py-2">{user.locations.join(', ') || '—'}</td>
                                            <td className="px-3 py-2">
                                                <div className="flex gap-2">
                                                    {can.update ? (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => {
                                                                setAccessFor(null);
                                                                setEditing(user);
                                                            }}
                                                        >
                                                            Ubah
                                                        </Button>
                                                    ) : null}

                                                    {can.manage_access ? (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() => {
                                                                setEditing(null);
                                                                setAccessFor(user);
                                                            }}
                                                        >
                                                            Akses
                                                        </Button>
                                                    ) : null}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                {editing ? (
                    <UpdateUserForm user={editing} onClose={() => setEditing(null)} />
                ) : null}

                {accessFor ? (
                    <AccessForm
                        user={accessFor}
                        roles={roles}
                        locations={locations}
                        onClose={() => setAccessFor(null)}
                    />
                ) : null}
            </main>
        </>
    );
}

function FieldError({ id, message }: { id: string; message?: string }) {
    if (!message) {
        return null;
    }

    return (
        <p id={id} className="text-sm text-destructive">
            {message}
        </p>
    );
}

function CreateUserForm({ roles, locations }: { roles: NamedRow[]; locations: NamedRow[] }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: '',
        password: '',
        phone: '',
        is_active: true,
        role_ids: [] as string[],
        location_ids: [] as string[],
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        post('/users', {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    return (
        <section className="space-y-3 rounded-md border p-4">
            <h2 className="text-lg font-medium">Tambah pengguna</h2>

            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                <div className="space-y-1.5">
                    <label htmlFor="create-name" className="text-sm font-medium">Nama</label>
                    <input
                        id="create-name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        aria-invalid={errors.name ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                    />
                    <FieldError id="create-name-error" message={errors.name} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="create-email" className="text-sm font-medium">Email</label>
                    <input
                        id="create-email"
                        type="email"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        aria-invalid={errors.email ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                    />
                    <FieldError id="create-email-error" message={errors.email} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="create-password" className="text-sm font-medium">Password awal</label>
                    <input
                        id="create-password"
                        type="password"
                        autoComplete="new-password"
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        aria-invalid={errors.password ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                    />
                    <FieldError id="create-password-error" message={errors.password} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="create-phone" className="text-sm font-medium">Telepon</label>
                    <input
                        id="create-phone"
                        value={data.phone}
                        onChange={(e) => setData('phone', e.target.value)}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <FieldError id="create-phone-error" message={errors.phone} />
                </div>

                <ChoiceList
                    legend="Role"
                    names="create-role"
                    options={roles}
                    selected={data.role_ids}
                    onChange={(ids) => setData('role_ids', ids)}
                    error={errors.role_ids}
                />

                <ChoiceList
                    legend="Akses lokasi"
                    names="create-location"
                    options={locations}
                    selected={data.location_ids}
                    onChange={(ids) => setData('location_ids', ids)}
                    error={errors.location_ids}
                />

                <div className="sm:col-span-2">
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Menyimpan…' : 'Simpan pengguna'}
                    </Button>
                </div>
            </form>
        </section>
    );
}

function UpdateUserForm({ user, onClose }: { user: UserRow; onClose: () => void }) {
    const { data, setData, put, processing, errors } = useForm({
        name: user.name,
        email: user.email,
        phone: '',
        is_active: user.is_active,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        put(`/users/${user.id}`, {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <section className="space-y-3 rounded-md border p-4">
            <div className="flex items-center justify-between">
                <h2 className="text-lg font-medium">Ubah {user.name}</h2>
                <Button type="button" size="sm" variant="ghost" onClick={onClose}>
                    Tutup
                </Button>
            </div>

            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                <div className="space-y-1.5">
                    <label htmlFor="update-name" className="text-sm font-medium">Nama</label>
                    <input
                        id="update-name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        aria-invalid={errors.name ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                    />
                    <FieldError id="update-name-error" message={errors.name} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="update-email" className="text-sm font-medium">Email</label>
                    <input
                        id="update-email"
                        type="email"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        aria-invalid={errors.email ? true : undefined}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                    />
                    <FieldError id="update-email-error" message={errors.email} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="update-phone" className="text-sm font-medium">Telepon</label>
                    <input
                        id="update-phone"
                        value={data.phone}
                        onChange={(e) => setData('phone', e.target.value)}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <FieldError id="update-phone-error" message={errors.phone} />
                </div>

                <div className="space-y-1.5">
                    <label htmlFor="update-active" className="text-sm font-medium">Status</label>
                    <select
                        id="update-active"
                        value={data.is_active ? 'aktif' : 'nonaktif'}
                        onChange={(e) => setData('is_active', e.target.value === 'aktif')}
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm outline-none"
                    >
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </select>
                    <FieldError id="update-active-error" message={errors.is_active} />
                </div>

                <div className="sm:col-span-2">
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Menyimpan…' : 'Simpan perubahan'}
                    </Button>
                </div>
            </form>
        </section>
    );
}

function AccessForm({
    user,
    roles,
    locations,
    onClose,
}: {
    user: UserRow;
    roles: NamedRow[];
    locations: NamedRow[];
    onClose: () => void;
}) {
    const roleIdsByName = roles.filter((r) => user.roles.includes(r.name)).map((r) => r.id);
    const locationIdsByName = locations.filter((l) => user.locations.includes(l.name)).map((l) => l.id);

    const { data, setData, put, processing, errors } = useForm({
        role_ids: roleIdsByName,
        location_ids: locationIdsByName,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        put(`/users/${user.id}/access`, {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <section className="space-y-3 rounded-md border p-4">
            <div className="flex items-center justify-between">
                <h2 className="text-lg font-medium">Akses {user.name}</h2>
                <Button type="button" size="sm" variant="ghost" onClick={onClose}>
                    Tutup
                </Button>
            </div>

            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                <ChoiceList
                    legend="Role"
                    names="access-role"
                    options={roles}
                    selected={data.role_ids}
                    onChange={(ids) => setData('role_ids', ids)}
                    error={errors.role_ids}
                />

                <ChoiceList
                    legend="Akses lokasi"
                    names="access-location"
                    options={locations}
                    selected={data.location_ids}
                    onChange={(ids) => setData('location_ids', ids)}
                    error={errors.location_ids}
                />

                <div className="sm:col-span-2">
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Menyimpan…' : 'Simpan akses'}
                    </Button>
                </div>
            </form>
        </section>
    );
}

function ChoiceList({
    legend,
    names,
    options,
    selected,
    onChange,
    error,
}: {
    legend: string;
    names: string;
    options: NamedRow[];
    selected: string[];
    onChange: (ids: string[]) => void;
    error?: string;
}) {
    const toggle = (id: string) => {
        onChange(selected.includes(id) ? selected.filter((v) => v !== id) : [...selected, id]);
    };

    return (
        <fieldset className="space-y-1.5">
            <legend className="text-sm font-medium">{legend}</legend>

            {options.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Tidak ada pilihan yang tersedia.
                </p>
            ) : (
                <div className="space-y-1">
                    {options.map((option) => (
                        <label key={option.id} className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                name={`${names}-${option.id}`}
                                checked={selected.includes(option.id)}
                                onChange={() => toggle(option.id)}
                            />
                            {option.name}
                        </label>
                    ))}
                </div>
            )}

            {error ? <p className="text-sm text-destructive">{error}</p> : null}
        </fieldset>
    );
}
