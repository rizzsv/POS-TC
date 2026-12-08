import { useEffect, useRef, type FormEvent, type ReactNode } from 'react';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';

export function EditDialog({ title, open, onOpenChange, processing, children }: {
    title: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    processing: boolean;
    children: ReactNode;
}) {
    const opener = useRef<HTMLElement | null>(null);
    return (
        <Dialog open={open} onOpenChange={(next) => { if (!processing) onOpenChange(next); }}>
            <DialogContent
                aria-describedby={undefined}
                showCloseButton={!processing}
                onEscapeKeyDown={(event) => { if (processing) event.preventDefault(); }}
                onPointerDownOutside={(event) => { if (processing) event.preventDefault(); }}
                onOpenAutoFocus={() => {
                    const active = document.activeElement;
                    opener.current = active instanceof HTMLElement ? active : null;
                }}
                onCloseAutoFocus={(event) => {
                    if (opener.current?.isConnected) {
                        event.preventDefault();
                        opener.current.focus();
                    }
                }}
            >
                <DialogTitle>{title}</DialogTitle>
                {children}
            </DialogContent>
        </Dialog>
    );
}

export function useMutationGuard() {
    const pending = useRef(false);
    return (event: FormEvent<HTMLFormElement>, send: (finish: () => void) => void) => {
        event.preventDefault();
        if (pending.current) return;
        pending.current = true;
        send(() => { pending.current = false; });
    };
}

export function useFocusFirstInvalid(errors: Record<string, string | undefined>, processing: boolean) {
    const formRef = useRef<HTMLFormElement>(null);

    useEffect(() => {
        if (processing || Object.keys(errors).length === 0) return;
        formRef.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }, [errors, processing]);

    return formRef;
}
