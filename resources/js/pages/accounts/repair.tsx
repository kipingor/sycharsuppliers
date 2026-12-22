import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';

interface Person {
    name: string;
    email: string | null;
    phone: string | null;
    address: string | null;
}

interface Side {
    name: string;
    account_number: string;
    balance: number;
    open_bills: { id: number; period: string; balance: number }[];
}

interface RepairProps {
    account: { id: number; name: string; account_number: string };
    change: { id: number; date: string } | null;
    oldHolder: Person;
    newHolder: Person;
    changeDate: string;
    acrossBill: {
        id: number;
        period: string;
        issued_at: string;
        total: number;
        from_reading: number | null;
        to_reading: number | null;
    } | null;
    payments: { id: number; date: string; amount: number; method: string; reference: string | null }[];
    previousDebtCredits: number;
    preview: { before: number; old: Side; new: Side; moved_bills: number; moved_payments: number; final_bill: number | null } | null;
}

const filled = (person: Person) => ({
    name: person.name,
    email: person.email ?? '',
    phone: person.phone ?? '',
    address: person.address ?? '',
});

const balanceText = (balance: number) => (balance < 0 ? `in credit by ${formatCurrency(-balance)}` : `owes ${formatCurrency(balance)}`);

export default function RepairAccount(props: RepairProps) {
    const { account, change, oldHolder, newHolder, changeDate, acrossBill, payments, previousDebtCredits, preview } = props;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Accounts', href: route('accounts.index') },
        { title: 'Renamed accounts', href: route('accounts.repairs') },
        { title: account.account_number, href: '#' },
    ];

    const { data, setData, post, processing, errors, transform, isDirty, setDefaults } = useForm({
        change_date: changeDate,
        old: filled(oldHolder),
        new: filled(newHolder),
        across: 'split',
        reading_value: '',
        payment_ids: payments.filter((payment) => payment.date >= changeDate).map((payment) => payment.id),
        audit_id: change?.id ?? null,
    });
    const allErrors = errors as Record<string, string | undefined>;
    const current = preview && !isDirty ? preview : null;

    const changeDateTo = (date: string) => {
        setData((form) => ({
            ...form,
            change_date: date,
            payment_ids: payments.filter((payment) => payment.date >= date).map((payment) => payment.id),
        }));
        // Find which bill covers the new date.
        if (date) {
            router.get(
                route('accounts.repair.create', account.id),
                { change_date: date },
                { only: ['acrossBill'], preserveState: true, preserveScroll: true, replace: true },
            );
        }
    };

    const submit = (confirm: boolean) => {
        transform((form) => ({ ...form, confirm }));
        post(route('accounts.repair', account.id), { preserveScroll: true, onSuccess: () => setDefaults() });
    };

    const togglePayment = (id: number, checked: boolean) =>
        setData('payment_ids', checked ? [...data.payment_ids, id] : data.payment_ids.filter((paymentId) => paymentId !== id));

    const personFields = (key: 'old' | 'new', title: string) => (
        <fieldset className="space-y-3 rounded-md border p-4">
            <legend className="px-1 font-medium">{title}</legend>
            {(['name', 'phone', 'email', 'address'] as const).map((name) => (
                <div key={name}>
                    <Label htmlFor={`${key}_${name}`} className="capitalize">
                        {name}
                        {name === 'name' && ' *'}
                    </Label>
                    <Input
                        id={`${key}_${name}`}
                        type={name === 'email' ? 'email' : name === 'phone' ? 'tel' : 'text'}
                        value={data[key][name]}
                        onChange={(e) => setData(key, { ...data[key], [name]: e.target.value })}
                        className="mt-1"
                    />
                    <InputError message={allErrors[`${key}.${name}`]} className="mt-1" />
                </div>
            ))}
        </fieldset>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Separate holders of ${account.account_number}`} />
            <div className="mx-auto w-full max-w-4xl px-4 py-6">
                <Card>
                    <CardHeader>
                        <CardTitle>Separate the two holders of {account.account_number}</CardTitle>
                        <CardDescription>
                            The old holder keeps this account with the bills up to the change. The new holder gets a new account with everything after it.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                submit(false);
                            }}
                            className="space-y-6"
                        >
                            <div>
                                <Label htmlFor="change_date">When did the new person take over? *</Label>
                                <Input
                                    id="change_date"
                                    type="date"
                                    value={data.change_date}
                                    onChange={(e) => changeDateTo(e.target.value)}
                                    className="mt-1 max-w-xs"
                                />
                                {change && (
                                    <p className="text-muted-foreground mt-1 text-xs">
                                        The account was renamed on {change.date}. Change this if they moved in on another day.
                                    </p>
                                )}
                                <InputError message={errors.change_date} className="mt-1" />
                            </div>

                            <div className="grid gap-4 md:grid-cols-2">
                                {personFields('old', 'Old holder')}
                                {personFields('new', 'New holder')}
                            </div>

                            {acrossBill && (
                                <fieldset className="space-y-2 text-sm">
                                    <legend className="font-medium">
                                        Who pays the {acrossBill.period} bill? ({formatCurrency(acrossBill.total)}, issued {acrossBill.issued_at})
                                    </legend>
                                    {[
                                        ['split', 'Split it between them'],
                                        ['old', 'The old holder pays all of it'],
                                        ['new', 'The new holder pays all of it'],
                                    ].map(([value, label]) => (
                                        <label key={value} className="flex items-center gap-2">
                                            <input
                                                type="radio"
                                                name="across"
                                                value={value}
                                                checked={data.across === value}
                                                onChange={() => setData('across', value)}
                                            />
                                            {label}
                                        </label>
                                    ))}
                                    <InputError message={errors.across} />
                                </fieldset>
                            )}

                            {(!acrossBill || data.across === 'split') && (
                                <div>
                                    <Label htmlFor="reading_value">Meter reading on that day, if you have it (m³)</Label>
                                    <Input
                                        id="reading_value"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={data.reading_value}
                                        onChange={(e) => setData('reading_value', e.target.value)}
                                        className="mt-1 max-w-xs"
                                    />
                                    <p className="text-muted-foreground mt-1 text-xs">
                                        {acrossBill
                                            ? `Without it, the bill is split by days.${
                                                  acrossBill.from_reading !== null
                                                      ? ` The bill runs from ${acrossBill.from_reading} to ${acrossBill.to_reading} m³.`
                                                      : ''
                                              }`
                                            : 'No bill has gone out since the change. Without a reading, the new holder pays for the whole current month.'}
                                    </p>
                                    <InputError message={errors.reading_value} className="mt-1" />
                                </div>
                            )}

                            {payments.length > 0 && (
                                <fieldset className="space-y-2 text-sm">
                                    <legend className="font-medium">Tick the payments made by the new holder</legend>
                                    <div className="max-h-64 space-y-1 overflow-y-auto rounded-md border p-3">
                                        {payments.map((payment) => (
                                            <label key={payment.id} className="flex items-center gap-2">
                                                <Checkbox
                                                    checked={data.payment_ids.includes(payment.id)}
                                                    onCheckedChange={(checked) => togglePayment(payment.id, checked === true)}
                                                />
                                                {payment.date} · {formatCurrency(payment.amount)} · {payment.method}
                                                {payment.reference && ` · ${payment.reference}`}
                                            </label>
                                        ))}
                                    </div>
                                    <InputError message={errors.payment_ids} />
                                </fieldset>
                            )}

                            {previousDebtCredits > 0 && (
                                <Alert>
                                    <AlertCircle className="h-4 w-4" />
                                    <AlertDescription>
                                        {formatCurrency(previousDebtCredits)} was already written off this account as a previous resident's debt. It stays
                                        written off. To claim it from the old holder, void those credit notes after this repair.
                                    </AlertDescription>
                                </Alert>
                            )}

                            {current && (
                                <div className="space-y-3 rounded-md border p-4 text-sm" aria-live="polite">
                                    <p>
                                        Today the account {balanceText(current.before)}. {current.moved_bills} later bill(s) and {current.moved_payments}{' '}
                                        payment(s) move to the new account.
                                        {current.final_bill !== null &&
                                            ` ${current.old.name} also gets a final bill of ${formatCurrency(current.final_bill)}, by email if there is one.`}
                                    </p>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {[current.old, current.new].map((side) => (
                                            <div key={side.account_number}>
                                                <p className="font-medium">
                                                    {side.name} ({side.account_number}) {balanceText(side.balance)}
                                                </p>
                                                <ul className="text-muted-foreground list-disc pl-5">
                                                    {side.open_bills.map((bill) => (
                                                        <li key={bill.id}>
                                                            {bill.period}: {formatCurrency(bill.balance)}
                                                        </li>
                                                    ))}
                                                </ul>
                                            </div>
                                        ))}
                                    </div>
                                    <p className="text-muted-foreground">This cannot be undone with a button, so check both sides first.</p>
                                </div>
                            )}

                            <div className="flex justify-end gap-2">
                                <Link href={route('accounts.repairs')}>
                                    <Button type="button" variant="outline">
                                        Cancel
                                    </Button>
                                </Link>
                                <Button type="submit" variant={current ? 'outline' : 'default'} disabled={processing}>
                                    Preview
                                </Button>
                                {current && (
                                    <Button type="button" disabled={processing} onClick={() => submit(true)}>
                                        Confirm and separate
                                    </Button>
                                )}
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
