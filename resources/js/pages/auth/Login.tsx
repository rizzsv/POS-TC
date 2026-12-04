import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';

type LoginProps = {
    status?: string | null;
};

export default function Login({ status }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        // Cegah submit berulang selama request berjalan.
        if (processing) {
            return;
        }

        post('/login', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <>
            <Head title="Masuk" />

            <main className="mx-auto flex min-h-screen w-full max-w-sm flex-col justify-center gap-6 px-6">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight">Masuk</h1>
                    <p className="text-sm text-muted-foreground">
                        Gunakan akun yang diberikan administrator.
                    </p>
                </div>

                {status ? (
                    <p className="rounded-md bg-muted px-3 py-2 text-sm text-muted-foreground">
                        {status}
                    </p>
                ) : null}

                <form onSubmit={submit} className="space-y-4" noValidate>
                    <div className="space-y-1.5">
                        <label htmlFor="email" className="text-sm font-medium">
                            Email
                        </label>
                        <input
                            id="email"
                            type="email"
                            autoComplete="username"
                            autoFocus
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            aria-invalid={errors.email ? true : undefined}
                            aria-describedby={errors.email ? 'email-error' : undefined}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                        />
                        {errors.email ? (
                            <p id="email-error" className="text-sm text-destructive">
                                {errors.email}
                            </p>
                        ) : null}
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="password" className="text-sm font-medium">
                            Password
                        </label>
                        <input
                            id="password"
                            type="password"
                            autoComplete="current-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            aria-invalid={errors.password ? true : undefined}
                            aria-describedby={errors.password ? 'password-error' : undefined}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                        />
                        {errors.password ? (
                            <p id="password-error" className="text-sm text-destructive">
                                {errors.password}
                            </p>
                        ) : null}
                    </div>

                    <Button type="submit" className="w-full" disabled={processing}>
                        {processing ? 'Memproses…' : 'Masuk'}
                    </Button>
                </form>
            </main>
        </>
    );
}
