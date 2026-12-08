import { Button } from "@/components/ui/button"
import { cn } from "@/lib/utils"

type PaginationProps = {
  currentPage: number
  lastPage: number
  total: number
  prevPageUrl: string | null
  nextPageUrl: string | null
  onNavigate: (url: string) => void
  itemLabel?: string
  className?: string
}

function Pagination({
  currentPage,
  lastPage,
  total,
  prevPageUrl,
  nextPageUrl,
  onNavigate,
  itemLabel = "data",
  className,
}: PaginationProps) {
  return (
    <nav
      aria-label="Navigasi halaman"
      data-slot="pagination"
      className={cn(
        "flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground",
        className
      )}
    >
      <span aria-current="page" className="tabular-nums">
        Halaman <strong className="font-medium text-foreground">{currentPage}</strong> dari{" "}
        <strong className="font-medium text-foreground">{lastPage}</strong> ({total} {itemLabel})
      </span>

      <div className="flex gap-2">
        <Button
          type="button"
          size="sm"
          variant="outline"
          disabled={!prevPageUrl}
          onClick={() => (prevPageUrl ? onNavigate(prevPageUrl) : undefined)}
        >
          Sebelumnya
        </Button>

        <Button
          type="button"
          size="sm"
          variant="outline"
          disabled={!nextPageUrl}
          onClick={() => (nextPageUrl ? onNavigate(nextPageUrl) : undefined)}
        >
          Berikutnya
        </Button>
      </div>
    </nav>
  )
}

export { Pagination, type PaginationProps }
