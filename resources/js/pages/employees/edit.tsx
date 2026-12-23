import EmployeeForm, { type Employee, type EmployeeFormProps } from '@/components/employees/employee-form';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

export default function EditEmployee({ employee, users, positions }: EmployeeFormProps & { employee: Employee }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Employees', href: route('employees.index') },
        { title: employee.user?.name ?? employee.position, href: route('employees.show', employee.id) },
        { title: 'Edit', href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Edit Employee" />
            <div className="mx-auto w-full max-w-2xl p-4">
                <h1 className="mb-4 text-2xl font-bold">Edit Employee</h1>
                <EmployeeForm employee={employee} users={users} positions={positions} />
            </div>
        </AppLayout>
    );
}
