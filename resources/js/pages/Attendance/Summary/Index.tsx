import Button from '@/Components/Button';
import Card from '@/Components/Card';
import IndexPagination from '@/Components/IndexPagination';
import TeacherAttendanceNav from '@/Components/TeacherAttendanceNav';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

type Summary = {
    id: number;
    month: number;
    year: number;
    total_days: number;
    present_days: number;
    late_days: number;
    absent_days: number;
    leave_days: number;
    half_days: number;
    attendance_percentage: string;
    student: { full_name?: string; first_name: string; last_name: string; admission_number: string; school_class: { name: string } | null } | null;
};
type Props = {
    summaries: any;
    filters: Partial<Record<'class_id' | 'academic_year_id' | 'month' | 'year', string>>;
    classes: { id: number; name: string }[];
    academicYears: { id: number; name: string; is_current: boolean }[];
};

const input = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm';
const months = Array.from({ length: 12 }, (_, i) => new Date(2000, i, 1).toLocaleString('en', { month: 'long' }));

export default function Index({ summaries, filters, classes, academicYears }: Props) {
    const now = new Date();
    const form = useForm({
        class_id: filters.class_id ?? '',
        academic_year_id: filters.academic_year_id ?? String(academicYears.find((year) => year.is_current)?.id ?? ''),
        month: filters.month ?? String(now.getMonth() + 1),
        year: filters.year ?? String(now.getFullYear()),
    });
    const generate = (e: FormEvent) => {
        e.preventDefault();
        form.post('/attendance-summary/generate', { preserveScroll: true });
    };
    const rows: Summary[] = summaries.data;

    return (
        <AuthenticatedLayout>
            <Head title="Attendance Summary" />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-bold text-gray-900">Attendance Summary</h1>
                    <TeacherAttendanceNav current="summary" reportType="student" />
                </div>
                <Card>
                    <form onSubmit={generate} className="grid items-end gap-3 sm:grid-cols-3 lg:grid-cols-6">
                        <select className={input} aria-label="Class" value={form.data.class_id} onChange={(e) => form.setData('class_id', e.target.value)} required>
                            <option value="">Select class</option>
                            {classes.map((row) => (
                                <option key={row.id} value={row.id}>
                                    {row.name}
                                </option>
                            ))}
                        </select>
                        <select className={input} aria-label="Session" value={form.data.academic_year_id} onChange={(e) => form.setData('academic_year_id', e.target.value)} required>
                            {academicYears.map((row) => (
                                <option key={row.id} value={row.id}>
                                    {row.name}
                                </option>
                            ))}
                        </select>
                        <select className={input} aria-label="Month" value={form.data.month} onChange={(e) => form.setData('month', e.target.value)}>
                            {months.map((name, index) => (
                                <option key={name} value={index + 1}>
                                    {name}
                                </option>
                            ))}
                        </select>
                        <input type="number" className={input} aria-label="Year" value={form.data.year} onChange={(e) => form.setData('year', e.target.value)} required />
                        <Button type="button" size="sm" variant="outline" onClick={() => router.get('/attendance-summary', form.data, { preserveState: true })}>
                            Show
                        </Button>
                        <Button type="submit" size="sm" loading={form.processing}>
                            Generate
                        </Button>
                    </form>
                </Card>
                <Card>
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-gray-200 text-sm">
                            <thead>
                                <tr>
                                    {['Student', 'ID', 'Month', 'Days', 'Present', 'Late', 'Half day', 'Leave', 'Absent', '%'].map((label) => (
                                        <th key={label} className="px-3 py-2 text-left text-xs font-semibold uppercase text-gray-500">
                                            {label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200">
                                {rows.map((row) => (
                                    <tr key={row.id}>
                                        <td className="px-3 py-2">{row.student ? row.student.full_name || `${row.student.first_name} ${row.student.last_name}` : '-'}</td>
                                        <td className="px-3 py-2">{row.student?.admission_number}</td>
                                        <td className="px-3 py-2">
                                            {months[row.month - 1]} {row.year}
                                        </td>
                                        <td className="px-3 py-2">{row.total_days}</td>
                                        <td className="px-3 py-2">{row.present_days}</td>
                                        <td className="px-3 py-2">{row.late_days}</td>
                                        <td className="px-3 py-2">{row.half_days}</td>
                                        <td className="px-3 py-2">{row.leave_days}</td>
                                        <td className="px-3 py-2">{row.absent_days}</td>
                                        <td className="px-3 py-2 font-semibold">{row.attendance_percentage}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {rows.length === 0 && <p className="py-8 text-center text-gray-500">Nothing generated for this selection.</p>}
                    </div>
                    <IndexPagination links={summaries.links} from={summaries.from} to={summaries.to} total={summaries.total} lastPage={summaries.last_page} />
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
