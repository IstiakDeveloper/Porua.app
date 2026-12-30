import Card from '@/Components/Card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, usePoll } from '@inertiajs/react';

type Option = { id: number; name: string };
type Person = {
    type: string;
    id: number;
    pin: string;
    name: string;
    class: string | null;
    status: string;
    in_time: string | null;
    out_time: string | null;
    machines: string[];
};
type Filters = { date: string } & Partial<Record<'shift_id' | 'class_id' | 'type' | 'status', string>>;
type Props = {
    people: Person[];
    stats: Record<string, number>;
    total: number;
    filters: Filters;
    alerts: { id: number; message: string }[];
    shifts: Option[];
    classes: Option[];
    devices: { name: string; online: boolean }[];
};

const input = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm';
const labels: Record<string, string> = {
    present: 'Present',
    late: 'Late',
    absent: 'Absent',
    waiting: 'Not yet',
    leave: 'Leave',
    half_day: 'Half day',
    early_leave: 'Left early',
    weekend: 'Weekend',
    holiday: 'Holiday',
};
const colors: Record<string, string> = {
    present: 'bg-emerald-100 text-emerald-800',
    late: 'bg-amber-100 text-amber-800',
    absent: 'bg-red-100 text-red-700',
};

export default function Live({ people, stats, total, filters, alerts, shifts, classes, devices }: Props) {
    usePoll(20000);
    const set = (key: string, value: string) =>
        router.get('/attendance-live', Object.fromEntries(Object.entries({ ...filters, [key]: value }).filter(([, v]) => v)), { preserveState: true, preserveScroll: true, replace: true });
    const select = (key: keyof Filters, label: string, options: { value: string | number; label: string }[]) => (
        <select className={input} aria-label={label} value={filters[key] ?? ''} onChange={(e) => set(key, e.target.value)}>
            <option value="">{label}</option>
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    );
    const named = (rows: Option[]) => rows.map((row) => ({ value: row.id, label: row.name }));
    const shown = ['present', 'late', 'absent', 'waiting', ...Object.keys(stats).filter((key) => !['present', 'late', 'absent', 'waiting'].includes(key))];

    return (
        <AuthenticatedLayout>
            <Head title="Live Attendance" />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-xl font-bold text-gray-900">Live Attendance</h1>
                    <div className="flex flex-wrap gap-2 text-xs">
                        {devices.map((device) => (
                            <span key={device.name} className={`rounded-full px-2.5 py-1 font-semibold ${device.online ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'}`}>
                                {device.name}: {device.online ? 'online' : 'offline'}
                            </span>
                        ))}
                    </div>
                </div>
                {alerts.map((alert) => (
                    <p key={alert.id} className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900" role="alert">
                        {alert.message}
                    </p>
                ))}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                    <button type="button" onClick={() => set('status', '')} className="rounded-lg border border-gray-200 bg-white p-3 text-left">
                        <div className="text-xs text-gray-500">Total</div>
                        <div className="text-2xl font-bold">{total}</div>
                    </button>
                    {shown.map((key) => (
                        <button
                            key={key}
                            type="button"
                            onClick={() => set('status', filters.status === key ? '' : key)}
                            className={`rounded-lg border border-gray-200 bg-white p-3 text-left ${filters.status === key ? 'ring-2 ring-emerald-500' : ''}`}
                        >
                            <div className="text-xs text-gray-500">{labels[key] ?? key}</div>
                            <div className="text-2xl font-bold">{stats[key] ?? 0}</div>
                        </button>
                    ))}
                </div>
                <Card>
                    <div className="mb-4 grid gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        <input type="date" aria-label="Date" className={input} value={filters.date} onChange={(e) => e.target.value && set('date', e.target.value)} />
                        {select('type', 'Everyone', [
                            { value: 'student', label: 'Students' },
                            { value: 'teacher', label: 'Teachers' },
                            { value: 'staff', label: 'Other staff' },
                        ])}
                        {select('shift_id', 'All shifts', named(shifts))}
                        {select('class_id', 'All classes', named(classes))}
                    </div>
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-gray-200 text-sm">
                            <thead>
                                <tr>
                                    {['Name', 'No.', 'Class', 'Status', 'In', 'Out', 'Machine'].map((label) => (
                                        <th key={label} className="px-3 py-2 text-left text-xs font-semibold uppercase text-gray-500">
                                            {label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200">
                                {people.map((person) => (
                                    <tr key={`${person.type}-${person.id}`}>
                                        <td className="px-3 py-2 font-medium text-gray-900">{person.name}</td>
                                        <td className="px-3 py-2 font-mono">{person.pin}</td>
                                        <td className="px-3 py-2">{person.class ?? (person.type === 'teacher' ? 'Teacher' : 'Staff')}</td>
                                        <td className="px-3 py-2">
                                            <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${colors[person.status] ?? 'bg-gray-100 text-gray-700'}`}>{labels[person.status] ?? person.status}</span>
                                        </td>
                                        <td className="px-3 py-2">{person.in_time ?? '-'}</td>
                                        <td className="px-3 py-2">{person.out_time ?? '-'}</td>
                                        <td className="px-3 py-2">{person.machines.join(', ') || '-'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {people.length === 0 && <p className="py-8 text-center text-gray-500">No one matches these filters.</p>}
                    </div>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
