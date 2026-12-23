import { type Employee } from '@/components/employees/employee-form';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

interface Props {
    employee: Employee;
    can: { update: boolean; delete: boolean };
}

export default function ShowEmployee({ employee, can }: Props) {
    const name = employee.user?.name ?? employee.position;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Employees', href: route('employees.index') },
        { title: name, href: '#' },
    ];

    const details: [string, string | undefined][] = [
        ['Position', employee.position],
        ['Status', employee.status.charAt(0).toUpperCase() + employee.status.slice(1)],
        ['Phone', employee.phone],
        ['Email', employee.user?.email],
        ['ID number', employee.idnumber],
        ['Salary', formatCurrency(Number(employee.salary))],
        ['Hire date', employee.hire_date],
    ];

    const handleDelete = () => {
        if (confirm(`Permanently delete ${name}? To keep the record, edit it and set the status to Terminated instead.`)) {
            router.delete(route('employees.destroy', employee.id));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={name} />
            <div className="mx-auto w-full max-w-3xl space-y-4 p-4">
                <div className="flex items-center justify-between gap-4">
                    <h1 className="text-2xl font-bold">{name}</h1>
                    <div className="flex gap-2">
                        {can.update && (
                            <Button asChild>
                                <Link href={route('employees.edit', employee.id)}>Edit</Link>
                            </Button>
                        )}
                        {can.delete && (
                            <Button variant="destructive" onClick={handleDelete}>
                                Delete
                            </Button>
                        )}
                    </div>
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
            </div>
        </AppLayout>
    );
}
