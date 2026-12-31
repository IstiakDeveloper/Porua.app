import Button from '@/Components/Button';
import Card from '@/Components/Card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { bdDateTimeLabel } from '@/utils/datetime';
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';
import { BASE, Check, Field, input, keep, td, th } from './settings/ui';
import SmsTab, { type Sms } from './settings/SmsTab';
import TimesTab, { HolidaysTab, type Holiday, type HolidayList, type Rules } from './settings/TimesTab';

type Device = {
    id: number;
    allowed_ips: string | null;
    name: string;
    model: string | null;
    serial_number: string;
    status: string;
    timezone_offset: number;
    accept_from: string | null;
    user_sync_enabled: boolean;
    log_clean_enabled: boolean;
    log_clean_days: number;
    last_ip: string | null;
    firmware: string | null;
    removal_hold: number;
    clean_note: string | null;
    online: boolean;
    last_seen_at: string | null;
    last_punch_at: string | null;
    last_cleaned_at: string | null;
    users_read_at: string | null;
    on_device: number;
    unknown_users: { pin: string; name: string | null }[];
    pending: number;
    failed: number;
};
type Teacher = { id: number; name: string; employee_id: string; shift_id: number | null; shift_from: string | null };
type Alert = { id: number; kind: string; message: string; created_at: string };
type Shift = { id: number; name: string; in_time: string; late_time: string; out_time: string | null; absent_after: string };
type ClassRow = { id: number; name: string; attendance_shift_id: number | null; attendance_start_date: string | null };
type OnDevice = { on: boolean; finger?: boolean; face?: boolean; card?: boolean };
type Person = { type: string; id: number; pin: string; name: string; code: string; class: string | null; devices: Record<string, OnDevice> };
type Problem = { id: number; pin: string; status: string; note: string | null; device: string; punched_at: string };
type Server = {
    host: string;
    port: number;
    custom_host: string | null;
    custom_port: number | null;
    absent_after: string;
    staff_start: string | null;
    auto_absent: boolean;
    hidden_before: string | null;
    last_run: string | null;
    your_ip: string;
};
type Props = {
    devices: Device[];
    alerts: Alert[];
    teachers: Teacher[];
    rules: Rules;
    holidays: Holiday[];
    holidayLists: HolidayList[];
    sms: Sms;
    shifts: Shift[];
    classes: ClassRow[];
    people: Person[];
    problems: Problem[];
    server: Server;
};

function DeviceForm({ device, yourIp, close }: { device: Device | null; yourIp: string; close: () => void }) {
    const form = useForm({
        name: device?.name ?? '',
        model: device?.model ?? 'MB460',
        serial_number: device?.serial_number ?? '',
        allowed_ips: device?.allowed_ips ?? '',
        status: device?.status === 'inactive' ? 'inactive' : 'active',
        timezone_offset: device?.timezone_offset ?? 6,
        accept_from: device?.accept_from ?? new Date().toLocaleDateString('en-CA'),
        user_sync_enabled: device?.user_sync_enabled ?? true,
        log_clean_enabled: device?.log_clean_enabled ?? false,
        log_clean_days: device?.log_clean_days ?? 15,
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: close };
        if (device) form.put(`${BASE}/${device.id}`, options);
        else form.post(BASE, options);
    };

    return (
        <Card title={device ? `Edit ${device.name}` : 'Add machine'}>
            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Field label="Name" error={form.errors.name}>
                        <input className={input} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                    </Field>
                    <Field label="Model" error={form.errors.model}>
                        <input className={input} value={form.data.model} onChange={(e) => form.setData('model', e.target.value)} />
                    </Field>
                    <Field label="Serial number" error={form.errors.serial_number} hint="Machine menu: System Info > Device Info">
                        <input className={input} value={form.data.serial_number} onChange={(e) => form.setData('serial_number', e.target.value)} required />
                    </Field>
                    <Field label="Status" error={form.errors.status}>
                        <select className={input} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </Field>
                    <Field label="Time zone (hours from UTC)" error={form.errors.timezone_offset}>
                        <input
                            type="number"
                            step="0.5"
                            className={input}
                            value={form.data.timezone_offset}
                            onChange={(e) => form.setData('timezone_offset', Number(e.target.value))}
                        />
                    </Field>
                    <Field label="Count punches from" error={form.errors.accept_from} hint="Older punches are kept but do not change attendance.">
                        <input type="date" className={input} value={form.data.accept_from} onChange={(e) => form.setData('accept_from', e.target.value)} required />
                    </Field>
                    <Field label="Clean logs every (days)" error={form.errors.log_clean_days}>
                        <input
                            type="number"
                            min={1}
                            max={60}
                            className={input}
                            value={form.data.log_clean_days}
                            onChange={(e) => form.setData('log_clean_days', Number(e.target.value))}
                        />
                    </Field>
                    <Field
                        label="Allowed IP addresses"
                        error={form.errors.allowed_ips}
                        hint={`Only for a fixed (static) internet line. Empty allows any. ${device?.last_ip ? `Machine now: ${device.last_ip}` : `You now: ${yourIp}`}`}
                    >
                        <input className={input} value={form.data.allowed_ips} onChange={(e) => form.setData('allowed_ips', e.target.value)} />
                    </Field>
                    <div className="space-y-2 pt-6">
                        <Check label="Add and remove people automatically" checked={form.data.user_sync_enabled} onChange={(v) => form.setData('user_sync_enabled', v)} />
                        <Check label="Clean logs automatically" checked={form.data.log_clean_enabled} onChange={(v) => form.setData('log_clean_enabled', v)} />
                    </div>
                </div>
                <div className="flex justify-end gap-2">
                    <Button type="button" size="sm" variant="outline" onClick={close}>
                        Cancel
                    </Button>
                    <Button type="submit" size="sm" loading={form.processing}>
                        Save
                    </Button>
                </div>
            </form>
        </Card>
    );
}

function Machines({ devices, people, server }: Props) {
    const [editing, setEditing] = useState<Device | 'new' | null>(null);
    const act = (device: Device, action: string, question?: string) => {
        if (!question || confirm(question)) router.post(`${BASE}/${device.id}/action`, { action }, keep);
    };

    return (
        <div className="space-y-4">
            <Card title="Enter this on the machine" subtitle="Comm. > Cloud Server Setting (ADMS). Punches count the same on every machine.">
                <div className="flex flex-wrap gap-8 text-sm">
                    <div>
                        <div className="text-gray-500">Server address</div>
                        <div className="font-mono text-lg font-semibold">{server.host}</div>
                    </div>
                    <div>
                        <div className="text-gray-500">Port</div>
                        <div className="font-mono text-lg font-semibold">{server.port}</div>
                    </div>
                </div>
            </Card>

            <div className="flex justify-end">
                <Button size="sm" icon={<Plus className="h-4 w-4" />} onClick={() => setEditing('new')}>
                    Add machine
                </Button>
            </div>
            {editing && (
                <DeviceForm
                    key={editing === 'new' ? 'new' : editing.id}
                    device={editing === 'new' ? null : editing}
                    yourIp={server.your_ip}
                    close={() => setEditing(null)}
                />
            )}
            {devices.length === 0 && <p className="py-8 text-center text-sm text-gray-500">No machine yet. Add one with its serial number.</p>}

            <div className="grid gap-4 lg:grid-cols-2">
                {devices.map((device) => (
                    <Card
                        key={device.id}
                        title={device.name}
                        subtitle={[device.model, device.serial_number].filter(Boolean).join(' · ')}
                        action={
                            <span
                                className={`rounded-full px-2.5 py-1 text-xs font-semibold ${
                                    device.status !== 'active'
                                        ? 'bg-amber-100 text-amber-800'
                                        : device.online
                                          ? 'bg-emerald-100 text-emerald-800'
                                          : 'bg-red-100 text-red-700'
                                }`}
                            >
                                {device.status === 'pending' ? 'Waiting for approval' : device.status === 'inactive' ? 'Inactive' : device.online ? 'Online' : 'Offline'}
                            </span>
                        }
                    >
                        <dl className="grid grid-cols-2 gap-3 text-sm">
                            {[
                                ['Last contact', device.last_seen_at ? bdDateTimeLabel(device.last_seen_at) : 'Never'],
                                ['Last punch', device.last_punch_at ? bdDateTimeLabel(device.last_punch_at) : 'None'],
                                ['People on machine', `${device.on_device} of ${people.length}`],
                                ['Changes', `${device.pending} pending, ${device.failed} failed`],
                                ['Logs cleaned', device.last_cleaned_at ? bdDateTimeLabel(device.last_cleaned_at) : 'Never'],
                                ['Auto clean', device.log_clean_enabled ? `Every ${device.log_clean_days} days` : 'Off'],
                            ].map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-gray-500">{label}</dt>
                                    <dd className="font-medium text-gray-900">{value}</dd>
                                </div>
                            ))}
                        </dl>
                        {device.clean_note && <p className="mt-3 rounded-lg bg-amber-50 p-2 text-sm text-amber-800">{device.clean_note}</p>}
                        {device.removal_hold > 0 && (
                            <div className="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-800">
                                <p>{device.removal_hold} people would be removed at once, so removal is paused. Finish promotion first if the session has just changed.</p>
                                <Button
                                    size="sm"
                                    variant="danger"
                                    className="mt-2"
                                    onClick={() => act(device, 'approve_removal', `Remove ${device.removal_hold} people from ${device.name}? Their fingerprints and faces on it are lost.`)}
                                >
                                    Approve removal
                                </Button>
                            </div>
                        )}
                        {device.unknown_users.length > 0 && (
                            <p className="mt-3 text-sm text-gray-600">
                                On the machine but not in the software (left alone):{' '}
                                {device.unknown_users
                                    .slice(0, 20)
                                    .map((user) => `${user.pin}${user.name ? ` ${user.name}` : ''}`)
                                    .join(', ')}
                                {device.unknown_users.length > 20 && ` and ${device.unknown_users.length - 20} more`}
                            </p>
                        )}
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Button size="sm" variant="outline" icon={<Pencil className="h-3.5 w-3.5" />} onClick={() => setEditing(device)}>
                                {device.status === 'pending' ? 'Approve' : 'Edit'}
                            </Button>
                            {device.status === 'active' && (
                                <>
                                    <Button size="sm" variant="outline" onClick={() => act(device, 'sync')}>
                                        Sync people
                                    </Button>
                                    <Button size="sm" variant="outline" onClick={() => act(device, 'read_users')}>
                                        Read user list
                                    </Button>
                                    {device.failed > 0 && (
                                        <Button size="sm" variant="outline" onClick={() => act(device, 'retry_failed')}>
                                            Retry failed
                                        </Button>
                                    )}
                                    <Button size="sm" variant="outline" onClick={() => act(device, 'clean_logs', 'Check the logs and clear them if the server has every one?')}>
                                        Clean logs
                                    </Button>
                                </>
                            )}
                            <Button
                                size="sm"
                                variant="ghost"
                                aria-label={`Delete ${device.name}`}
                                onClick={() => confirm(`Delete ${device.name}?`) && router.delete(`${BASE}/${device.id}`, keep)}
                            >
                                <Trash2 className="h-4 w-4 text-red-600" />
                            </Button>
                        </div>
                    </Card>
                ))}
            </div>
        </div>
    );
}

function Classes({ shifts, classes, teachers }: Props) {
    const [shiftId, setShiftId] = useState<number | null>(null);
    const empty = { name: '', in_time: '08:00', late_time: '08:15', out_time: '', absent_after: '10:00' };
    const shift = useForm(empty);
    const bulk = useForm({ class_ids: [] as number[], shift: '', start_date: '', clear_start_date: false as boolean });
    const edit = (row: Shift | null) => {
        setShiftId(row?.id ?? null);
        const time = (value: string | null) => (value ?? '').slice(0, 5);
        shift.setData(
            row
                ? { name: row.name, in_time: time(row.in_time), late_time: time(row.late_time), out_time: time(row.out_time), absent_after: time(row.absent_after) }
                : empty,
        );
    };
    const saveShift = (e: FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => edit(null) };
        if (shiftId) shift.put(`${BASE}/shifts/${shiftId}`, options);
        else shift.post(`${BASE}/shifts`, options);
    };
    const times = [
        ['in_time', 'Start'],
        ['late_time', 'Late from'],
        ['absent_after', 'Absent after'],
        ['out_time', 'End (optional)'],
    ] as const;
    const picked = bulk.data.class_ids;

    return (
        <div className="space-y-4">
            <Card title="Shifts" subtitle="A class or teacher without a shift uses the times in Times & weekend.">
                <form onSubmit={saveShift} className="grid items-start gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <Field label="Name" error={shift.errors.name}>
                        <input className={input} value={shift.data.name} placeholder="Morning" onChange={(e) => shift.setData('name', e.target.value)} required />
                    </Field>
                    {times.map(([key, label]) => (
                        <Field key={key} label={label} error={shift.errors[key]}>
                            <input type="time" className={input} value={shift.data[key]} onChange={(e) => shift.setData(key, e.target.value)} required={key !== 'out_time'} />
                        </Field>
                    ))}
                    <div className="flex gap-2 pt-6">
                        <Button type="submit" size="sm" loading={shift.processing}>
                            {shiftId ? 'Save' : 'Add'}
                        </Button>
                        {shiftId && (
                            <Button type="button" size="sm" variant="outline" onClick={() => edit(null)}>
                                Cancel
                            </Button>
                        )}
                    </div>
                </form>
                <div className="mt-4 divide-y divide-gray-200">
                    {shifts.map((row) => (
                        <div key={row.id} className="flex items-center justify-between py-2 text-sm">
                            <span>
                                <strong>{row.name}</strong>: {row.in_time.slice(0, 5)} start, late from {row.late_time.slice(0, 5)}, absent after {row.absent_after.slice(0, 5)}
                                {row.out_time && `, ends ${row.out_time.slice(0, 5)}`}
                            </span>
                            <span className="flex gap-1">
                                <Button size="sm" variant="ghost" aria-label={`Edit ${row.name}`} onClick={() => edit(row)}>
                                    <Pencil className="h-4 w-4" />
                                </Button>
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    aria-label={`Delete ${row.name}`}
                                    onClick={() => confirm(`Delete ${row.name}?`) && router.delete(`${BASE}/shifts/${row.id}`, keep)}
                                >
                                    <Trash2 className="h-4 w-4 text-red-600" />
                                </Button>
                            </span>
                        </div>
                    ))}
                </div>
            </Card>

            <Card title="Classes" subtitle="Students are marked absent automatically only from the class's start date. Leave it empty until the class is enrolled.">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        bulk.put(`${BASE}/classes`, { preserveScroll: true, onSuccess: () => bulk.reset() });
                    }}
                    className="mb-4 grid items-end gap-3 sm:grid-cols-4"
                >
                    <Field label="Shift" error={bulk.errors.shift}>
                        <select className={input} value={bulk.data.shift} onChange={(e) => bulk.setData('shift', e.target.value)}>
                            <option value="">No change</option>
                            <option value="none">School-wide times</option>
                            {shifts.map((row) => (
                                <option key={row.id} value={row.id}>
                                    {row.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Attendance start date" error={bulk.errors.start_date}>
                        <input type="date" className={input} value={bulk.data.start_date} onChange={(e) => bulk.setData('start_date', e.target.value)} />
                    </Field>
                    <Check label="Clear start date" checked={bulk.data.clear_start_date} onChange={(v) => bulk.setData('clear_start_date', v)} />
                    <Button type="submit" size="sm" disabled={picked.length === 0} loading={bulk.processing}>
                        Apply to {picked.length} classes
                    </Button>
                </form>
                <div className="overflow-x-auto">
                    <table className="min-w-full divide-y divide-gray-200">
                        <thead>
                            <tr>
                                <th className={th}>
                                    <input
                                        type="checkbox"
                                        aria-label="Select all classes"
                                        checked={picked.length === classes.length && classes.length > 0}
                                        onChange={(e) => bulk.setData('class_ids', e.target.checked ? classes.map((row) => row.id) : [])}
                                    />
                                </th>
                                <th className={th}>Class</th>
                                <th className={th}>Shift</th>
                                <th className={th}>Start date</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-200">
                            {classes.map((row) => (
                                <tr key={row.id}>
                                    <td className={td}>
                                        <input
                                            type="checkbox"
                                            aria-label={`Select ${row.name}`}
                                            checked={picked.includes(row.id)}
                                            onChange={(e) => bulk.setData('class_ids', e.target.checked ? [...picked, row.id] : picked.filter((id) => id !== row.id))}
                                        />
                                    </td>
                                    <td className={td}>{row.name}</td>
                                    <td className={td}>{shifts.find((item) => item.id === row.attendance_shift_id)?.name ?? 'School-wide times'}</td>
                                    <td className={td}>{row.attendance_start_date ?? 'Not started'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>
            <TeacherShifts teachers={teachers} shifts={shifts} />
        </div>
    );
}

function TeacherShifts({ teachers, shifts }: { teachers: Teacher[]; shifts: Shift[] }) {
    const form = useForm({ teacher_ids: [] as number[], shift_id: '', from: new Date().toLocaleDateString('en-CA') });
    const picked = form.data.teacher_ids;

    return (
        <Card title="Teachers" subtitle="Other staff have their own times on the Other Staff page.">
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(`${BASE}/teachers`, { preserveScroll: true, onSuccess: () => form.setData('teacher_ids', []) });
                }}
                className="mb-4 grid items-start gap-3 sm:grid-cols-3"
            >
                <Field label="Shift" error={form.errors.shift_id}>
                    <select className={input} value={form.data.shift_id} onChange={(e) => form.setData('shift_id', e.target.value)}>
                        <option value="">School-wide times</option>
                        {shifts.map((row) => (
                            <option key={row.id} value={row.id}>
                                {row.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="From date" error={form.errors.from} hint="Earlier days keep the status they were saved with.">
                    <input type="date" className={input} value={form.data.from} onChange={(e) => form.setData('from', e.target.value)} required />
                </Field>
                <div className="sm:pt-6">
                    <Button type="submit" size="sm" disabled={picked.length === 0} loading={form.processing}>
                        Apply to {picked.length} teachers
                    </Button>
                </div>
            </form>
            <div className="max-h-96 overflow-auto">
                <table className="min-w-full divide-y divide-gray-200">
                    <thead className="sticky top-0 bg-white">
                        <tr>
                            <th className={th}>
                                <input
                                    type="checkbox"
                                    aria-label="Select all teachers"
                                    checked={picked.length === teachers.length && teachers.length > 0}
                                    onChange={(e) => form.setData('teacher_ids', e.target.checked ? teachers.map((row) => row.id) : [])}
                                />
                            </th>
                            <th className={th}>Teacher</th>
                            <th className={th}>ID</th>
                            <th className={th}>Shift</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-200">
                        {teachers.map((row) => (
                            <tr key={row.id}>
                                <td className={td}>
                                    <input
                                        type="checkbox"
                                        aria-label={`Select ${row.name}`}
                                        checked={picked.includes(row.id)}
                                        onChange={(e) => form.setData('teacher_ids', e.target.checked ? [...picked, row.id] : picked.filter((id) => id !== row.id))}
                                    />
                                </td>
                                <td className={td}>{row.name}</td>
                                <td className={`${td} font-mono`}>{row.employee_id}</td>
                                <td className={td}>
                                    {shifts.find((item) => item.id === row.shift_id)?.name ?? 'School-wide times'}
                                    {row.shift_id && row.shift_from ? ` from ${row.shift_from}` : ''}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Card>
    );
}

function People({ people, devices, classes }: Props) {
    const [search, setSearch] = useState('');
    const [className, setClassName] = useState('');
    const [missing, setMissing] = useState(false);
    const active = devices.filter((device) => device.status === 'active');
    const enrolled = (state?: OnDevice) => !!state && (state.finger || state.face || state.card);
    const rows = useMemo(() => {
        const text = search.trim().toLowerCase();
        return people.filter(
            (person) =>
                (!text || `${person.name} ${person.code} ${person.pin}`.toLowerCase().includes(text)) &&
                (!className || (person.class ?? person.type) === className) &&
                (!missing || active.some((device) => !enrolled(person.devices[device.id]))),
        );
    }, [people, search, className, missing, devices]);

    return (
        <Card title="People on the machines" subtitle="Active teachers and staff, and active students of the current session.">
            <div className="mb-4 grid items-center gap-3 sm:grid-cols-3">
                <input className={input} placeholder="Name, ID or machine number" value={search} onChange={(e) => setSearch(e.target.value)} />
                <select className={input} aria-label="Class" value={className} onChange={(e) => setClassName(e.target.value)}>
                    <option value="">Everyone</option>
                    <option value="teacher">Teachers</option>
                    <option value="staff">Other staff</option>
                    {classes.map((row) => (
                        <option key={row.id} value={row.name}>
                            {row.name}
                        </option>
                    ))}
                </select>
                <Check label="Only those not enrolled on every machine" checked={missing} onChange={setMissing} />
            </div>
            <p className="mb-2 text-sm text-gray-500">{rows.length} people</p>
            <div className="max-h-[32rem] overflow-auto">
                <table className="min-w-full divide-y divide-gray-200">
                    <thead className="sticky top-0 bg-white">
                        <tr>
                            <th className={th}>Machine no.</th>
                            <th className={th}>Name</th>
                            <th className={th}>Class</th>
                            {active.map((device) => (
                                <th key={device.id} className={th}>
                                    {device.name}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-200">
                        {rows.map((person) => (
                            <tr key={`${person.type}-${person.id}`}>
                                <td className={`${td} font-mono`}>{person.pin}</td>
                                <td className={td}>{person.name}</td>
                                <td className={td}>{person.class ?? (person.type === 'teacher' ? 'Teacher' : 'Staff')}</td>
                                {active.map((device) => {
                                    const state = person.devices[device.id];
                                    const marks = [state?.finger && 'finger', state?.face && 'face', state?.card && 'card'].filter(Boolean).join(', ');
                                    return (
                                        <td key={device.id} className={`${td} ${marks ? 'text-emerald-700' : state?.on ? 'text-amber-700' : 'text-gray-400'}`}>
                                            {marks || (state?.on ? 'Added, not enrolled' : 'Not added yet')}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Card>
    );
}

function Problems({ problems }: Props) {
    return (
        <Card
            title="Punches not counted"
            subtitle="Every punch is kept. Fix the cause, then check again."
            action={
                <Button size="sm" variant="outline" onClick={() => router.post(`${BASE}/punches/retry`, {}, keep)}>
                    Check again
                </Button>
            }
        >
            {problems.length === 0 ? (
                <p className="py-8 text-center text-sm text-gray-500">No problems.</p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="min-w-full divide-y divide-gray-200">
                        <thead>
                            <tr>
                                {['Time', 'Machine', 'Number', 'Reason'].map((label) => (
                                    <th key={label} className={th}>
                                        {label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-200">
                            {problems.map((row) => (
                                <tr key={row.id}>
                                    <td className={td}>{row.punched_at}</td>
                                    <td className={td}>{row.device}</td>
                                    <td className={`${td} font-mono`}>{row.pin}</td>
                                    <td className={td}>{row.note ?? row.status}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </Card>
    );
}

function SettingsTab({ server }: Props) {
    const form = useForm({
        adms_host: server.custom_host ?? '',
        adms_port: server.custom_port ? String(server.custom_port) : '',
        auto_mark_absent_after: server.absent_after || '10:00',
        staff_attendance_start_date: server.staff_start ?? '',
        auto_mark_absent: server.auto_absent,
        hidden_before: server.hidden_before ?? '',
    });

    return (
        <div className="space-y-4">
            <Card title="Server and absences">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(`${BASE}/server`, { preserveScroll: true });
                    }}
                    className="grid items-start gap-4 sm:grid-cols-2"
                >
                    <Field label="Server address" error={form.errors.adms_host} hint={`Empty uses this site: ${server.host}`}>
                        <input className={input} value={form.data.adms_host} onChange={(e) => form.setData('adms_host', e.target.value)} />
                    </Field>
                    <Field label="Port" error={form.errors.adms_port} hint="Empty uses this site's port.">
                        <input type="number" className={input} value={form.data.adms_port} onChange={(e) => form.setData('adms_port', e.target.value)} />
                    </Field>
                    <Field label="Mark absent after" error={form.errors.auto_mark_absent_after} hint="For teachers, staff and classes without a shift.">
                        <input type="time" className={input} value={form.data.auto_mark_absent_after} onChange={(e) => form.setData('auto_mark_absent_after', e.target.value)} required />
                    </Field>
                    <Field label="Teacher and staff start date" error={form.errors.staff_attendance_start_date} hint="Empty: teachers and staff are never marked absent automatically.">
                        <input type="date" className={input} value={form.data.staff_attendance_start_date} onChange={(e) => form.setData('staff_attendance_start_date', e.target.value)} />
                    </Field>
                    <Field
                        label="Hide student attendance before"
                        error={form.errors.hidden_before}
                        hint="Older records are kept but shown nowhere: reports, guardians, app and results. Empty shows everything."
                    >
                        <input type="date" className={input} value={form.data.hidden_before} onChange={(e) => form.setData('hidden_before', e.target.value)} />
                    </Field>
                    <Check label="Mark absent automatically" checked={form.data.auto_mark_absent} onChange={(v) => form.setData('auto_mark_absent', v)} />
                    <div className="flex justify-end">
                        <Button type="submit" size="sm" loading={form.processing}>
                            Save
                        </Button>
                    </div>
                </form>
            </Card>
        </div>
    );
}

function Alerts({ alerts, server }: Props) {
    const cronStopped = !server.last_run || Date.now() - new Date(server.last_run).getTime() > 15 * 60 * 1000;
    if (alerts.length === 0 && !cronStopped) return null;

    return (
        <div className="space-y-2" role="alert">
            {cronStopped && (
                <p className="rounded-lg bg-red-50 p-3 text-sm text-red-800">
                    The server's scheduler (cron) is not running, so absences, SMS and alerts are not processed.
                    {server.last_run && ` Last run: ${bdDateTimeLabel(server.last_run)}.`}
                </p>
            )}
            {alerts.map((alert) => (
                <div key={alert.id} className="flex items-start justify-between gap-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                    <span>
                        {alert.message} <span className="text-amber-700">({bdDateTimeLabel(alert.created_at)})</span>
                    </span>
                    <Button size="sm" variant="ghost" onClick={() => router.post(`${BASE}/alerts/${alert.id}/dismiss`, {}, keep)}>
                        Dismiss
                    </Button>
                </div>
            ))}
        </div>
    );
}

export default function Devices(props: Props) {
    const tabs = [
        ['machines', 'Machines'],
        ['times', 'Times & weekend'],
        ['classes', 'Shifts'],
        ['holidays', 'Holidays'],
        ['people', 'People'],
        ['sms', 'SMS'],
        ['problems', `Problems${props.problems.length ? ` (${props.problems.length})` : ''}`],
        ['settings', 'General'],
    ];
    const [tab, setTab] = useState(() => {
        const wanted = new URLSearchParams(window.location.search).get('tab');
        return tabs.some(([key]) => key === wanted) ? (wanted as string) : 'machines';
    });

    return (
        <AuthenticatedLayout>
            <Head title="Attendance Settings" />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-xl font-bold text-gray-900">Attendance Settings</h1>
                    <Button size="sm" variant="outline" onClick={() => router.reload()}>
                        Refresh
                    </Button>
                </div>
                <Alerts {...props} />
                <div className="flex gap-1 overflow-x-auto border-b border-gray-200" role="tablist">
                    {tabs.map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            role="tab"
                            aria-selected={tab === key}
                            onClick={() => setTab(key)}
                            className={`whitespace-nowrap border-b-2 px-4 py-2 text-sm font-medium ${
                                tab === key ? 'border-emerald-600 text-emerald-700' : 'border-transparent text-gray-600 hover:text-gray-900'
                            }`}
                        >
                            {label}
                        </button>
                    ))}
                </div>
                {tab === 'machines' && <Machines {...props} />}
                {tab === 'times' && <TimesTab rules={props.rules} />}
                {tab === 'holidays' && <HolidaysTab holidays={props.holidays} lists={props.holidayLists} />}
                {tab === 'sms' && <SmsTab sms={props.sms} />}
                {tab === 'classes' && <Classes {...props} />}
                {tab === 'people' && <People {...props} />}
                {tab === 'problems' && <Problems {...props} />}
                {tab === 'settings' && <SettingsTab {...props} />}
            </div>
        </AuthenticatedLayout>
    );
}
