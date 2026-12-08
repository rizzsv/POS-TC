import * as React from "react"
import { Label } from "@/components/ui/label"
import { cn } from "@/lib/utils"

function FieldError({
  id,
  message,
  className,
}: {
  id?: string
  message?: string
  className?: string
}) {
  if (!message) {
    return null
  }

  // Mempertahankan tag <p> dengan kelas `text-destructive` agar kompatibel
  // dengan kontrak validasi E2E eksisting (`p.text-destructive`).
  return (
    <p
      id={id}
      data-slot="field-error"
      role="alert"
      className={cn("text-xs leading-4 text-destructive", className)}
    >
      {message}
    </p>
  )
}

function FieldHelper({
  id,
  children,
  className,
}: {
  id?: string
  children?: React.ReactNode
  className?: string
}) {
  if (!children) {
    return null
  }

  return (
    <p
      id={id}
      data-slot="field-helper"
      className={cn("text-xs leading-4 text-muted-foreground", className)}
    >
      {children}
    </p>
  )
}

function FormField({
  htmlFor,
  label,
  helper,
  helperId,
  error,
  errorId,
  className,
  children,
}: {
  htmlFor?: string
  label?: React.ReactNode
  helper?: React.ReactNode
  helperId?: string
  error?: string
  errorId?: string
  className?: string
  children: React.ReactNode
}) {
  return (
    <div data-slot="form-field" className={cn("space-y-1.5", className)}>
      {label ? <Label htmlFor={htmlFor}>{label}</Label> : null}
      {children}
      {helper && !error ? <FieldHelper id={helperId}>{helper}</FieldHelper> : null}
      <FieldError id={errorId} message={error} />
    </div>
  )
}

export { FieldError, FieldHelper, FormField }
