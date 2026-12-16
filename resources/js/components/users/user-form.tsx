import { Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/users';
import type {
    OfficeResource,
    RoleResource,
    SupervisorResource,
    UserLeaveBalance,
    UserResource,
    UserStatus,
} from '@/types';

type UserFormData = {
    role_id: string;
    office_id: string;
    supervisor_id: string;
    nip: string;
    name: string;
    position: string;
    email: string;
    phone: string;
    join_date: string;
    city: string;
    status: UserStatus;
    password: string;
    password_confirmation: string;
    carry_over_days: string;
    annual_quota_days: string;
};

type UserFormProps = {
    mode: 'create' | 'edit';
    user?: UserResource;
    roles: RoleResource[];
    offices: OfficeResource[];
    supervisors: SupervisorResource[];
    leaveBalance?: UserLeaveBalance | null;
    action: string;
    method: 'post' | 'put';
};

const statusOptions: UserStatus[] = ['pending', 'active', 'rejected'];

function capitalize(value: string): string {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

function Field({
    label,
    htmlFor,
    error,
    children,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={htmlFor}>{label}</Label>
            {children}
            <InputError message={error} className="mt-1" />
        </div>
    );
}

export default function UserForm({
    mode,
    user,
    roles,
    offices,
    supervisors,
    leaveBalance,
    action,
    method,
}: UserFormProps) {
    const isEdit = mode === 'edit';

    const form = useForm<UserFormData>({
        role_id: user ? String(user.role_id) : '',
        office_id: user ? String(user.office_id) : '',
        supervisor_id: user?.supervisor_id
            ? String(user.supervisor_id)
            : '',
        nip: user?.nip ?? '',
        name: user?.name ?? '',
        position: user?.position ?? '',
        email: user?.email ?? '',
        phone: user?.phone ?? '',
        join_date: user?.join_date ?? '',
        city: user?.city ?? '',
        status: user?.status ?? 'pending',
        password: '',
        password_confirmation: '',
        carry_over_days: String(leaveBalance?.carry_over_days ?? 0),
        annual_quota_days: String(leaveBalance?.annual_quota_days ?? 0),
    });

    const carryOverInput = Number(form.data.carry_over_days || 0);
    const annualQuotaInput = Number(form.data.annual_quota_days || 0);
    const grandTotal = carryOverInput + annualQuotaInput;

    // On edit, mirror the backend delta. Each bucket is clamped at zero
    // separately, so a change in one bucket never lifts the other one.
    let usableTotal = grandTotal;

    if (isEdit && leaveBalance) {
        const carryOverRemaining = Number(
            leaveBalance.carry_over_remaining ?? 0,
        );
        const annualRemaining = Number(leaveBalance.annual_remaining ?? 0);
        const deltaCarry =
            carryOverInput - Number(leaveBalance.carry_over_days ?? 0);
        const deltaQuota =
            annualQuotaInput - Number(leaveBalance.annual_quota_days ?? 0);

        usableTotal =
            Math.max(0, carryOverRemaining + deltaCarry) +
            Math.max(0, annualRemaining + deltaQuota);
    }

    function handleSubmit(event: FormEvent) {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            role_id: Number(data.role_id),
            office_id: Number(data.office_id),
            supervisor_id: data.supervisor_id
                ? Number(data.supervisor_id)
                : null,
            carry_over_days: Number(data.carry_over_days || 0),
            annual_quota_days: Number(data.annual_quota_days || 0),
        }));

        if (method === 'put') {
            form.put(action, { preserveScroll: true });
        } else {
            form.post(action, { preserveScroll: true });
        }
    }

    return (
        <form onSubmit={handleSubmit} className="space-y-8">
            <section className="grid gap-6 rounded-lg border bg-card p-6">
                <h2 className="text-base font-semibold">Account information</h2>

                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Role"
                        htmlFor="role_id"
                        error={form.errors.role_id}
                    >
                        <Select
                            value={form.data.role_id}
                            onValueChange={(value) =>
                                form.setData('role_id', value)
                            }
                        >
                            <SelectTrigger
                                id="role_id"
                                className="w-full"
                                aria-invalid={!!form.errors.role_id}
                            >
                                <SelectValue placeholder="Select a role" />
                            </SelectTrigger>
                            <SelectContent>
                                {roles.map((role) => (
                                    <SelectItem
                                        key={role.id}
                                        value={String(role.id)}
                                    >
                                        {capitalize(role.name)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>

                    <Field
                        label="Office"
                        htmlFor="office_id"
                        error={form.errors.office_id}
                    >
                        <Select
                            value={form.data.office_id}
                            onValueChange={(value) =>
                                form.setData('office_id', value)
                            }
                        >
                            <SelectTrigger
                                id="office_id"
                                className="w-full"
                                aria-invalid={!!form.errors.office_id}
                            >
                                <SelectValue placeholder="Select an office" />
                            </SelectTrigger>
                            <SelectContent>
                                {offices.map((office) => (
                                    <SelectItem
                                        key={office.id}
                                        value={String(office.id)}
                                    >
                                        {office.office_name} ({office.office_code})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>

                    <Field
                        label="Direct Supervisor (Leader)"
                        htmlFor="supervisor_id"
                        error={form.errors.supervisor_id}
                    >
                        <Select
                            value={form.data.supervisor_id || 'none'}
                            onValueChange={(value) =>
                                form.setData(
                                    'supervisor_id',
                                    value === 'none' ? '' : value,
                                )
                            }
                        >
                            <SelectTrigger
                                id="supervisor_id"
                                className="w-full"
                                aria-invalid={!!form.errors.supervisor_id}
                            >
                                <SelectValue placeholder="Select a supervisor" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="none">
                                    No direct supervisor
                                </SelectItem>
                                {supervisors.map((supervisor) => (
                                    <SelectItem
                                        key={supervisor.id}
                                        value={String(supervisor.id)}
                                    >
                                        {supervisor.name}
                                        {supervisor.nip
                                            ? ` (${supervisor.nip})`
                                            : ''}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>

                    <Field
                        label="Status"
                        htmlFor="status"
                        error={form.errors.status}
                    >
                        <Select
                            value={form.data.status}
                            onValueChange={(value) =>
                                form.setData(
                                    'status',
                                    value as UserStatus,
                                )
                            }
                        >
                            <SelectTrigger
                                id="status"
                                className="w-full"
                                aria-invalid={!!form.errors.status}
                            >
                                <SelectValue placeholder="Select a status" />
                            </SelectTrigger>
                            <SelectContent>
                                {statusOptions.map((status) => (
                                    <SelectItem key={status} value={status}>
                                        {capitalize(status)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>

                    <Field
                        label="Join date"
                        htmlFor="join_date"
                        error={form.errors.join_date}
                    >
                        <Input
                            id="join_date"
                            type="date"
                            value={form.data.join_date}
                            onChange={(event) =>
                                form.setData('join_date', event.target.value)
                            }
                        />
                    </Field>
                </div>
            </section>

            <section className="grid gap-6 rounded-lg border bg-card p-6">
                <div>
                    <h2 className="text-base font-semibold">Leave Quota</h2>
                    <p className="text-sm text-muted-foreground">
                        Yearly leave balance for the current year.
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Sisa Cuti (carry over)"
                        htmlFor="carry_over_days"
                        error={form.errors.carry_over_days}
                    >
                        <Input
                            id="carry_over_days"
                            type="number"
                            min={0}
                            value={form.data.carry_over_days}
                            onChange={(event) =>
                                form.setData(
                                    'carry_over_days',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>

                    <Field
                        label="Jatah Cuti (tahunan)"
                        htmlFor="annual_quota_days"
                        error={form.errors.annual_quota_days}
                    >
                        <Input
                            id="annual_quota_days"
                            type="number"
                            min={0}
                            value={form.data.annual_quota_days}
                            onChange={(event) =>
                                form.setData(
                                    'annual_quota_days',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                </div>

                <p className="text-sm text-muted-foreground">
                    Grand Total:{' '}
                    <span className="font-semibold text-foreground">
                        {grandTotal} hari
                    </span>
                </p>

                <p className="text-sm text-muted-foreground">
                    Sisa cuti tahun lalu adalah{' '}
                    <span className="font-semibold text-foreground">
                        {carryOverInput} hari
                    </span>{' '}
                    dan jatah kuota tahun ini adalah{' '}
                    <span className="font-semibold text-foreground">
                        {annualQuotaInput} hari
                    </span>{' '}
                    serta sisa cuti yang dapat dipakai adalah{' '}
                    <span className="font-semibold text-foreground">
                        {usableTotal} hari
                    </span>.
                </p>
            </section>

            <section className="grid gap-6 rounded-lg border bg-card p-6">
                <h2 className="text-base font-semibold">Personal information</h2>

                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="NIP" htmlFor="nip" error={form.errors.nip}>
                        <Input
                            id="nip"
                            value={form.data.nip}
                            onChange={(event) =>
                                form.setData('nip', event.target.value)
                            }
                            placeholder="e.g. 010226"
                        />
                    </Field>

                    <Field
                        label="Name"
                        htmlFor="name"
                        error={form.errors.name}
                    >
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            placeholder="Full name"
                        />
                    </Field>

                    <Field
                        label="Position"
                        htmlFor="position"
                        error={form.errors.position}
                    >
                        <Input
                            id="position"
                            value={form.data.position}
                            onChange={(event) =>
                                form.setData('position', event.target.value)
                            }
                            placeholder="Job title"
                        />
                    </Field>

                    <Field
                        label="Email"
                        htmlFor="email"
                        error={form.errors.email}
                    >
                        <Input
                            id="email"
                            type="email"
                            value={form.data.email}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                            placeholder="email@example.com"
                        />
                    </Field>

                    <Field
                        label="Phone"
                        htmlFor="phone"
                        error={form.errors.phone}
                    >
                        <Input
                            id="phone"
                            type="tel"
                            value={form.data.phone}
                            onChange={(event) =>
                                form.setData('phone', event.target.value)
                            }
                            placeholder="Phone number"
                        />
                    </Field>

                    <Field
                        label="City"
                        htmlFor="city"
                        error={form.errors.city}
                    >
                        <Input
                            id="city"
                            value={form.data.city}
                            onChange={(event) =>
                                form.setData('city', event.target.value)
                            }
                            placeholder="City"
                        />
                    </Field>
                </div>
            </section>

            <section className="grid gap-6 rounded-lg border bg-card p-6">
                <h2 className="text-base font-semibold">Security</h2>

                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Password"
                        htmlFor="password"
                        error={form.errors.password}
                    >
                        <PasswordInput
                            id="password"
                            value={form.data.password}
                            onChange={(event) =>
                                form.setData('password', event.target.value)
                            }
                            autoComplete={
                                isEdit ? 'new-password' : 'new-password'
                            }
                            placeholder={
                                isEdit
                                    ? 'Leave blank to keep current password'
                                    : 'Minimum 8 characters'
                            }
                        />
                    </Field>

                    <Field
                        label="Confirm password"
                        htmlFor="password_confirmation"
                        error={form.errors.password_confirmation}
                    >
                        <PasswordInput
                            id="password_confirmation"
                            value={form.data.password_confirmation}
                            onChange={(event) =>
                                form.setData(
                                    'password_confirmation',
                                    event.target.value,
                                )
                            }
                            autoComplete="new-password"
                            placeholder="Re-enter password"
                        />
                    </Field>
                </div>
            </section>

            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <Button type="button" variant="secondary" asChild>
                    <Link href={index()}>Cancel</Link>
                </Button>

                <Button type="submit" disabled={form.processing}>
                    {form.processing && <Spinner />}
                    {isEdit ? 'Save changes' : 'Create user'}
                </Button>
            </div>
        </form>
    );
}
