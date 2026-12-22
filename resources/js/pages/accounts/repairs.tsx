import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/table';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

interface NameChange {
    id: number;
    old_name: string;
    new_name: string;
    contact_changed: boolean;
    changed_at: string;
    changed_by: string | null;
    account: { id: number; name: string; account_number: string };
    balance: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounts', href: '/accounts' },
    { title: 'Renamed accounts', href: '#' },
];

export default function RenamedAccounts({ changes }: { changes: NameChange[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Renamed accounts" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-bold">Renamed accounts</h1>
                    <p className="text-muted-foreground text-sm">
                        If the name changed because a new owner or tenant moved in, separate the two people. If it was only a correction, mark it as a
                        spelling fix.
                    </p>
                </div>
                {changes.length === 0 ? (
                    <p className="text-muted-foreground rounded-md border p-6 text-center text-sm">No renamed accounts to review.</p>
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Account</TableHead>
                                <TableHead>Old name</TableHead>
                                <TableHead>New name</TableHead>
                                <TableHead>Changed</TableHead>
                                <TableHead>Balance</TableHead>
                                <TableHead>
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {changes.map((change) => (
                                <TableRow key={change.id}>
                                    <TableCell>
                                        <Link href={route('accounts.show', change.account.id)} className="underline">
                                            {change.account.account_number}
                                        </Link>
                                    </TableCell>
                                    <TableCell>{change.old_name}</TableCell>
                                    <TableCell>
                                        {change.new_name}
                                        {change.contact_changed && (
                                            <span className="text-muted-foreground block text-xs">phone or email changed too</span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {change.changed_at}
                                        {change.changed_by && <span className="text-muted-foreground block text-xs">by {change.changed_by}</span>}
                                    </TableCell>
                                    <TableCell>{formatCurrency(change.balance)}</TableCell>
                                    <TableCell>
                                        <div className="flex justify-end gap-2">
                                            <Link href={route('accounts.repair.create', change.account.id)}>
                                                <Button size="sm">New person</Button>
                                            </Link>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => router.post(route('accounts.repairs.dismiss', change.id), {}, { preserveScroll: true })}
                                            >
                                                Spelling fix
                                            </Button>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </div>
        </AppLayout>
    );
}
