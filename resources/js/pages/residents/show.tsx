import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Resident {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
    account_number: string | null;
    status: boolean;
    meters?: { id: number; meter_number: string; status: string; account?: { id: number; name: string; account_number: string } | null }[];
}

interface Props {
    resident: Resident;
    can: { update: boolean; delete: boolean };
}

export default function ShowResident({ resident, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Residents', href: route('residents.index') },
        { title: resident.name, href: '#' },
    ];

    const details: [string, string | null][] = [
        ['Email', resident.email],
        ['Phone', resident.phone],
        ['Address', resident.address],
        ['Status', resident.status ? 'Active' : 'Inactive'],
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={resident.name} />

            <div className="mx-auto w-full max-w-3xl space-y-4 p-4">
                <div className="flex items-center justify-between gap-4">
                    <h1 className="text-2xl font-bold">{resident.name}</h1>
                    {can.update && (
                        <Button asChild>
                            <Link href={route('residents.edit', resident.id)}>Edit</Link>
                        </Button>
                    )}
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Details</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl className="grid gap-3 sm:grid-cols-2">
                            {details.map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-muted-foreground text-xs">{label}</dt>
                                    <dd className="font-medium">{value || '—'}</dd>
                                </div>
                            ))}
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Meters</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {resident.meters && resident.meters.length > 0 ? (
                            <ul className="divide-y">
                                {resident.meters.map((meter) => (
                                    <li key={meter.id} className="flex items-center justify-between py-2">
                                        <Link href={route('meters.show', meter.id)} className="text-blue-600 hover:underline dark:text-blue-400">
                                            {meter.meter_number}
                                        </Link>
                                        {meter.account && (
                                            <Link href={route('accounts.show', meter.account.id)} className="text-sm hover:underline">
                                                {meter.account.account_number}
                                            </Link>
                                        )}
                                        <span className="text-muted-foreground text-sm capitalize">{meter.status}</span>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="text-muted-foreground text-sm">No meters assigned.</p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
