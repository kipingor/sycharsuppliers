import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { BreadcrumbItem } from '@/types';

type Level = 'fake' | 'check' | 'missing';
type Field = 'phone' | 'email';

interface Issue {
    field: Field;
    level: Level;
    reason: string;
    confirmable: boolean;
}

interface Row {
    type: 'account' | 'resident';
    id: number;
    name: string;
    reference: string | null;
    status: string;
    email: string | null;
    phone: string | null;
    issues: Issue[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/accounts' },
    { title: 'Check contacts', href: '#' },
];

const LEVELS: { value: Level; label: string; help: string }[] = [
    { value: 'fake', label: 'Fake or wrong', help: 'These cannot reach the customer. Type the right contact, or clear the box if you do not have it.' },
    { value: 'check', label: 'Could be fake', help: 'These may be real. Call or ask the customer, then correct the contact or press "It\'s right".' },
    { value: 'missing', label: 'Missing', help: 'These customers have no phone number or no email. Fill in what you have.' },
];

const reasonClasses: Record<Level, string> = {
    fake: 'text-red-600 dark:text-red-400',
    check: 'text-amber-700 dark:text-amber-400',
    missing: 'text-muted-foreground',
};

function ContactRow({ row }: { row: Row }) {
    const { data, setData, put, processing, errors, isDirty } = useForm({ phone: row.phone ?? '', email: row.email ?? '' });
    const formId = `contact-${row.type}-${row.id}`;

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        put(route(`contact-check.${row.type}`, row.id), { preserveScroll: true });
    };

    const field = (name: Field, label: string) => {
        const issue = row.issues.find((i) => i.field === name);
        const inputId = `${formId}-${name}`;

        return (
            <div className="min-w-0 space-y-1">
                <label htmlFor={inputId} className="text-xs font-medium text-muted-foreground">
                    {label}
                </label>
                <Input
                    id={inputId}
                    type={name === 'email' ? 'email' : 'tel'}
                    value={data[name]}
                    onChange={(e) => setData(name, e.target.value)}
                    aria-describedby={issue ? `${inputId}-reason` : undefined}
                    aria-invalid={!!errors[name]}
                />
                <InputError message={errors[name]} />
                {issue && !errors[name] && (
                    <div id={`${inputId}-reason`} className={`flex flex-wrap items-center gap-x-2 text-xs ${reasonClasses[issue.level]}`}>
                        {issue.reason}
                        {issue.confirmable && (
                            <button
                                type="button"
                                className="text-foreground underline"
                                aria-label={`${label} is right for ${row.name}`}
                                onClick={() => router.post(route('contact-check.confirm'), { value: row[name] }, { preserveScroll: true })}
                            >
                                It's right
                            </button>
                        )}
                    </div>
                )}
            </div>
        );
    };

    return (
        <form onSubmit={save} className="grid gap-4 rounded-lg border bg-card p-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.3fr)_auto] md:items-start">
            <div className="min-w-0">
                <Link href={route(`${row.type}s.show`, row.id)} className="font-medium hover:underline">
                    {row.name}
                </Link>
                <p className="font-mono text-xs break-all text-muted-foreground">{row.reference ?? 'No account'}</p>
                <div className="mt-1 flex flex-wrap gap-1">
                    {row.type === 'resident' && <Badge variant="secondary">Resident record</Badge>}
                    {row.status !== 'active' && (
                        <Badge variant="outline" className="capitalize">
                            {row.status}
                        </Badge>
                    )}
                </div>
            </div>
            {field('phone', 'Phone')}
            {field('email', 'Email')}
            <Button type="submit" size="sm" disabled={!isDirty || processing} className="md:mt-6">
                {processing ? 'Saving…' : 'Save'}
            </Button>
        </form>
    );
}

export default function ContactCheck({ rows, totalAccounts }: { rows: Row[]; totalAccounts: number }) {
    const rowsAt = (level: Level) => rows.filter((row) => row.issues.some((issue) => issue.level === level));
    const [level, setLevel] = useState<Level>(() => LEVELS.find((l) => rowsAt(l.value).length > 0)?.value ?? 'fake');
    const [search, setSearch] = useState('');

    const term = search.trim().toLowerCase();
    const visible = rowsAt(level).filter((row) =>
        [row.name, row.reference, row.phone, row.email].some((value) => value?.toLowerCase().includes(term)),
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Check contacts" />
            <div className="flex h-full min-w-0 flex-1 flex-col gap-4 rounded-xl p-4">
                <div>
                    <h1 className="text-2xl font-bold">Check contacts</h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Phone numbers and emails that look fake, wrong or missing, across {totalAccounts} accounts and their residents. Fixing an
                        account also fixes a resident record that holds the same contact.
                    </p>
                </div>

                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <Tabs className="max-w-full overflow-x-auto" value={level} onValueChange={(value) => setLevel(value as Level)}>
                        <TabsList>
                            {LEVELS.map((l) => (
                                <TabsTrigger key={l.value} value={l.value}>
                                    {l.label} ({rowsAt(l.value).length})
                                </TabsTrigger>
                            ))}
                        </TabsList>
                    </Tabs>
                    <Input
                        type="search"
                        aria-label="Search this list"
                        placeholder="Search this list..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-full sm:w-64"
                    />
                </div>

                <p className="text-sm text-muted-foreground">{LEVELS.find((l) => l.value === level)?.help}</p>

                {visible.length === 0 ? (
                    <p className="py-12 text-center text-muted-foreground">Nothing to show here.</p>
                ) : (
                    <div className="space-y-3">
                        {visible.map((row) => (
                            <ContactRow key={`${row.type}-${row.id}-${row.phone}-${row.email}`} row={row} />
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
