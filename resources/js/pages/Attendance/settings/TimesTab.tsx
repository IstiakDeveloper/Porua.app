import Button from '@/Components/Button';
import Card from '@/Components/Card';
import { router, useForm } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Check, Field, input, keep, td, th } from './ui';

export type Rules = {
    teacher_in_time: string;
    teacher_late_time: string;
    teacher_out_time: string;
    student_in_time: string;
    student_late_time: string;
    weekend_days: string[];
    auto_mark_late: boolean;
    auto_mark_early_leave: boolean;
};
export type Holiday = { id: number; name: string; date: string; type: string; is_active: boolean };
export type HolidayList = { key: string; label: string; entries: { from: string; to: string; name: string; type: string; moon: boolean }[] };

const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

function TimeForm({ title, url, values, labels }: { title: string; url: string; values: Record<string, string>; labels: Record<string, string> }) {
    const form = useForm(values);
    return (
        <Card title={title} subtitle="Used by everyone without a shift.">
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(url, { preserveScroll: true });
                }}
                className="space-y-4"
            >
                <div className="grid gap-3 sm:grid-cols-3">
                    {Object.entries(labels).map(([key, label]) => (
                        <Field key={key} label={label} error={form.errors[key]}>
                            <input type="time" className={input} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} required />
                        </Field>
                    ))}
                </div>
                <Button type="submit" size="sm" loading={form.processing}>
                    Save
                </Button>
            </form>
        </Card>
    );
}

export default function TimesTab({ rules }: { rules: Rules }) {
    const weekend = useForm({ weekend_days: rules.weekend_days });
    const auto = useForm({ auto_mark_late: rules.auto_mark_late, auto_mark_early_leave: rules.auto_mark_early_leave });
    const picked = weekend.data.weekend_days;

    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <TimeForm
                title="Teacher times"
                url="/device-settings/teacher"
                values={{ teacher_in_time: rules.teacher_in_time, teacher_late_time: rules.teacher_late_time, teacher_out_time: rules.teacher_out_time }}
                labels={{ teacher_in_time: 'Start', teacher_late_time: 'Late after', teacher_out_time: 'End' }}
            />
            <TimeForm
                title="Student times"
                url="/device-settings/student"
                values={{ student_in_time: rules.student_in_time, student_late_time: rules.student_late_time }}
                labels={{ student_in_time: 'Start', student_late_time: 'Late from' }}
            />
            <Card title="Weekend" subtitle="For teachers and students. Other staff have their own.">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        weekend.put('/device-settings/weekend', { preserveScroll: true });
                    }}
                    className="space-y-4"
                >
                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        {days.map((day, index) => (
                            <Check
                                key={day}
                                label={day}
                                checked={picked.includes(String(index))}
                                onChange={(on) => weekend.setData('weekend_days', on ? [...picked, String(index)] : picked.filter((value) => value !== String(index)))}
                            />
                        ))}
                    </div>
                    {weekend.errors.weekend_days && <p className="text-xs text-red-600">{weekend.errors.weekend_days}</p>}
                    <Button type="submit" size="sm" loading={weekend.processing}>
                        Save
                    </Button>
                </form>
            </Card>
            <Card title="Automatic status">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        auto.put('/device-settings/automation', { preserveScroll: true });
                    }}
                    className="space-y-4"
                >
                    <Check label="Mark late" checked={auto.data.auto_mark_late} onChange={(on) => auto.setData('auto_mark_late', on)} />
                    <Check
                        label="Mark teachers and staff who leave more than 15 minutes early"
                        checked={auto.data.auto_mark_early_leave}
                        onChange={(on) => auto.setData('auto_mark_early_leave', on)}
                    />
                    <Button type="submit" size="sm" loading={auto.processing}>
                        Save
                    </Button>
                </form>
            </Card>
        </div>
    );
}

const datesOf = (from: string, to: string) =>
    Array.from({ length: Math.round((Date.parse(to) - Date.parse(from)) / 86400000) + 1 }, (_, i) => new Date(Date.parse(from) + i * 86400000).toISOString().slice(0, 10));

function ImportHolidays({ lists, holidays }: { lists: HolidayList[]; holidays: Holiday[] }) {
    const form = useForm({ list: '', starts: [] as string[] });
    const taken = new Set(holidays.map((row) => row.date));
    const missing = (row: { from: string; to: string }) => datesOf(row.from, row.to).filter((day) => !taken.has(day)).length;
    const list = lists.find((item) => item.key === form.data.list);
    const picked = form.data.starts;
    const total = (list?.entries ?? []).filter((row) => picked.includes(row.from)).reduce((sum, row) => sum + missing(row), 0);
    const choose = (key: string) =>
        form.setData({ list: key, starts: (lists.find((item) => item.key === key)?.entries ?? []).filter((row) => missing(row) > 0).map((row) => row.from) });

    return (
        <Card title="Add from the Bangladesh list" subtitle="Untick what your school does not follow. Holidays you already have are not changed.">
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/holidays/import', { preserveScroll: true, onSuccess: () => form.setData({ list: '', starts: [] }) });
                }}
                className="space-y-4"
            >
                <div className="max-w-md">
                    <Field label="List" error={form.errors.list ?? form.errors.starts}>
                        <select className={input} value={form.data.list} onChange={(e) => choose(e.target.value)}>
                            <option value="">Select</option>
                            {lists.map((item) => (
                                <option key={item.key} value={item.key}>
                                    {item.label}
                                </option>
                            ))}
                        </select>
                    </Field>
                </div>
                {list && (
                    <>
                        <div className="grid gap-2 sm:grid-cols-2">
                            {list.entries.map((row) => {
                                const range = row.from === row.to ? row.from : `${row.from} to ${row.to} (${datesOf(row.from, row.to).length} days)`;
                                return missing(row) === 0 ? (
                                    <p key={row.from} className="text-sm text-gray-500">
                                        {row.name}, {range}: already added
                                    </p>
                                ) : (
                                    <Check
                                        key={row.from}
                                        label={`${row.name}, ${range}${row.moon ? ' *' : ''}`}
                                        checked={picked.includes(row.from)}
                                        onChange={(on) => form.setData('starts', on ? [...picked, row.from] : picked.filter((day) => day !== row.from))}
                                    />
                                );
                            })}
                        </div>
                        <p className="text-xs text-gray-500">* Depends on the moon. Correct it below when the final date is announced. Day counts include weekends.</p>
                        <Button type="submit" size="sm" disabled={total === 0} loading={form.processing}>
                            Add {total} days
                        </Button>
                    </>
                )}
            </form>
        </Card>
    );
}

export function HolidaysTab({ holidays, lists }: { holidays: Holiday[]; lists: HolidayList[] }) {
    const empty = { name: '', date: '', type: 'school', is_active: true as boolean };
    const [id, setId] = useState<number | null>(null);
    const form = useForm(empty);
    const edit = (row: Holiday | null) => {
        setId(row?.id ?? null);
        form.setData(row ? { name: row.name, date: row.date, type: row.type, is_active: row.is_active } : empty);
    };
    const save = (e: FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => edit(null) };
        if (id) form.put(`/holidays/${id}`, options);
        else form.post('/holidays', options);
    };

    return (
        <div className="space-y-4">
            <ImportHolidays lists={lists} holidays={holidays} />
            <Card title="Holidays" subtitle="No student, teacher or staff member is marked absent on these days.">
                <form onSubmit={save} className="mb-4 grid items-start gap-3 sm:grid-cols-5">
                    <Field label="Name" error={form.errors.name}>
                        <input className={input} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                    </Field>
                    <Field label="Date" error={form.errors.date}>
                        <input type="date" className={input} value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} required />
                    </Field>
                    <Field label="Type" error={form.errors.type}>
                        <select className={input} value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                            <option value="school">School</option>
                            <option value="public">Public</option>
                            <option value="optional">Optional</option>
                        </select>
                    </Field>
                    <div className="sm:pt-8">
                        <Check label="Active" checked={form.data.is_active} onChange={(on) => form.setData('is_active', on)} />
                    </div>
                    <div className="flex gap-2 sm:pt-6">
                        <Button type="submit" size="sm" loading={form.processing}>
                            {id ? 'Save' : 'Add'}
                        </Button>
                        {id && (
                            <Button type="button" size="sm" variant="outline" onClick={() => edit(null)}>
                                Cancel
                            </Button>
                        )}
                    </div>
                </form>
                {holidays.length === 0 ? (
                    <p className="py-8 text-center text-sm text-gray-500">No holidays yet.</p>
                ) : (
                    <table className="min-w-full divide-y divide-gray-200">
                        <thead>
                            <tr>
                                {['Date', 'Name', 'Type', 'Status', ''].map((label) => (
                                    <th key={label} className={th}>
                                        {label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-200">
                            {holidays.map((row) => (
                                <tr key={row.id}>
                                    <td className={td}>{row.date}</td>
                                    <td className={td}>{row.name}</td>
                                    <td className={`${td} capitalize`}>{row.type}</td>
                                    <td className={td}>{row.is_active ? 'Active' : 'Off'}</td>
                                    <td className={`${td} text-right`}>
                                        <Button size="sm" variant="ghost" aria-label={`Edit ${row.name}`} onClick={() => edit(row)}>
                                            <Pencil className="h-4 w-4" />
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            aria-label={`Delete ${row.name}`}
                                            onClick={() => confirm(`Delete ${row.name}?`) && router.delete(`/holidays/${row.id}`, keep)}
                                        >
                                            <Trash2 className="h-4 w-4 text-red-600" />
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </Card>
        </div>
    );
}
