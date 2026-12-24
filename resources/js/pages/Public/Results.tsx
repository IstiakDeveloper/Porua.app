import React, { FormEvent, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
    Search,
    GraduationCap,
    Printer,
    CheckCircle2,
    XCircle,
    ChevronDown,
    ChevronUp,
    RotateCcw,
    ArrowLeft,
    FileSearch,
    Award,
} from 'lucide-react';
import { useInstitute } from '@/hooks/useInstitute';
import { calendarParts } from '@/utils/datetime';

interface MarkRow {
    id: number;
    subject_name: string;
    total_marks: number;
    obtained_marks: number;
    grade: string;
    grade_point: number;
    is_absent: boolean;
}

interface PublicResultItem {
    id: number;
    student_name: string;
    admission_number: string | null;
    student_code: string | null;
    roll_number: string | null;
    class_name: string | null;
    section_name: string | null;
    exam_name: string | null;
    academic_year: string | null;
    total_marks: number;
    obtained_marks: number;
    percentage: number;
    gpa: number;
    grade: string;
    class_position: number | null;
    section_position: number | null;
    result_status: string;
    remarks: string | null;
    marks: MarkRow[];
}

interface ExamOption {
    id: number;
    name: string;
    academic_year?: string | null;
}

interface ClassOption {
    id: number;
    name: string;
}

interface Props {
    results: PublicResultItem[];
    exams: ExamOption[];
    classes: ClassOption[];
    filters: {
        q: string;
        exam_id: string;
        class_id: string;
    };
}

export default function Results({ results, exams, classes, filters }: Props) {
    const institute = useInstitute();
    const [q, setQ] = useState(filters.q || '');
    const [examId, setExamId] = useState(filters.exam_id || '');
    const [classId, setClassId] = useState(filters.class_id || '');
    const [expandedIds, setExpandedIds] = useState<Record<number, boolean>>(() => {
        if (results.length === 1) {
            return { [results[0].id]: true };
        }
        return {};
    });

    const hasSearched = (filters.q || '').trim() !== '';

    const handleSearch = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            '/check-result',
            {
                q: q.trim(),
                exam_id: examId || undefined,
                class_id: classId || undefined,
            },
            {
                preserveState: false,
            }
        );
    };

    const handleReset = () => {
        setQ('');
        setExamId('');
        setClassId('');
        router.get('/check-result');
    };

    const toggleExpand = (id: number) => {
        setExpandedIds((prev) => ({ ...prev, [id]: !prev[id] }));
    };

    return (
        <div className="min-h-screen bg-slate-50 flex flex-col justify-between px-4 py-8 sm:py-12 relative overflow-hidden selection:bg-emerald-500 selection:text-white">
            <Head title={`Exam Results - ${institute.name}`} />

            <div className="absolute inset-0 bg-[radial-gradient(#cbd5e1_1px,transparent_1px)] [background-size:24px_24px] opacity-60 pointer-events-none" />
            <div className="absolute top-0 left-1/2 -translate-x-1/2 w-[640px] h-[320px] bg-emerald-100/40 rounded-full blur-3xl pointer-events-none" />

            <div className="w-full max-w-4xl mx-auto relative z-10">
                {/* Top Navigation */}
                <div className="flex items-center justify-between mb-6">
                    <Link
                        href="/login"
                        className="inline-flex items-center gap-1.5 text-xs sm:text-sm font-medium text-slate-600 hover:text-emerald-700 transition-colors"
                    >
                        <ArrowLeft className="w-4 h-4" />
                        <span>Back to Login</span>
                    </Link>
                    <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-semibold">
                        <GraduationCap className="w-3.5 h-3.5" />
                        Public Result Portal
                    </span>
                </div>

                {/* Institute Header */}
                <div className="text-center mb-7">
                    <div className="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-white p-2 shadow-md shadow-emerald-600/10 mb-3 ring-4 ring-emerald-50 border border-slate-100 overflow-hidden">
                        <img
                            src={institute.logo_url || '/logo.png'}
                            alt={institute.name}
                            className="w-full h-full object-contain"
                        />
                    </div>
                    <h1 className="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">
                        {institute.name}
                    </h1>
                    <p className="mt-1 text-sm text-slate-500">
                        Search published exam results by Student Roll, Name, or Admission ID
                    </p>
                </div>

                {/* Search Card */}
                <div className="bg-white rounded-2xl shadow-xl shadow-slate-200/60 border border-slate-100 p-5 sm:p-7 mb-6">
                    <form onSubmit={handleSearch} className="space-y-4">
                        <div className="grid grid-cols-1 md:grid-cols-12 gap-3">
                            <div className="md:col-span-6">
                                <label
                                    htmlFor="result-search"
                                    className="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5"
                                >
                                    Roll / Name / Admission ID <span className="text-red-500">*</span>
                                </label>
                                <div className="relative">
                                    <div className="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                        <Search className="w-4 h-4" />
                                    </div>
                                    <input
                                        id="result-search"
                                        type="text"
                                        value={q}
                                        onChange={(e) => setQ(e.target.value)}
                                        placeholder="e.g. 260001, Roll 5, or Student Name"
                                        required
                                        className="block w-full pl-10 pr-3 py-2.5 text-sm text-slate-900 bg-slate-50/60 border border-slate-200 rounded-xl placeholder:text-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                    />
                                </div>
                            </div>

                            <div className="md:col-span-3">
                                <label
                                    htmlFor="exam-filter"
                                    className="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5"
                                >
                                    Exam (Optional)
                                </label>
                                <select
                                    id="exam-filter"
                                    value={examId}
                                    onChange={(e) => setExamId(e.target.value)}
                                    className="block w-full px-3 py-2.5 text-sm text-slate-900 bg-slate-50/60 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                >
                                    <option value="">All Published Exams</option>
                                    {exams.map((exam) => (
                                        <option key={exam.id} value={exam.id}>
                                            {exam.name}
                                            {exam.academic_year ? ` (${exam.academic_year})` : ''}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="md:col-span-3">
                                <label
                                    htmlFor="class-filter"
                                    className="block text-xs font-semibold uppercase tracking-wider text-slate-600 mb-1.5"
                                >
                                    Class (Optional)
                                </label>
                                <select
                                    id="class-filter"
                                    value={classId}
                                    onChange={(e) => setClassId(e.target.value)}
                                    className="block w-full px-3 py-2.5 text-sm text-slate-900 bg-slate-50/60 border border-slate-200 rounded-xl focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                >
                                    <option value="">All Classes</option>
                                    {classes.map((cls) => (
                                        <option key={cls.id} value={cls.id}>
                                            {cls.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-end gap-2.5 pt-1">
                            {(hasSearched || examId || classId) && (
                                <button
                                    type="button"
                                    onClick={handleReset}
                                    className="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 transition-colors cursor-pointer"
                                >
                                    <RotateCcw className="w-4 h-4" />
                                    Reset
                                </button>
                            )}
                            <button
                                type="submit"
                                className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold text-white bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 shadow-sm hover:shadow transition-all cursor-pointer"
                            >
                                <Search className="w-4 h-4" />
                                Search Result
                            </button>
                        </div>
                    </form>
                </div>

                {/* Search Results */}
                {!hasSearched ? (
                    <div className="bg-white/80 rounded-2xl border border-slate-200/80 p-8 text-center">
                        <FileSearch className="w-10 h-10 text-emerald-600 mx-auto mb-3 opacity-80" />
                        <h2 className="text-base font-semibold text-slate-800">
                            Enter Roll, Student Name, or Admission ID
                        </h2>
                        <p className="text-sm text-slate-500 mt-1 max-w-md mx-auto">
                            Only published exam results are shown here. If multiple students share a roll number, select a Class to narrow down.
                        </p>
                    </div>
                ) : results.length === 0 ? (
                    <div className="bg-white rounded-2xl border border-slate-200 p-8 text-center">
                        <XCircle className="w-10 h-10 text-slate-400 mx-auto mb-3" />
                        <h2 className="text-base font-semibold text-slate-800">
                            No published results found
                        </h2>
                        <p className="text-sm text-slate-500 mt-1">
                            No published result matched "{filters.q}". Please check the Roll, Name, or Admission ID and try again.
                        </p>
                    </div>
                ) : (
                    <div className="space-y-4">
                        <div className="flex items-center justify-between text-xs font-medium text-slate-500 px-1">
                            <span>
                                Showing {results.length} published result{results.length > 1 ? 's' : ''}
                            </span>
                        </div>

                        {results.map((item) => {
                            const isPassed = (item.result_status || '').toLowerCase() === 'pass';
                            const isExpanded = !!expandedIds[item.id];

                            return (
                                <div
                                    key={item.id}
                                    className="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden"
                                >
                                    <div className="p-5 sm:p-6">
                                        <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h3 className="text-lg font-bold text-slate-900">
                                                        {item.student_name}
                                                    </h3>
                                                    <span
                                                        className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold ${
                                                            isPassed
                                                                ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                                                                : 'bg-red-50 text-red-700 border border-red-200'
                                                        }`}
                                                    >
                                                        {isPassed ? (
                                                            <CheckCircle2 className="w-3.5 h-3.5" />
                                                        ) : (
                                                            <XCircle className="w-3.5 h-3.5" />
                                                        )}
                                                        {isPassed ? 'PASSED' : 'FAILED'}
                                                    </span>
                                                </div>

                                                <div className="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs sm:text-sm text-slate-600">
                                                    {item.admission_number && (
                                                        <span>
                                                            Admission ID:{' '}
                                                            <strong className="text-slate-800">{item.admission_number}</strong>
                                                        </span>
                                                    )}
                                                    {item.roll_number && (
                                                        <span>
                                                            Roll: <strong className="text-slate-800">{item.roll_number}</strong>
                                                        </span>
                                                    )}
                                                    {item.class_name && (
                                                        <span>
                                                            Class: <strong className="text-slate-800">{item.class_name}</strong>
                                                            {item.section_name ? ` (${item.section_name})` : ''}
                                                        </span>
                                                    )}
                                                </div>

                                                <div className="mt-1 text-xs text-slate-500 flex items-center gap-1.5">
                                                    <Award className="w-3.5 h-3.5 text-emerald-600" />
                                                    <span>
                                                        {item.exam_name}
                                                        {item.academic_year ? ` • ${item.academic_year}` : ''}
                                                    </span>
                                                </div>
                                            </div>

                                            <div className="flex flex-wrap items-center gap-2 shrink-0">
                                                <button
                                                    type="button"
                                                    onClick={() => toggleExpand(item.id)}
                                                    className="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors cursor-pointer"
                                                >
                                                    {isExpanded ? (
                                                        <>
                                                            <ChevronUp className="w-4 h-4" />
                                                            Hide Subjects
                                                        </>
                                                    ) : (
                                                        <>
                                                            <ChevronDown className="w-4 h-4" />
                                                            View Subjects
                                                        </>
                                                    )}
                                                </button>
                                                <a
                                                    href={`/check-result/${item.id}/marksheet`}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 transition-colors shadow-xs"
                                                >
                                                    <Printer className="w-3.5 h-3.5" />
                                                    Print Marksheet
                                                </a>
                                            </div>
                                        </div>

                                        {/* Summary Metrics */}
                                        <div className="grid grid-cols-2 sm:grid-cols-5 gap-3 mt-5 pt-4 border-t border-slate-100">
                                            <div className="bg-slate-50 rounded-xl p-3">
                                                <div className="text-[11px] font-medium text-slate-500 uppercase">Marks</div>
                                                <div className="text-sm font-bold text-slate-900 mt-0.5">
                                                    {item.obtained_marks} / {item.total_marks}
                                                </div>
                                            </div>
                                            <div className="bg-slate-50 rounded-xl p-3">
                                                <div className="text-[11px] font-medium text-slate-500 uppercase">Percentage</div>
                                                <div className="text-sm font-bold text-slate-900 mt-0.5">
                                                    {item.percentage.toFixed(2)}%
                                                </div>
                                            </div>
                                            <div className="bg-slate-50 rounded-xl p-3">
                                                <div className="text-[11px] font-medium text-slate-500 uppercase">GPA</div>
                                                <div className="text-sm font-bold text-slate-900 mt-0.5">
                                                    {item.gpa.toFixed(2)}
                                                </div>
                                            </div>
                                            <div className="bg-slate-50 rounded-xl p-3">
                                                <div className="text-[11px] font-medium text-slate-500 uppercase">Grade</div>
                                                <div className="text-sm font-bold text-slate-900 mt-0.5">{item.grade}</div>
                                            </div>
                                            <div className="bg-slate-50 rounded-xl p-3 col-span-2 sm:col-span-1">
                                                <div className="text-[11px] font-medium text-slate-500 uppercase">Position</div>
                                                <div className="text-sm font-bold text-slate-900 mt-0.5">
                                                    {item.class_position ? `Class #${item.class_position}` : '—'}
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Expandable Subject Marks */}
                                    {isExpanded && (
                                        <div className="border-t border-slate-100 bg-slate-50/70 px-5 sm:px-6 py-4">
                                            {item.marks.length === 0 ? (
                                                <p className="text-xs text-slate-500">No subject-wise marks recorded.</p>
                                            ) : (
                                                <div className="overflow-x-auto">
                                                    <table className="w-full text-left border-collapse text-xs sm:text-sm">
                                                        <thead>
                                                            <tr className="border-b border-slate-200 text-slate-500 text-xs uppercase">
                                                                <th className="py-2 pr-4 font-semibold">Subject</th>
                                                                <th className="py-2 px-3 font-semibold text-center">Full Marks</th>
                                                                <th className="py-2 px-3 font-semibold text-center">Obtained</th>
                                                                <th className="py-2 px-3 font-semibold text-center">Grade</th>
                                                                <th className="py-2 pl-3 font-semibold text-center">GPA</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody className="divide-y divide-slate-200/70">
                                                            {item.marks.map((mark) => (
                                                                <tr key={mark.id}>
                                                                    <td className="py-2 pr-4 font-medium text-slate-800">
                                                                        {mark.subject_name}
                                                                    </td>
                                                                    <td className="py-2 px-3 text-center text-slate-600">
                                                                        {mark.total_marks}
                                                                    </td>
                                                                    <td className="py-2 px-3 text-center font-semibold text-slate-900">
                                                                        {mark.is_absent ? (
                                                                            <span className="text-red-600 font-semibold">Absent</span>
                                                                        ) : (
                                                                            mark.obtained_marks
                                                                        )}
                                                                    </td>
                                                                    <td className="py-2 px-3 text-center font-semibold text-slate-800">
                                                                        {mark.grade || '—'}
                                                                    </td>
                                                                    <td className="py-2 pl-3 text-center text-slate-700">
                                                                        {mark.grade_point.toFixed(2)}
                                                                    </td>
                                                                </tr>
                                                            ))}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            )}
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                )}
            </div>

            {/* Footer */}
            <div className="mt-10 text-center text-xs text-slate-400 relative z-10">
                <p>
                    © {calendarParts().year} {institute.name}. All rights reserved.
                </p>
            </div>
        </div>
    );
}
