import { type Employee } from '@/components/employees/employee-form';
import Pagination from '@/components/pagination';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/table';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { PlusCircle } from 'lucide-react';
import { type FormEvent, useState } from 'react';

interface EmployeesProps {
    employees: { data: Employee[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { search?: string; status?: string; position?: string };
    positions: string[];
    can: { create: boolean };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Employees', href: route('employees.index') }];
const selectClass = 'border-input bg-background max-w-full rounded-md border px-3 py-2 text-sm';

export default function Employees({ employees, filters, positions, can }: EmployeesProps) {
    const [search, setSearch] = useState(filters.search ?? '');

    const applyFilters = (changes: EmployeesProps['filters']) => {
        const next = { ...filters, search, ...changes };
        router.get(
            route('employees.index'),
            { search: next.search || undefined, status: next.status || undefined, position: next.position || undefined },
            { replace: true, preserveState: true },
        );
    };

    const handleSearch = (e: FormEvent) => {
        e.preventDefault();
        applyFilters({});
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Employees" />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex items-center justify-between gap-4">
                    <h1 className="text-2xl font-bold">Employees</h1>
                    {can.create && (
                        <Button asChild>
                            <Link href={route('employees.create')}>
                                <PlusCircle size={18} /> Add Employee
                            </Link>
                        </Button>
                    )}
                </div>

                <form onSubmit={handleSearch} className="flex flex-wrap gap-2">
                    <Input
                        type="search"
                        aria-label="Search employees"
                        placeholder="Name, phone, ID number..."
                        className="w-full sm:w-64"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                    <select
                        aria-label="Status"
                        className={selectClass}
                        value={filters.status ?? ''}
                        onChange={(e) => applyFilters({ status: e.target.value })}
                    >
                        <option value="">All statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="terminated">Terminated</option>
                    </select>
                    <select
                        aria-label="Position"
                        className={selectClass}
                        value={filters.position ?? ''}
                        onChange={(e) => applyFilters({ position: e.target.value })}
                    >
                        <option value="">All positions</option>
                        {positions.map((position) => (
                            <option key={position} value={position}>
                                {position}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" variant="outline">
                        Search
                    </Button>
                </form>

                {employees.data.length === 0 ? (
                    <p className="text-muted-foreground py-12 text-center">No employees found.</p>
                ) : (
                    <>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    {['Name', 'Position', 'Phone', 'Hire date', 'Status'].map((header) => (
                                        <TableHead key={header} className="text-left font-medium">
                                            {header}
                                        </TableHead>
                                    ))}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {employees.data.map((employee) => (
                                    <TableRow key={employee.id}>
                                        <TableCell>
                                            <Link href={route('employees.show', employee.id)} className="font-medium hover:underline">
                                                {employee.user?.name ?? 'No user account'}
                                            </Link>
                                        </TableCell>
                                        <TableCell>{employee.position}</TableCell>
                                        <TableCell>{employee.phone}</TableCell>
                                        <TableCell>{employee.hire_date}</TableCell>
                                        <TableCell className="capitalize">{employee.status}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        <Pagination links={employees.links} />
                    </>
                )}
            </div>
        </AppLayout>
    );
}
