import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import { SharedData, type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Activity, AlertCircle, ArrowUpRight, CreditCard, Download, FileText, Gauge, Plus, TrendingUp, Users } from 'lucide-react';
import { Bar, BarChart, CartesianGrid, Legend, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

type Metrics = {
    totalAccounts: number;
    activeAccounts: number;
    activeMeters: number;
    totalResidents: number;
    totalRevenue: number;
    pendingAmount: number;
    overdueCount: number;
    overdueAmount: number;
    readingsThisMonth: number;
    metersUnread: number;
    collectionRate: number;
};

type ChartData = {
    monthlyRevenue: Record<string, number>;
    billingVsCollection: Record<string, { billed: number; collected: number }>;
};

type ActivityItem = {
    type: 'bill' | 'payment';
    id: number;
    label: string;
    amount: number;
    status: string;
    date: string;
    link: string;
};

type AccountSummary = { active: number; suspended: number; inactive: number };

interface DashboardProps {
    metrics: Metrics;
    chartData: ChartData;
    recentActivity: ActivityItem[];
    accountSummary: AccountSummary;
    overdueAccounts: OverdueAccount[];
    period: string;
    can: {
        downloadReadingList: boolean;
        viewReports: boolean;
        createBills: boolean;
        createPayments: boolean;
        viewAccounts: boolean;
    };
}

type OverdueAccount = {
    id: number;
    name: string;
    accountNumber: string;
    overdueAmount: number;
    oldestDueDate: string;
    href: string;
};

const statusColors: Record<string, string> = {
    paid: 'bg-lime-100 text-lime-700 dark:bg-lime-900/30 dark:text-lime-300',
    pending: 'bg-sky-100 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300',
    partially_paid: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300',
    overdue: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300',
    completed: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300',
    voided: 'bg-gray-100 text-gray-500',
};

export default function Dashboard() {
    const { metrics, chartData, recentActivity, accountSummary, overdueAccounts, period, can } = usePage<SharedData & DashboardProps>().props;

    const changePeriod = (value: string) => {
        router.get(
            route('dashboard'),
            { period: value },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const downloadReadingList = () => {
        window.location.href = route('meters.reading-list.download');
    };

    const revenueData = Object.entries(chartData.monthlyRevenue).map(([label, value]) => ({ label, value }));
    const bvcData = Object.entries(chartData.billingVsCollection).map(([label, vals]) => ({ label, ...vals }));

    const metricCards = [
        {
            title: 'Active Accounts',
            value: metrics.activeAccounts,
            sub: `${metrics.totalAccounts} total`,
            icon: <Users size={18} className="text-blue-500" />,
            color: 'border-blue-200 dark:border-blue-900/40',
        },
        {
            title: 'Active Meters',
            value: metrics.activeMeters,
            sub: metrics.metersUnread > 0 ? `${metrics.metersUnread} unread this month` : 'All read this month',
            icon: <Gauge size={18} className="text-violet-500" />,
            color: metrics.metersUnread > 0 ? 'border-violet-200 dark:border-violet-900/40' : 'border-green-200 dark:border-green-900/40',
        },
        {
            title: 'Revenue (Period)',
            value: formatCurrency(metrics.totalRevenue),
            sub: `${metrics.collectionRate}% collection rate`,
            icon: <TrendingUp size={18} className="text-green-500" />,
            color: 'border-green-200 dark:border-green-900/40',
        },
        {
            title: 'Pending Amount',
            value: formatCurrency(metrics.pendingAmount),
            sub: `${metrics.overdueCount} overdue`,
            icon: <AlertCircle size={18} className={metrics.overdueCount > 0 ? 'text-red-500' : 'text-muted-foreground'} />,
            color: metrics.overdueCount > 0 ? 'border-red-200 dark:border-red-900/40' : 'border-orange-200 dark:border-orange-900/40',
        },
    ];
    const quickActions = [
        { label: 'New Reading', href: route('meter-readings.create') },
        ...(can.viewReports ? [{ label: 'View Reports', href: route('reports.index') }] : []),
        ...(can.createBills ? [{ label: 'New Bill', href: route('billings.create') }] : []),
        ...(can.createPayments ? [{ label: 'New Payment', href: route('payments.create') }] : []),
        ...(can.viewAccounts ? [{ label: 'All Accounts', href: route('accounts.index') }] : []),
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="mx-auto flex h-full min-w-0 max-w-7xl flex-1 flex-col gap-6 p-4 pb-24 md:p-6">
                {/* Header */}
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold text-zinc-900 dark:text-white">Collection desk</h1>
                        <p className="text-muted-foreground mt-1 text-sm">Prioritize overdue bills and move account follow-up forward.</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Select value={period} onValueChange={changePeriod}>
                            <SelectTrigger className="w-40">
                                <SelectValue placeholder="Period" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="last_week">Last week</SelectItem>
                                <SelectItem value="last_two">Last 2 weeks</SelectItem>
                                <SelectItem value="last_month">Last month</SelectItem>
                                <SelectItem value="last_quarter">Last quarter</SelectItem>
                            </SelectContent>
                        </Select>
                        {can.downloadReadingList && (
                            <Button onClick={downloadReadingList} variant="outline" className="gap-2">
                                <Download size={16} /> Reading List
                            </Button>
                        )}
                    </div>
                </div>

                {can.viewAccounts && can.viewReports && (
                    <Card className="overflow-hidden" aria-labelledby="collection-focus-title">
                        <CardContent className="grid min-w-0 p-0 md:grid-cols-[minmax(0,1.6fr)_minmax(240px,0.8fr)]">
                            <div className="min-w-0 p-5 sm:p-6">
                                <div className="flex items-start justify-between gap-4">
                                    <div>
                                        <h2 id="collection-focus-title" className="text-base font-semibold">
                                            Accounts to follow up
                                        </h2>
                                        <p className="text-muted-foreground mt-1 text-sm">Largest overdue balances first</p>
                                    </div>
                                    {overdueAccounts.length > 0 && <span className="text-muted-foreground shrink-0 text-xs">Top 5</span>}
                                </div>

                                {overdueAccounts.length > 0 ? (
                                    <div className="mt-3 divide-y">
                                        {overdueAccounts.map((account) => (
                                            <div key={account.id} className="flex items-center justify-between gap-4 py-3">
                                                <Link
                                                    href={account.href}
                                                    aria-label={`Review ${account.name}, overdue ${formatCurrency(account.overdueAmount)}`}
                                                    className="group hover:text-primary flex min-w-0 flex-1 items-center justify-between gap-3 transition-colors"
                                                >
                                                    <span className="min-w-0">
                                                        <span className="block truncate text-sm font-medium">{account.name}</span>
                                                        <span className="text-muted-foreground mt-0.5 block text-xs">
                                                            {account.accountNumber} · Oldest bill due {account.oldestDueDate}
                                                        </span>
                                                    </span>
                                                    <ArrowUpRight size={16} className="text-muted-foreground shrink-0" aria-hidden="true" />
                                                </Link>
                                                <div className="flex shrink-0 items-center gap-2">
                                                    <span className="text-sm font-semibold tabular-nums">
                                                        {formatCurrency(account.overdueAmount)}
                                                    </span>
                                                    <Button asChild variant="outline" size="sm" className="h-8 px-2.5 text-xs">
                                                        <Link
                                                            href={route('payments.create', { account_id: account.id })}
                                                            aria-label={`Record payment for ${account.name}`}
                                                        >
                                                            Record
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-muted-foreground bg-muted/50 mt-6 rounded-md px-4 py-6 text-center text-sm">
                                        No overdue accounts need follow-up.
                                    </p>
                                )}
                            </div>

                            <aside className="bg-muted/30 border-t p-5 sm:p-6 md:border-t-0 md:border-l">
                                <p className="text-muted-foreground text-xs font-medium">Overdue balance</p>
                                <p className="mt-2 text-3xl font-semibold tracking-tight tabular-nums">{formatCurrency(metrics.overdueAmount)}</p>
                                <p className="text-muted-foreground mt-1 text-sm">Across {metrics.overdueCount} overdue bills</p>
                                <div className="mt-5 flex flex-wrap gap-2">
                                    {can.createPayments && (
                                        <Button asChild size="sm">
                                            <Link href={route('payments.create')}>Record payment</Link>
                                        </Button>
                                    )}
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={route('reports.debtors')}>Debtor report</Link>
                                    </Button>
                                </div>
                            </aside>
                        </CardContent>
                    </Card>
                )}

                {/* KPI Cards */}
                <div className="grid min-w-0 grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    {can.viewReports &&
                        metricCards.map((card) => (
                            <Card key={card.title} className={`min-w-0 border-2 ${card.color}`}>
                                <CardContent className="p-3 pt-4 sm:p-5">
                                    <div className="flex items-start justify-between">
                                        <div className="min-w-0">
                                            <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{card.title}</p>
                                            <p className="mt-1 break-words text-sm leading-tight font-bold tabular-nums sm:text-2xl">{card.value}</p>
                                            <p className="text-muted-foreground mt-1 text-xs leading-tight">{card.sub}</p>
                                        </div>
                                        <div className="mt-0.5 ml-1 shrink-0">{card.icon}</div>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                </div>

                {/* Charts Row */}
                <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
                    {can.viewReports && (
                        <>
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-base">Monthly Revenue</CardTitle>
                                    <CardDescription>Last 12 months collection</CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <ResponsiveContainer width="100%" height={200}>
                                        <BarChart data={revenueData} margin={{ left: 0, right: 8 }}>
                                            <CartesianGrid vertical={false} strokeDasharray="3 3" stroke="currentColor" strokeOpacity={0.08} />
                                            <XAxis dataKey="label" tick={{ fontSize: 11 }} tickLine={false} axisLine={false} />
                                            <YAxis
                                                tick={{ fontSize: 11 }}
                                                tickLine={false}
                                                axisLine={false}
                                                tickFormatter={(v) => `${(v / 1000).toFixed(0)}k`}
                                            />
                                            <Tooltip formatter={(v: number) => [formatCurrency(v), 'Revenue']} contentStyle={{ fontSize: 12 }} />
                                            <Bar dataKey="value" fill="hsl(var(--primary))" radius={[3, 3, 0, 0]} />
                                        </BarChart>
                                    </ResponsiveContainer>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-base">Billed vs Collected</CardTitle>
                                    <CardDescription>Last 6 months comparison</CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <ResponsiveContainer width="100%" height={200}>
                                        <BarChart data={bvcData} margin={{ left: 0, right: 8 }}>
                                            <CartesianGrid vertical={false} strokeDasharray="3 3" stroke="currentColor" strokeOpacity={0.08} />
                                            <XAxis dataKey="label" tick={{ fontSize: 11 }} tickLine={false} axisLine={false} />
                                            <YAxis
                                                tick={{ fontSize: 11 }}
                                                tickLine={false}
                                                axisLine={false}
                                                tickFormatter={(v) => `${(v / 1000).toFixed(0)}k`}
                                            />
                                            <Tooltip formatter={(v: number) => formatCurrency(v)} contentStyle={{ fontSize: 12 }} />
                                            <Legend wrapperStyle={{ fontSize: 12 }} />
                                            <Bar dataKey="billed" name="Billed" fill="hsl(220 70% 60%)" radius={[3, 3, 0, 0]} />
                                            <Bar dataKey="collected" name="Collected" fill="hsl(142 71% 45%)" radius={[3, 3, 0, 0]} />
                                        </BarChart>
                                    </ResponsiveContainer>
                                </CardContent>
                            </Card>
                        </>
                    )}
                </div>

                {/* Bottom Row */}
                <div className="grid grid-cols-1 gap-4 xl:grid-cols-3">
                    {can.viewReports && (
                        <>
                            <Card className="xl:col-span-2">
                                <CardHeader className="pb-2">
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Activity size={16} /> Recent Activity
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="p-0">
                                    {recentActivity.length === 0 ? (
                                        <p className="text-muted-foreground px-6 py-8 text-center text-sm">No recent activity</p>
                                    ) : (
                                        <div className="divide-y">
                                            {recentActivity.map((item, i) => (
                                                <Link
                                                    key={i}
                                                    href={item.link}
                                                    className="hover:bg-muted/50 group flex items-center justify-between px-6 py-3 transition-colors"
                                                >
                                                    <div className="flex min-w-0 items-center gap-3">
                                                        <div
                                                            className={`shrink-0 rounded-md p-1.5 ${item.type === 'bill' ? 'bg-blue-50 dark:bg-blue-900/20' : 'bg-green-50 dark:bg-green-900/20'}`}
                                                        >
                                                            {item.type === 'bill' ? (
                                                                <FileText size={13} className="text-blue-600 dark:text-blue-400" />
                                                            ) : (
                                                                <CreditCard size={13} className="text-green-600 dark:text-green-400" />
                                                            )}
                                                        </div>
                                                        <div className="min-w-0">
                                                            <p className="group-hover:text-primary truncate text-sm font-medium transition-colors">
                                                                {item.label}
                                                            </p>
                                                            <p className="text-muted-foreground text-xs">{item.date}</p>
                                                        </div>
                                                    </div>
                                                    <div className="ml-4 flex shrink-0 items-center gap-2">
                                                        <span className="text-sm font-semibold">{formatCurrency(item.amount)}</span>
                                                        <Badge className={`text-xs ${statusColors[item.status] ?? 'bg-muted text-muted-foreground'}`}>
                                                            {item.status.replace('_', ' ')}
                                                        </Badge>
                                                    </div>
                                                </Link>
                                            ))}
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        </>
                    )}
                    <div className="flex flex-col gap-4">
                        {can.viewReports && (
                            <>
                                <Card>
                                    <CardHeader className="pb-2">
                                        <CardTitle className="text-base">Account Status</CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-3">
                                        {[
                                            { label: 'Active', count: accountSummary.active, color: 'bg-green-500' },
                                            { label: 'Suspended', count: accountSummary.suspended, color: 'bg-yellow-500' },
                                            { label: 'Inactive', count: accountSummary.inactive, color: 'bg-gray-400' },
                                        ].map((row) => {
                                            const total = accountSummary.active + accountSummary.suspended + accountSummary.inactive || 1;
                                            const pct = Math.round((row.count / total) * 100);
                                            return (
                                                <div key={row.label}>
                                                    <div className="mb-1 flex justify-between text-sm">
                                                        <span className="text-muted-foreground">{row.label}</span>
                                                        <span className="font-medium">
                                                            {row.count} <span className="text-muted-foreground text-xs">({pct}%)</span>
                                                        </span>
                                                    </div>
                                                    <div className="bg-muted h-1.5 overflow-hidden rounded-full">
                                                        <div
                                                            className={`h-full ${row.color} rounded-full transition-all duration-500`}
                                                            style={{ width: `${pct}%` }}
                                                        />
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </CardContent>
                                </Card>
                            </>
                        )}
                        <Card className="hidden md:block">
                            <CardHeader className="pb-2">
                                <CardTitle className="text-base">Quick Actions</CardTitle>
                            </CardHeader>
                            <CardContent className="grid grid-cols-2 gap-2">
                                {quickActions.map((action) => (
                                    <Link key={action.label} href={action.href}>
                                        <Button variant="outline" size="sm" className="h-9 w-full text-xs">
                                            {action.label}
                                        </Button>
                                    </Link>
                                ))}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
            <div className="fixed right-5 bottom-5 z-50 md:hidden">
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button size="icon" className="h-14 w-14 rounded-full shadow-lg" aria-label="Open quick actions">
                            <Plus className="h-6 w-6" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" side="top" className="mb-2 min-w-48">
                        {quickActions.map((action) => (
                            <DropdownMenuItem key={action.label} asChild>
                                <Link href={action.href}>{action.label}</Link>
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </AppLayout>
    );
}
