import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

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
                    <h2 className="text-lg font-semibold">Daftar pengguna</h2>

                    {users.length === 0 ? (
                        <EmptyState title="Belum ada pengguna yang dapat Anda lihat." />
                    ) : (
                        <Table>
                            <TableHeader>
                                <tr>
                                    <TableHead>Nama</TableHead>
                                    <TableHead>Email</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Role</TableHead>
                                    <TableHead>Lokasi</TableHead>
                                    <TableHead>Aksi</TableHead>
                                </tr>
                            </TableHeader>
                            <TableBody>
                                {users.map((user) => (
                                    <TableRow key={user.id}>
                                        <TableCell className="font-medium">{user.name}</TableCell>
                                        <TableCell className="text-muted-foreground">{user.email}</TableCell>
                                        <TableCell>
                                            <Badge variant={user.is_active ? 'success' : 'neutral'}>
                                                {user.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>{user.roles.join(', ') || '—'}</TableCell>
                                        <TableCell>{user.locations.join(', ') || '—'}</TableCell>
                                        <TableCell>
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
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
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
        <section className="space-y-3 rounded-lg border border-border bg-card p-4">
            <h2 className="text-lg font-semibold">Tambah pengguna</h2>

            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                <div className="space-y-1.5">
                    <Label htmlFor="create-name">Nama</Label>
                    <Input
                        id="create-name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        aria-invalid={errors.name ? true : undefined}
                        aria-describedby={errors.name ? 'create-name-error' : undefined}
                    />
                    <FieldError id="create-name-error" message={errors.name} />
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="create-email">Email</Label>
                    <Input
                        id="create-email"
                        type="email"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        aria-invalid={errors.email ? true : undefined}
                        aria-describedby={errors.email ? 'create-email-error' : undefined}
                    />
                    <FieldError id="create-email-error" message={errors.email} />
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="create-password">Password awal</Label>
                    <Input
                        id="create-password"
                        type="password"
                        autoComplete="new-password"
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        aria-invalid={errors.password ? true : undefined}
                        aria-describedby={errors.password ? 'create-password-error' : undefined}
                    />
                    <FieldError id="create-password-error" message={errors.password} />
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="create-phone">Telepon</Label>
                    <Input
                        id="create-phone"
                        value={data.phone}
                        onChange={(e) => setData('phone', e.target.value)}
                        aria-invalid={errors.phone ? true : undefined}
                        aria-describedby={errors.phone ? 'create-phone-error' : undefined}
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
                    <Button type="submit" loading={processing}>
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
        <section className="space-y-3 rounded-lg border border-border bg-card p-4">
            <div className="flex items-center justify-between">
                <h2 className="text-lg font-semibold">Ubah {user.name}</h2>
                <Button type="button" size="sm" variant="ghost" onClick={onClose}>
                    Tutup
                </Button>
            </div>

            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                <div className="space-y-1.5">
                    <Label htmlFor="update-name">Nama</Label>
                    <Input
                        id="update-name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        aria-invalid={errors.name ? true : undefined}
                        aria-describedby={errors.name ? 'update-name-error' : undefined}
                    />
                    <FieldError id="update-name-error" message={errors.name} />
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="update-email">Email</Label>
                    <Input
                        id="update-email"
                        type="email"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        aria-invalid={errors.email ? true : undefined}
                        aria-describedby={errors.email ? 'update-email-error' : undefined}
                    />
                    <FieldError id="update-email-error" message={errors.email} />
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="update-phone">Telepon</Label>
                    <Input
                        id="update-phone"
                        value={data.phone}
                        onChange={(e) => setData('phone', e.target.value)}
                        aria-invalid={errors.phone ? true : undefined}
                        aria-describedby={errors.phone ? 'update-phone-error' : undefined}
                    />
                    <FieldError id="update-phone-error" message={errors.phone} />
                </div>

                <div className="space-y-1.5">
                    <Label htmlFor="update-active">Status</Label>
                    <NativeSelect
                        id="update-active"
                        value={data.is_active ? 'aktif' : 'nonaktif'}
                        onChange={(e) => setData('is_active', e.target.value === 'aktif')}
                        aria-invalid={errors.is_active ? true : undefined}
                        aria-describedby={errors.is_active ? 'update-active-error' : undefined}
                    >
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </NativeSelect>
                    <FieldError id="update-active-error" message={errors.is_active} />
                </div>

                <div className="sm:col-span-2">
                    <Button type="submit" loading={processing}>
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
        <section className="space-y-3 rounded-lg border border-border bg-card p-4">
            <div className="flex items-center justify-between">
                <h2 className="text-lg font-semibold">Akses {user.name}</h2>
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
                    <Button type="submit" loading={processing}>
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
            <legend className="text-[13px] leading-[18px] font-medium text-foreground">{legend}</legend>

            {options.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Tidak ada pilihan yang tersedia.
                </p>
            ) : (
                <div className="space-y-1.5">
                    {options.map((option) => (
                        <label key={option.id} className="flex items-center gap-2 text-sm text-foreground">
                            <Checkbox
                                name={`${names}-${option.id}`}
                                checked={selected.includes(option.id)}
                                onChange={() => toggle(option.id)}
                            />
                            {option.name}
                        </label>
                    ))}
                </div>
            )}

            <FieldError id={`${names}-error`} message={error} />
        </fieldset>
    );
}
