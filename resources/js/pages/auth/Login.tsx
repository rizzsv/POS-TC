import { Head, useForm } from '@inertiajs/react';
import { useEffect, useRef, type FormEvent } from 'react';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type LoginProps = {
    status?: string | null;
};

export default function Login({ status }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
    });

    const submitting = useRef(false);
    const emailInput = useRef<HTMLInputElement>(null);
    const passwordInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (processing) return;
        if (errors.email) emailInput.current?.focus();
        else if (errors.password) passwordInput.current?.focus();
    }, [errors, processing]);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (submitting.current || processing) return;

        post('/login', {
            onStart: () => { submitting.current = true; },
            onFinish: () => {
                submitting.current = false;
                reset('password');
            },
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

                {status ? <Alert variant="info">{status}</Alert> : null}

                <form onSubmit={submit} className="space-y-4" noValidate>
                    <div className="space-y-1.5">
                        <Label htmlFor="email">Email</Label>
                        <Input
                            ref={emailInput}
                            id="email"
                            type="email"
                            required
                            inputSize="lg"
                            className="focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            autoComplete="username"
                            autoFocus
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            aria-invalid={errors.email ? true : undefined}
                            aria-describedby={errors.email ? 'email-error' : undefined}
                        />
                        <FieldError id="email-error" message={errors.email} />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="password">Password</Label>
                        <Input
                            ref={passwordInput}
                            id="password"
                            type="password"
                            required
                            inputSize="lg"
                            className="focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            autoComplete="current-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            aria-invalid={errors.password ? true : undefined}
                            aria-describedby={errors.password ? 'password-error' : undefined}
                        />
                        <FieldError id="password-error" message={errors.password} />
                    </div>

                    <Button
                        type="submit"
                        size="lg"
                        className="w-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&>svg]:motion-reduce:animate-none"
                        loading={processing}
                    >
                        {processing ? 'Memproses…' : 'Masuk'}
                    </Button>
                </form>
            </main>
        </>
    );
}
