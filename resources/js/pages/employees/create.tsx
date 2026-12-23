import EmployeeForm, { type EmployeeFormProps } from '@/components/employees/employee-form';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Employees', href: route('employees.index') },
    { title: 'Add Employee', href: '#' },
];

export default function CreateEmployee({ users, positions }: EmployeeFormProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Add Employee" />
            <div className="mx-auto w-full max-w-2xl p-4">
                <h1 className="mb-4 text-2xl font-bold">Add Employee</h1>
                <EmployeeForm users={users} positions={positions} />
            </div>
        </AppLayout>
    );
}
