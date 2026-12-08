import * as React from "react"
import { Check, ChevronsUpDown, Search } from "lucide-react"
import { Popover as PopoverPrimitive } from "radix-ui"
import { cn } from "@/lib/utils"

type ComboboxOption = {
  value: string
  label: string
  keywords?: string
  disabled?: boolean
}

type ComboboxProps = {
  id?: string
  options: ComboboxOption[]
  value: string
  onValueChange: (value: string) => void
  placeholder?: string
  searchPlaceholder?: string
  emptyText?: string
  disabled?: boolean
  invalid?: boolean
  ariaLabel?: string
  ariaDescribedBy?: string
  className?: string
}

function Combobox({
  id,
  options,
  value,
  onValueChange,
  placeholder = "Pilih opsi",
  searchPlaceholder = "Cari...",
  emptyText = "Tidak ada opsi yang cocok.",
  disabled = false,
  invalid = false,
  ariaLabel,
  ariaDescribedBy,
  className,
}: ComboboxProps) {
  const [open, setOpen] = React.useState(false)
  const [query, setQuery] = React.useState("")
  const [activeIndex, setActiveIndex] = React.useState(0)
  const listboxId = React.useId()

  const filtered = React.useMemo(() => {
    const q = query.trim().toLowerCase()
    if (!q) {
      return options
    }
    return options.filter((opt) => {
      const target = `${opt.label} ${opt.keywords ?? ""}`.toLowerCase()
      return target.includes(q)
    })
  }, [options, query])

  const selected = React.useMemo(
    () => options.find((opt) => opt.value === value),
    [options, value]
  )

  const handleOpenChange = (nextOpen: boolean) => {
    setOpen(nextOpen)
    setActiveIndex(0)
    if (!nextOpen) {
      setQuery("")
    }
  }

  const commitOption = (opt: ComboboxOption | undefined) => {
    if (!opt || opt.disabled) {
      return
    }
    onValueChange(opt.value)
    setOpen(false)
    setQuery("")
  }

  const onSearchKeyDown = (event: React.KeyboardEvent<HTMLInputElement>) => {
    if (event.key === "ArrowDown") {
      event.preventDefault()
      setActiveIndex((prev) =>
        filtered.length === 0 ? 0 : (prev + 1) % filtered.length
      )
    } else if (event.key === "ArrowUp") {
      event.preventDefault()
      setActiveIndex((prev) =>
        filtered.length === 0
          ? 0
          : (prev - 1 + filtered.length) % filtered.length
      )
    } else if (event.key === "Enter") {
      event.preventDefault()
      commitOption(filtered[activeIndex])
    } else if (event.key === "Escape") {
      setOpen(false)
    }
  }

  return (
    <PopoverPrimitive.Root open={open} onOpenChange={handleOpenChange}>
      <PopoverPrimitive.Trigger asChild>
        <button
          id={id}
          type="button"
          role="combobox"
          aria-expanded={open}
          aria-controls={listboxId}
          aria-label={ariaLabel}
          aria-describedby={ariaDescribedBy}
          aria-invalid={invalid || undefined}
          disabled={disabled}
          data-slot="combobox-trigger"
          className={cn(
            "flex h-9 w-full items-center justify-between gap-2 rounded-md border border-input bg-background px-3 text-left text-sm text-foreground transition-colors duration-150 ease-out outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:bg-muted disabled:text-muted-foreground disabled:opacity-60 aria-invalid:border-destructive aria-invalid:ring-[3px] aria-invalid:ring-destructive/20",
            !selected && "text-muted-foreground",
            className
          )}
        >
          <span className="truncate">{selected ? selected.label : placeholder}</span>
          <ChevronsUpDown
            aria-hidden="true"
            className="size-4 shrink-0 text-muted-foreground"
          />
        </button>
      </PopoverPrimitive.Trigger>
      <PopoverPrimitive.Portal>
        <PopoverPrimitive.Content
          data-slot="combobox-content"
          align="start"
          sideOffset={4}
          collisionPadding={8}
          className="z-50 w-[var(--radix-popover-trigger-width)] min-w-[14rem] rounded-lg border border-border bg-popover p-1 text-popover-foreground shadow-sm outline-none"
        >
          <div className="flex items-center gap-2 border-b border-border px-2.5 py-1.5">
            <Search aria-hidden="true" className="size-4 text-muted-foreground" />
            <input
              value={query}
              onChange={(e) => {
                setQuery(e.target.value)
                setActiveIndex(0)
              }}
              onKeyDown={onSearchKeyDown}
              placeholder={searchPlaceholder}
              aria-label={searchPlaceholder}
              aria-controls={listboxId}
              aria-activedescendant={
                filtered[activeIndex]
                  ? `${listboxId}-opt-${activeIndex}`
                  : undefined
              }
              autoFocus
              className="h-7 w-full bg-transparent text-sm text-foreground outline-none placeholder:text-muted-foreground"
            />
          </div>
          <ul
            id={listboxId}
            role="listbox"
            className="max-h-60 overflow-y-auto py-1"
          >
            {filtered.length === 0 ? (
              <li className="px-2.5 py-4 text-center text-xs text-muted-foreground">
                {emptyText}
              </li>
            ) : (
              filtered.map((opt, idx) => {
                const isSelected = opt.value === value
                const isActive = idx === activeIndex
                return (
                  <li
                    key={opt.value}
                    id={`${listboxId}-opt-${idx}`}
                    role="option"
                    aria-selected={isSelected}
                    aria-disabled={opt.disabled || undefined}
                    onMouseEnter={() => setActiveIndex(idx)}
                    onClick={() => commitOption(opt)}
                    className={cn(
                      "flex min-h-8 cursor-default items-center justify-between gap-2 rounded-md px-2.5 py-1.5 text-sm select-none",
                      isActive && "bg-accent text-accent-foreground",
                      opt.disabled && "pointer-events-none opacity-50"
                    )}
                  >
                    <span className="truncate">{opt.label}</span>
                    {isSelected ? (
                      <Check
                        aria-hidden="true"
                        className="size-4 shrink-0 text-primary"
                      />
                    ) : null}
                  </li>
                )
              })
            )}
          </ul>
        </PopoverPrimitive.Content>
      </PopoverPrimitive.Portal>
    </PopoverPrimitive.Root>
  )
}

export { Combobox, type ComboboxOption, type ComboboxProps }
