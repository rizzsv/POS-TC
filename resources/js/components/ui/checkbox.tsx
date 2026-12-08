import * as React from "react"
import { cn } from "@/lib/utils"

/**
 * Checkbox: berbasis `<input type="checkbox">` semantik dengan token fokus,
 * border, dan accent Design System, sehingga menjaga perilaku keyboard native,
 * asosiasi `<label>`, serta kompatibilitas `page.check()`/`page.uncheck()`.
 */
function Checkbox({
  className,
  indeterminate = false,
  ref,
  ...props
}: Omit<React.ComponentProps<"input">, "type"> & {
  indeterminate?: boolean
}) {
  const innerRef = React.useRef<HTMLInputElement | null>(null)

  React.useEffect(() => {
    if (innerRef.current) {
      innerRef.current.indeterminate = indeterminate
    }
  }, [indeterminate])

  const setRef = (node: HTMLInputElement | null) => {
    innerRef.current = node
    if (typeof ref === "function") {
      ref(node)
    } else if (ref) {
      ref.current = node
    }
  }

  return (
    <input
      ref={setRef}
      type="checkbox"
      data-slot="checkbox"
      className={cn(
        "size-4 shrink-0 rounded-sm border border-input bg-background accent-primary transition-colors duration-150 ease-out outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive",
        className
      )}
      {...props}
    />
  )
}

export { Checkbox }
