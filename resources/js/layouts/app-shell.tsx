import { router, usePage } from '@inertiajs/react';
import {
    Boxes,
    ClipboardList,
    CreditCard,
    FileBarChart2,
    FolderKanban,
    Landmark,
    LayoutDashboard,
    LogOut,
    Menu,
    Package,
    PanelLeftClose,
    PanelLeftOpen,
    ReceiptText,
    Ruler,
    ShoppingBag,
    ShoppingCart,
    Tags,
    Truck,
    Users,
    Wallet,
    X,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type AuthShared = {
    user: { name: string };
    permissions: string[];
} | null;

type NavItem = {
    label: string;
    href: string;
    icon: LucideIcon;
    /** Salah satu permission di daftar ini cukup untuk menampilkan menu (cerminan backend). */
    permissions: string[];
    /** Prefix rute aktif tambahan selain exact match. */
    matchPrefix?: string;
};

type NavGroup = {
    label: string;
    items: NavItem[];
};

const NAV_GROUPS: NavGroup[] = [
    {
        label: 'Utama',
        items: [
            {
                label: 'Dashboard',
                href: '/dashboard',
                icon: LayoutDashboard,
                permissions: ['dashboard.view'],
                matchPrefix: '/dashboard/',
            },
            {
                label: 'Laporan',
                href: '/reports',
                icon: FileBarChart2,
                permissions: ['reports.view'],
                matchPrefix: '/reports/',
            },
        ],
    },
    {
        label: 'Transaksi',
        items: [
            { label: 'Kasir (POS)', href: '/pos', icon: ShoppingCart, permissions: ['sales.manage'] },
            {
                label: 'Riwayat Penjualan',
                href: '/pos/sales',
                icon: ReceiptText,
                permissions: ['sales.manage'],
                matchPrefix: '/pos/sales/',
            },
            { label: 'Pembelian', href: '/purchases', icon: ShoppingBag, permissions: ['purchases.manage'] },
            {
                label: 'Biaya Operasional',
                href: '/expenses',
                icon: Wallet,
                permissions: ['expenses.manage'],
                matchPrefix: '/expenses/',
            },
        ],
    },
    {
        label: 'Persediaan',
        items: [
            { label: 'Stok Barang', href: '/inventory', icon: Boxes, permissions: ['products.view'] },
            { label: 'Kartu Stok', href: '/inventory/card', icon: ClipboardList, permissions: ['products.view'] },
        ],
    },
    {
        label: 'Master Data',
        items: [
            {
                label: 'Produk',
                href: '/products',
                icon: Package,
                permissions: ['products.view'],
                matchPrefix: '/products/',
            },
            { label: 'Kategori', href: '/categories', icon: Tags, permissions: ['categories.manage'] },
            { label: 'Satuan', href: '/units', icon: Ruler, permissions: ['units.manage'] },
            { label: 'Pemasok', href: '/suppliers', icon: Truck, permissions: ['suppliers.manage'] },
            { label: 'Kas & Bank', href: '/accounts', icon: Landmark, permissions: ['accounts.manage'] },
            {
                label: 'Kategori Biaya',
                href: '/expense-categories',
                icon: FolderKanban,
                permissions: ['expense_categories.manage'],
            },
            {
                label: 'Metode Bayar',
                href: '/payment-methods',
                icon: CreditCard,
                permissions: ['payment_methods.manage'],
            },
        ],
    },
    {
        label: 'Pengaturan',
        items: [
            {
                label: 'Pengguna & Akses',
                href: '/users',
                icon: Users,
                permissions: ['users.view', 'users.create', 'users.update', 'users.manage_access'],
            },
        ],
    },
];

function isActiveRoute(currentUrl: string, item: NavItem): boolean {
    const pathname = currentUrl.split('?')[0] ?? currentUrl;
    if (pathname === item.href) {
        return true;
    }
    if (item.matchPrefix && pathname.startsWith(item.matchPrefix)) {
        return true;
    }
    return false;
}

let persistedCollapsed = false;

export function AppShell({
    title,
    subtitle,
    actions,
    children,
}: {
    title: string;
    subtitle?: string;
    actions?: ReactNode;
    children: ReactNode;
}) {
    const page = usePage<{ auth?: AuthShared }>();
    const auth = page.props.auth ?? null;
    const currentUrl = page.url;
    const [collapsed, setCollapsed] = useState(persistedCollapsed);
    const [mobileOpen, setMobileOpen] = useState(false);
    const menuTriggerRef = useRef<HTMLButtonElement>(null);
    const mobileCloseRef = useRef<HTMLButtonElement>(null);

    const closeMobileDrawer = () => {
        setMobileOpen(false);
        requestAnimationFrame(() => {
            menuTriggerRef.current?.focus();
        });
    };

    const toggleCollapsed = () => {
        setCollapsed((prev) => {
            persistedCollapsed = !prev;
            return !prev;
        });
    };

    const visibleGroups = useMemo(() => {
        const permSet = new Set(auth?.permissions ?? []);
        return NAV_GROUPS.map((group) => ({
            ...group,
            items: group.items.filter((item) => item.permissions.some((code) => permSet.has(code))),
        })).filter((group) => group.items.length > 0);
    }, [auth?.permissions]);

    useEffect(() => {
        if (!mobileOpen) return;
        mobileCloseRef.current?.focus();
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setMobileOpen(false);
                requestAnimationFrame(() => {
                    menuTriggerRef.current?.focus();
                });
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [mobileOpen]);

    const navigate = (href: string) => {
        setMobileOpen(false);
        router.get(href);
    };

    const logout = () => {
        setMobileOpen(false);
        router.post('/logout');
    };

    const renderNavList = (isCollapsed: boolean) => (
        <nav aria-label="Navigasi utama" className="flex-1 space-y-5 overflow-y-auto px-2 py-3">
            {visibleGroups.map((group) => (
                <div key={group.label} className="space-y-1">
                    {!isCollapsed ? (
                        <p className="px-2.5 text-xs font-medium tracking-wide text-surface-taupe-text uppercase">
                            {group.label}
                        </p>
                    ) : null}
                    <ul className="space-y-0.5">
                        {group.items.map((item) => {
                            const Icon = item.icon;
                            const active = isActiveRoute(currentUrl, item);

                            return (
                                <li key={item.href}>
                                    <button
                                        type="button"
                                        onClick={() => navigate(item.href)}
                                        aria-current={active ? 'page' : undefined}
                                        title={isCollapsed ? item.label : undefined}
                                        aria-label={isCollapsed ? item.label : undefined}
                                        className={cn(
                                            'flex min-h-9 w-full items-center gap-2.5 rounded-md px-2.5 text-sm transition-colors duration-150 outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                            isCollapsed && 'justify-center px-0',
                                            active
                                                ? 'bg-primary font-medium text-primary-foreground'
                                                : 'text-text-secondary hover:bg-surface-taupe-subtle hover:text-foreground',
                                        )}
                                    >
                                        <Icon aria-hidden="true" className="size-4 shrink-0" />
                                        {!isCollapsed ? <span className="truncate">{item.label}</span> : null}
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ))}
        </nav>
    );

    return (
        <div className="flex min-h-screen w-full bg-surface-subtle text-foreground print:block print:bg-background">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-md focus:bg-primary focus:px-3 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground focus:ring-2 focus:ring-ring focus:outline-none"
            >
                Langsung ke konten utama
            </a>
            {/* Desktop & Laptop Sidebar */}
            <aside
                data-slot="app-sidebar"
                className={cn(
                    'hidden shrink-0 border-r border-border bg-card transition-all duration-150 motion-reduce:transition-none print:hidden lg:sticky lg:top-0 lg:flex lg:h-screen lg:flex-col',
                    collapsed ? 'w-14' : 'w-60',
                )}
            >
                <div className="flex h-14 items-center justify-between border-b border-border px-3">
                    {!collapsed ? (
                        <div className="flex min-w-0 items-center gap-2.5">
                            <span
                                aria-hidden="true"
                                className="inline-flex size-7 shrink-0 items-center justify-center rounded-md bg-primary text-xs font-semibold text-primary-foreground"
                            >
                                TC
                            </span>
                            <div className="min-w-0">
                                <p className="truncate text-sm font-semibold tracking-tight text-foreground">POS(TC)</p>
                                <p className="truncate text-xs text-muted-foreground">Stok Grosir</p>
                            </div>
                        </div>
                    ) : null}
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        aria-label={collapsed ? 'Perluas navigasi' : 'Perkecil navigasi'}
                        aria-expanded={!collapsed}
                        onClick={toggleCollapsed}
                        className="size-8 p-0"
                    >
                        {collapsed ? <PanelLeftOpen className="size-4" /> : <PanelLeftClose className="size-4" />}
                    </Button>
                </div>

                {renderNavList(collapsed)}

                <div className="border-t border-border p-2.5">
                    {!collapsed && auth?.user.name ? (
                        <p className="mb-2 truncate px-1.5 text-xs font-medium text-muted-foreground">
                            {auth.user.name}
                        </p>
                    ) : null}
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={logout}
                        aria-label="Keluar"
                        className={cn('w-full justify-start gap-2', collapsed && 'justify-center px-0')}
                    >
                        <LogOut aria-hidden="true" className="size-4 shrink-0" />
                        {!collapsed ? <span>Keluar</span> : null}
                    </Button>
                </div>
            </aside>

            {/* Tablet & Mobile Drawer */}
            {mobileOpen ? (
                <div
                    id="mobile-nav-drawer"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Menu navigasi"
                    className="fixed inset-0 z-50 flex lg:hidden"
                >
                    <div
                        className="fixed inset-0 bg-foreground/40"
                        aria-hidden="true"
                        onClick={closeMobileDrawer}
                    />
                    <div className="relative z-10 flex h-full w-64 max-w-[85vw] flex-col border-r border-border bg-card">
                        <div className="flex h-14 items-center justify-between border-b border-border px-3">
                            <div className="flex items-center gap-2.5">
                                <span
                                    aria-hidden="true"
                                    className="inline-flex size-7 shrink-0 items-center justify-center rounded-md bg-primary text-xs font-semibold text-primary-foreground"
                                >
                                    TC
                                </span>
                                <div>
                                    <p className="text-sm font-semibold tracking-tight text-foreground">POS(TC)</p>
                                    <p className="text-xs text-muted-foreground">Stok Grosir</p>
                                </div>
                            </div>
                            <Button
                                ref={mobileCloseRef}
                                type="button"
                                variant="ghost"
                                size="sm"
                                aria-label="Tutup menu navigasi"
                                onClick={closeMobileDrawer}
                                className="size-8 p-0"
                            >
                                <X className="size-4" />
                            </Button>
                        </div>

                        {renderNavList(false)}

                        <div className="border-t border-border p-3">
                            {auth?.user.name ? (
                                <p className="mb-2 truncate text-xs font-medium text-muted-foreground">
                                    {auth.user.name}
                                </p>
                            ) : null}
                            <Button type="button" variant="outline" size="sm" onClick={logout} className="w-full justify-start gap-2">
                                <LogOut aria-hidden="true" className="size-4 shrink-0" />
                                <span>Keluar</span>
                            </Button>
                        </div>
                    </div>
                </div>
            ) : null}

            {/* Main Content Column */}
            <div className="flex min-w-0 flex-1 flex-col">
                <header className="sticky top-0 z-30 flex min-h-14 flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-border bg-card/95 px-4 py-2.5 backdrop-blur-xs print:hidden sm:px-6">
                    <div className="flex min-w-0 flex-1 items-center gap-3">
                        <Button
                            ref={menuTriggerRef}
                            type="button"
                            variant="outline"
                            size="sm"
                            aria-label="Buka menu navigasi"
                            aria-expanded={mobileOpen}
                            aria-controls="mobile-nav-drawer"
                            onClick={() => setMobileOpen(true)}
                            className="size-9 shrink-0 p-0 lg:hidden"
                        >
                            <Menu className="size-4" />
                        </Button>
                        <div className="min-w-0">
                            <h1 className="truncate text-lg font-semibold tracking-tight text-foreground sm:text-xl">
                                {title}
                            </h1>
                            {subtitle ? (
                                <p className="truncate text-xs text-muted-foreground sm:text-sm">{subtitle}</p>
                            ) : null}
                        </div>
                    </div>
                    {actions ? <div className="flex max-w-full flex-wrap items-center gap-2">{actions}</div> : null}
                </header>

                <main
                    id="main-content"
                    tabIndex={-1}
                    className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 px-4 py-6 outline-none print:max-w-none print:p-0 sm:px-6"
                >
                    {children}
                </main>
            </div>
        </div>
    );
}
