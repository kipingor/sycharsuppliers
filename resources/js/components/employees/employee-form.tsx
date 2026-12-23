import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

export interface Employee {
    id: number;
    user_id: number | null;
    phone: string;
    idnumber: string;
    position: string;
    salary: string;
    status: 'active' | 'inactive' | 'terminated';
    hire_date: string;
    user: { id: number; name: string; email: string } | null;
}

export interface EmployeeFormProps {
    employee?: Employee;
    users: { id: number; name: string; email: string }[];
    positions: string[];
}

const selectClass = 'border-input bg-background w-full rounded-md border px-3 py-2 text-sm';

export default function EmployeeForm({ employee, users, positions }: EmployeeFormProps) {
    const { data, setData, post, put, processing, errors } = useForm({
        user_id: employee?.user_id?.toString() ?? '',
        phone: employee?.phone ?? '',
        idnumber: employee?.idnumber ?? '',
        position: employee?.position ?? '',
        salary: employee?.salary ?? '',
        hire_date: employee?.hire_date ?? '',
        status: employee?.status ?? 'active',
    });

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (employee) {
            put(route('employees.update', employee.id));
        } else {
            post(route('employees.store'));
        }
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-4">
            <div>
                <Label htmlFor="user_id">Name (user account)</Label>
                <select id="user_id" className={selectClass} value={data.user_id} onChange={(e) => setData('user_id', e.target.value)}>
                    <option value="">No user account</option>
                    {users.map((user) => (
                        <option key={user.id} value={user.id}>
                            {user.name} ({user.email})
                        </option>
                    ))}
                </select>
                <p className="text-muted-foreground mt-1 text-xs">The employee's name comes from their user account.</p>
                <InputError message={errors.user_id} />
            </div>
            <div>
                <Label htmlFor="position">Position</Label>
                <Input
                    id="position"
                    list="positions"
                    maxLength={255}
                    value={data.position}
                    onChange={(e) => setData('position', e.target.value)}
                    required
                />
                <datalist id="positions">
                    {positions.map((position) => (
                        <option key={position} value={position} />
                    ))}
                </datalist>
                <InputError message={errors.position} />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <div>
                    <Label htmlFor="phone">Phone</Label>
                    <Input id="phone" type="tel" maxLength={20} value={data.phone} onChange={(e) => setData('phone', e.target.value)} required />
                    <InputError message={errors.phone} />
                </div>
                <div>
                    <Label htmlFor="idnumber">ID number</Label>
                    <Input id="idnumber" maxLength={20} value={data.idnumber} onChange={(e) => setData('idnumber', e.target.value)} required />
                    <InputError message={errors.idnumber} />
                </div>
                <div>
                    <Label htmlFor="salary">Salary (KES)</Label>
                    <Input
                        id="salary"
                        type="number"
                        min="0"
                        max="999999.99"
                        step="0.01"
                        value={data.salary}
                        onChange={(e) => setData('salary', e.target.value)}
                        required
                    />
                    <InputError message={errors.salary} />
                </div>
                <div>
                    <Label htmlFor="hire_date">Hire date</Label>
                    <Input id="hire_date" type="date" value={data.hire_date} onChange={(e) => setData('hire_date', e.target.value)} required />
                    <InputError message={errors.hire_date} />
                </div>
                <div>
                    <Label htmlFor="status">Status</Label>
                    <select
                        id="status"
                        className={selectClass}
                        value={data.status}
                        onChange={(e) => setData('status', e.target.value as Employee['status'])}
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="terminated">Terminated</option>
                    </select>
                    <InputError message={errors.status} />
                </div>
            </div>
            <div className="flex justify-end gap-2">
                <Button variant="outline" asChild>
                    <Link href={employee ? route('employees.show', employee.id) : route('employees.index')}>Cancel</Link>
                </Button>
                <Button type="submit" disabled={processing}>
                    {processing ? 'Saving...' : 'Save'}
                </Button>
            </div>
        </form>
    );
}
