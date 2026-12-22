import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';

interface HandoverProps {
    meter: {
        id: number;
        meter_number: string;
        meter_name: string;
        account: { id: number; name: string; account_number: string } | null;
        balance: number | null;
        latest_reading: { value: number; date: string; estimated: boolean } | null;
    };
    accounts: { id: number; name: string; account_number: string; status: string }[];
    preview: {
        old_holder: { name: string; account_number: string; status: string; email: string | null };
        new_holder: { name: string; account_number: string };
        final_units: number;
        final_bill: number | null;
        billed_later: boolean;
        old_balance: number;
        transferred: number;
        over_billed_units: number;
        reading: number;
    } | null;
}

export default function HandOverMeter({ meter, accounts, preview }: HandoverProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Meters', href: route('meters.index') },
        { title: meter.meter_number, href: route('meters.show', meter.id) },
        { title: 'Hand over', href: '#' },
    ];

    const { data, setData, post, processing, errors, transform, isDirty, setDefaults } = useForm({
        existing: false as boolean,
        handover_date: new Date().toLocaleDateString('en-CA'),
        reading_value: '',
        to_account_id: '',
        name: '',
        email: '',
        phone: '',
        address: '',
        transfer_debt: false as boolean,
        notes: '',
    });
    const otherErrors = errors as Record<string, string | undefined>;

    // The preview only counts while the form still says what was previewed.
    const current = preview && !isDirty ? preview : null;

    const submit = (confirm: boolean) => {
        transform((form) => ({ ...form, to_account_id: form.existing ? form.to_account_id : '', confirm }));
        post(route('meters.handover', meter.id), { preserveScroll: true, onSuccess: () => setDefaults() });
    };

    const field = (name: 'name' | 'email' | 'phone' | 'address', label: string, type = 'text') => (
        <div>
            <Label htmlFor={name}>{label}</Label>
            <Input id={name} type={type} value={data[name]} onChange={(e) => setData(name, e.target.value)} className="mt-1" />
            <InputError message={errors[name]} className="mt-1" />
        </div>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Hand over meter ${meter.meter_number}`} />
            <div className="mx-auto w-full max-w-3xl px-4 py-6">
                <Card>
                    <CardHeader>
                        <CardTitle>Hand over meter {meter.meter_number}</CardTitle>
                        <CardDescription>
                            For a sale or a change of tenant. {meter.account?.name ?? 'The old holder'} keeps their bills and any debt, and the new holder
                            pays only for water used after the handover reading.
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
                            <div className="rounded-md border p-4 text-sm">
                                <p className="font-medium">
                                    {meter.account?.name} · {meter.account?.account_number}
                                </p>
                                {meter.balance !== null && (
                                    <p className="text-muted-foreground">
                                        {meter.balance < 0 ? `In credit by ${formatCurrency(-meter.balance)}` : `Owes ${formatCurrency(meter.balance)}`}
                                    </p>
                                )}
                                {meter.latest_reading && (
                                    <p className="text-muted-foreground">
                                        Last reading: {meter.latest_reading.value} m³ on {meter.latest_reading.date}
                                        {meter.latest_reading.estimated && ' (estimated)'}
                                    </p>
                                )}
                            </div>

                            {(otherErrors.meter || otherErrors.later_bill) && (
                                <Alert variant="destructive">
                                    <AlertCircle className="h-4 w-4" />
                                    <AlertDescription>
                                        <p>{otherErrors.meter ?? otherErrors.later_bill}</p>
                                        {otherErrors.later_bill && meter.account && (
                                            <Link href={route('accounts.repair.create', meter.account.id)} className="underline">
                                                Separate the two holders' bills instead
                                            </Link>
                                        )}
                                    </AlertDescription>
                                </Alert>
                            )}

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="handover_date">Handover date *</Label>
                                    <Input
                                        id="handover_date"
                                        type="date"
                                        value={data.handover_date}
                                        onChange={(e) => setData('handover_date', e.target.value)}
                                        className="mt-1"
                                    />
                                    <InputError message={errors.handover_date} className="mt-1" />
                                </div>
                                <div>
                                    <Label htmlFor="reading_value">Meter reading that day (m³) *</Label>
                                    <Input
                                        id="reading_value"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={data.reading_value}
                                        onChange={(e) => setData('reading_value', e.target.value)}
                                        className="mt-1"
                                    />
                                    <InputError message={errors.reading_value} className="mt-1" />
                                </div>
                            </div>

                            <fieldset className="space-y-4">
                                <legend className="font-medium">Who takes over?</legend>
                                <div className="flex flex-wrap gap-4 text-sm">
                                    <label className="flex items-center gap-2">
                                        <input type="radio" name="holder" checked={!data.existing} onChange={() => setData('existing', false)} /> A new person
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <input type="radio" name="holder" checked={data.existing} onChange={() => setData('existing', true)} /> Someone with an account,
                                        such as the owner
                                    </label>
                                </div>
                                {data.existing ? (
                                    <div>
                                        <Label htmlFor="to_account_id">Account *</Label>
                                        <select
                                            id="to_account_id"
                                            value={data.to_account_id}
                                            onChange={(e) => setData('to_account_id', e.target.value)}
                                            className="border-input bg-background mt-1 w-full rounded-md border px-3 py-2 text-sm"
                                        >
                                            <option value="">Choose an account</option>
                                            {accounts.map((account) => (
                                                <option key={account.id} value={account.id}>
                                                    {account.name} · {account.account_number}
                                                    {account.status === 'inactive' ? ' (closed, will reopen)' : ''}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.to_account_id ?? errors.name} className="mt-1" />
                                    </div>
                                ) : (
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {field('name', 'Name *')}
                                        {field('phone', 'Phone', 'tel')}
                                        {field('email', 'Email', 'email')}
                                        {field('address', 'Address, if different from the current one')}
                                    </div>
                                )}
                            </fieldset>

                            <div className="space-y-1">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox checked={data.transfer_debt} onCheckedChange={(checked) => setData('transfer_debt', checked === true)} />
                                    The new holder agreed to take over the old holder's debt
                                </label>
                                <InputError message={errors.transfer_debt} />
                            </div>

                            <div>
                                <Label htmlFor="notes">Notes{data.transfer_debt && ' (who agreed, and when) *'}</Label>
                                <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} className="mt-1" />
                                <InputError message={errors.notes} className="mt-1" />
                            </div>

                            {current && (
                                <div className="space-y-3 rounded-md border p-4 text-sm" aria-live="polite">
                                    <p className="font-medium">What will happen</p>
                                    <ul className="list-disc space-y-1 pl-5">
                                        {current.final_bill !== null && (
                                            <li>
                                                {current.old_holder.name} gets a final bill of {formatCurrency(current.final_bill)} for {current.final_units}{' '}
                                                m³{current.old_holder.email ? `, emailed to ${current.old_holder.email}` : ' (no email on the account)'}.
                                            </li>
                                        )}
                                        {current.billed_later && (
                                            <li>{current.old_holder.name}'s last usage goes on their next monthly bill, because they have other meters.</li>
                                        )}
                                        {current.final_bill === null && !current.billed_later && <li>There is no unbilled water, so no final bill.</li>}
                                        {current.transferred > 0 && (
                                            <li>
                                                {formatCurrency(current.transferred)} moves to {current.new_holder.name} and shows as its own line on their
                                                next bill.
                                            </li>
                                        )}
                                        <li>
                                            {current.old_holder.name}{' '}
                                            {current.old_balance < 0
                                                ? `is in credit by ${formatCurrency(-current.old_balance)}, to refund`
                                                : `will owe ${formatCurrency(current.old_balance)} in total`}
                                            {current.old_holder.status === 'inactive' && ', and the account closes'}.
                                        </li>
                                        <li>
                                            {current.new_holder.name} ({current.new_holder.account_number}) pays from {current.reading} m³.
                                        </li>
                                    </ul>
                                    {current.over_billed_units > 0 && (
                                        <Alert>
                                            <AlertCircle className="h-4 w-4" />
                                            <AlertDescription>
                                                The last bill was estimated {current.over_billed_units} m³ too high. Consider a credit note for{' '}
                                                {current.old_holder.name}.
                                            </AlertDescription>
                                        </Alert>
                                    )}
                                    {current.old_balance > 0 && (
                                        <p className="text-muted-foreground">
                                            To collect the debt before the handover, leave this page without confirming.
                                        </p>
                                    )}
                                </div>
                            )}

                            <div className="flex justify-end gap-2">
                                <Link href={route('meters.show', meter.id)}>
                                    <Button type="button" variant="outline">
                                        Cancel
                                    </Button>
                                </Link>
                                <Button type="submit" variant={current ? 'outline' : 'default'} disabled={processing}>
                                    Preview
                                </Button>
                                {current && (
                                    <Button type="button" disabled={processing} onClick={() => submit(true)}>
                                        Confirm handover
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
