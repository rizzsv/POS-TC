import { Head } from '@inertiajs/react';

export default function Welcome() {
    return (
        <>
            <Head title="System ready" />

            <main className="mx-auto flex min-h-screen max-w-2xl flex-col justify-center gap-4 px-6">
                <h1 className="text-2xl font-semibold tracking-tight">Platform foundation ready</h1>
                <p className="text-sm text-muted-foreground">
                    Laravel + Inertia + React + TypeScript strict + Tailwind CSS.
                </p>
            </main>
        </>
    );
}
