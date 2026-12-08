import * as React from "react"
import { cva, type VariantProps } from "class-variance-authority"
import { cn } from "@/lib/utils"

const alertVariants = cva(
  "relative w-full rounded-lg border px-3.5 py-2.5 text-sm [&>svg]:size-4 [&>svg]:shrink-0",
  {
    variants: {
      variant: {
        default: "border-border bg-surface-subtle text-foreground",
        info: "border-info/25 bg-info-subtle text-info-text",
        success: "border-success/25 bg-success-subtle text-success-text",
        warning: "border-warning/25 bg-warning-subtle text-warning-text",
        destructive:
          "border-destructive/30 bg-destructive-subtle text-destructive-text",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  }
)

type AlertProps = React.ComponentProps<"div"> &
  VariantProps<typeof alertVariants>

function Alert({ className, variant = "default", role, ...props }: AlertProps) {
  const resolvedRole =
    role ?? (variant === "destructive" ? "alert" : "status")

  return (
    <div
      role={resolvedRole}
      data-slot="alert"
      data-variant={variant}
      className={cn(alertVariants({ variant, className }))}
      {...props}
    />
  )
}

function AlertTitle({ className, ...props }: React.ComponentProps<"p">) {
  return (
    <p
      data-slot="alert-title"
      className={cn("font-medium leading-5", className)}
      {...props}
    />
  )
}

function AlertDescription({
  className,
  ...props
}: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="alert-description"
      className={cn("text-sm leading-5", className)}
      {...props}
    />
  )
}

export { Alert, AlertDescription, AlertTitle, alertVariants, type AlertProps }
