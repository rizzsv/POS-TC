import * as React from "react"
import { X } from "lucide-react"
import { Toast as ToastPrimitive } from "radix-ui"
import { cn } from "@/lib/utils"

type ToastVariant = "default" | "success" | "warning" | "destructive" | "info"

type ToastItem = {
  id: string
  title: string
  description?: string
  variant?: ToastVariant
}

type ToastContextValue = {
  notify: (toast: Omit<ToastItem, "id"> & { id?: string }) => void
}

const ToastContext = React.createContext<ToastContextValue | null>(null)

const VARIANT_CLASSES: Record<ToastVariant, string> = {
  default: "border-border bg-popover text-popover-foreground",
  success: "border-success/30 bg-success-subtle text-success-text",
  warning: "border-warning/30 bg-warning-subtle text-warning-text",
  destructive:
    "border-destructive/35 bg-destructive-subtle text-destructive-text",
  info: "border-info/30 bg-info-subtle text-info-text",
}

function useToast(): ToastContextValue {
  const ctx = React.useContext(ToastContext)
  if (!ctx) {
    return {
      notify: () => undefined,
    }
  }
  return ctx
}

function ToastProvider({ children }: { children: React.ReactNode }) {
  const [items, setItems] = React.useState<ToastItem[]>([])

  const notify = React.useCallback(
    (incoming: Omit<ToastItem, "id"> & { id?: string }) => {
      const id =
        incoming.id ?? `${Date.now()}-${Math.random().toString(36).slice(2, 7)}`

      setItems((prev) => {
        // Cegah duplikasi notifikasi dengan judul dan pesan identik yang masih tampil.
        const duplicate = prev.some(
          (item) =>
            item.id === id ||
            (item.title === incoming.title &&
              item.description === incoming.description)
        )
        if (duplicate) {
          return prev
        }
        return [...prev, { ...incoming, id }]
      })
    },
    []
  )

  const dismiss = (id: string) => {
    setItems((prev) => prev.filter((item) => item.id !== id))
  }

  return (
    <ToastContext.Provider value={{ notify }}>
      <ToastPrimitive.Provider swipeDirection="right" duration={4000}>
        {children}
        {items.map((item) => {
          const variant = item.variant ?? "default"
          const isDestructive = variant === "destructive"

          return (
            <ToastPrimitive.Root
              key={item.id}
              open
              onOpenChange={(open) => {
                if (!open) {
                  dismiss(item.id)
                }
              }}
              // `foreground` memetakan aria-live="assertive" untuk error kritis;
              // `background` memetakan aria-live="polite" untuk feedback biasa.
              type={isDestructive ? "foreground" : "background"}
              duration={isDestructive ? 60000 : 4000}
              data-slot="toast"
              data-variant={variant}
              className={cn(
                "group pointer-events-auto relative flex w-full items-start justify-between gap-3 rounded-lg border p-3.5 shadow-sm transition-opacity duration-200 ease-out",
                VARIANT_CLASSES[variant]
              )}
            >
              <div className="space-y-0.5 text-sm">
                <ToastPrimitive.Title className="font-medium">
                  {item.title}
                </ToastPrimitive.Title>
                {item.description ? (
                  <ToastPrimitive.Description className="text-xs opacity-90">
                    {item.description}
                  </ToastPrimitive.Description>
                ) : null}
              </div>
              <ToastPrimitive.Close
                aria-label="Tutup notifikasi"
                className="inline-flex size-6 shrink-0 items-center justify-center rounded-sm opacity-75 transition-opacity hover:opacity-100 focus-visible:ring-[3px] focus-visible:ring-ring/50 outline-none"
              >
                <X className="size-3.5" />
              </ToastPrimitive.Close>
            </ToastPrimitive.Root>
          )
        })}
        <ToastPrimitive.Viewport className="fixed inset-x-4 bottom-4 z-50 flex max-h-screen flex-col gap-2 sm:inset-x-auto sm:right-4 sm:w-full sm:max-w-sm" />
      </ToastPrimitive.Provider>
    </ToastContext.Provider>
  )
}

export { ToastProvider, useToast, type ToastItem, type ToastVariant }
