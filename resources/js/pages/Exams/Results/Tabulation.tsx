import React, { useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import FormPageHeader from '@/Components/FormPageHeader';
import {
    Printer,
    FileSpreadsheet,
    Search,
    X,
    CheckCircle2,
    XCircle,
    Users,
    BookOpen,
} from 'lucide-react';

interface Exam {
    id: number;
    name: string;
}

interface Section {
    id: number;
    name: string;
}

interface SchoolClass {
    id: number;
    name: string;
    sections?: Section[];
}

interface Subject {
    id: number;
    name: string;
}

interface SubjectMark {
    subject_name: string;
    theory_marks: number | null;
    practical_marks: number | null;
    obtained_marks: number | null;
    full_marks: number;
    grade: string;
    grade_point: number | string;
    is_absent: boolean;
}

interface TabulationRow {
    student_id: number;
    roll_number: string | number;
    student_name: string;
    section_name: string;
    subject_marks: Record<string, SubjectMark>;
    total_marks: number | null;
    obtained_marks: number | null;
    percentage: number | null;
    gpa: number | null;
    grade: string | null;
    class_position: number | null;
    section_position: number | null;
    result_status: string | null;
}

interface TabulationData {
    exam: Exam;
    schoolClass: SchoolClass;
    subjects: Subject[];
    rows: TabulationRow[];
    section_id: number | null;
}

interface TabulationProps {
    exams: Exam[];
    classes: SchoolClass[];
    filters: {
        exam_id: string;
        class_id: string;
        section_id: string;
        sort_by?: 'rank' | 'roll';
    };
    tabulation: TabulationData | null;
}

export default function Tabulation({ exams, classes, filters, tabulation }: TabulationProps) {
    const [selectedExam, setSelectedExam] = useState(filters.exam_id || '');
    const [selectedClass, setSelectedClass] = useState(filters.class_id || '');
    const [selectedSection, setSelectedSection] = useState(filters.section_id || '');
    const [sortBy, setSortBy] = useState<'rank' | 'roll'>(filters.sort_by === 'roll' ? 'roll' : 'rank');
    const [searchTerm, setSearchTerm] = useState('');

    const currentClass = classes.find((c) => c.id.toString() === selectedClass);
    const sections = currentClass?.sections || [];

    const loadTabulation = (
        examVal = selectedExam,
        classVal = selectedClass,
        sectionVal = selectedSection,
        sortVal = sortBy
    ) => {
        if (!examVal || !classVal) return;
        router.get(
            '/results/tabulation',
            {
                exam_id: examVal,
                class_id: classVal,
                section_id: sectionVal || undefined,
                sort_by: sortVal,
            },
            { preserveState: true, replace: true }
        );
    };

    const handleFilterSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        loadTabulation();
    };

    const filteredRows = useMemo(() => {
        if (!tabulation) return [];
        const q = searchTerm.trim().toLowerCase();
        const base = q
            ? tabulation.rows.filter(
                  (r) =>
                      r.student_name.toLowerCase().includes(q) ||
                      String(r.roll_number || '').toLowerCase().includes(q)
              )
            : [...tabulation.rows];

        return base.sort((a, b) => {
            if (sortBy === 'rank') {
                const posA = a.class_position !== null && Number(a.class_position) > 0 ? Number(a.class_position) : null;
                const posB = b.class_position !== null && Number(b.class_position) > 0 ? Number(b.class_position) : null;

                if (posA !== null && posB !== null) {
                    if (posA !== posB) return posA - posB;
                } else if (posA !== null || posB !== null) {
                    return posA !== null ? -1 : 1;
                }
            }

            const rollA = Number.isFinite(Number(a.roll_number)) && String(a.roll_number).trim() !== ''
                ? Number(a.roll_number)
                : Number.MAX_SAFE_INTEGER;
            const rollB = Number.isFinite(Number(b.roll_number)) && String(b.roll_number).trim() !== ''
                ? Number(b.roll_number)
                : Number.MAX_SAFE_INTEGER;
            if (rollA !== rollB) return rollA - rollB;

            return a.student_id - b.student_id;
        });
    }, [tabulation, searchTerm, sortBy]);

    const passedCount = useMemo(
        () => (tabulation ? tabulation.rows.filter((r) => r.result_status === 'pass').length : 0),
        [tabulation]
    );
    const failedCount = useMemo(
        () => (tabulation ? tabulation.rows.filter((r) => r.result_status === 'fail').length : 0),
        [tabulation]
    );

    const printUrl = `/results/tabulation/print?exam_id=${selectedExam}&class_id=${selectedClass}&section_id=${selectedSection}&sort_by=${sortBy}`;

    return (
        <AuthenticatedLayout>
            <Head title="Tabulation Sheet" />

            <div className="space-y-4 pb-10">
                <FormPageHeader
                    badge="Exam Broadsheet"
                    title="Academic Tabulation Sheet"
                    subtitle="Subject-wise marks, grade points, GPA, and class merit ranking"
                    backUrl="/results"
                    backLabel="Results"
                    badgeIcon={<FileSpreadsheet className="w-3.5 h-3.5 text-emerald-600" />}
                    actionSlot={
                        tabulation && (
                            <a href={printUrl} target="_blank" rel="noopener noreferrer">
                                <Button
                                    size="sm"
                                    className="bg-emerald-600 hover:bg-emerald-700 text-white"
                                    icon={<Printer className="w-3.5 h-3.5" />}
                                >
                                    Print Tabulation Sheet
                                </Button>
                            </a>
                        )
                    }
                />

                {/* Filter Card */}
                <form
                    onSubmit={handleFilterSubmit}
                    className="bg-white rounded-xl border border-slate-200/80 p-3.5 shadow-xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end"
                >
                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 uppercase mb-1">
                            Examination <span className="text-rose-500">*</span>
                        </label>
                        <select
                            value={selectedExam}
                            onChange={(e) => {
                                const val = e.target.value;
                                setSelectedExam(val);
                                if (val && selectedClass) loadTabulation(val, selectedClass, selectedSection);
                            }}
                            className="w-full px-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                        >
                            <option value="">Select Examination</option>
                            {exams.map((ex) => (
                                <option key={ex.id} value={ex.id}>
                                    {ex.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 uppercase mb-1">
                            Class <span className="text-rose-500">*</span>
                        </label>
                        <select
                            value={selectedClass}
                            onChange={(e) => {
                                const val = e.target.value;
                                setSelectedClass(val);
                                setSelectedSection('');
                                if (selectedExam && val) loadTabulation(selectedExam, val, '');
                            }}
                            className="w-full px-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                        >
                            <option value="">Select Class</option>
                            {classes.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 uppercase mb-1">
                            Section (Optional)
                        </label>
                        <select
                            value={selectedSection}
                            disabled={!selectedClass || sections.length === 0}
                            onChange={(e) => {
                                const val = e.target.value;
                                setSelectedSection(val);
                                if (selectedExam && selectedClass) loadTabulation(selectedExam, selectedClass, val);
                            }}
                            className="w-full px-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 disabled:opacity-50"
                        >
                            <option value="">All Sections</option>
                            {sections.map((sec) => (
                                <option key={sec.id} value={sec.id}>
                                    {sec.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <Button
                            type="submit"
                            size="sm"
                            disabled={!selectedExam || !selectedClass}
                            className="w-full justify-center bg-slate-900 hover:bg-slate-800 text-white"
                        >
                            Load Tabulation Sheet
                        </Button>
                    </div>
                </form>

                {/* Tabulation Broadsheet */}
                {tabulation ? (
                    <div className="bg-white rounded-xl border border-slate-200/80 shadow-xs overflow-hidden">
                        {/* Sheet Header + Quick Search */}
                        <div className="p-3.5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <h2 className="text-sm font-bold text-slate-900">
                                    {tabulation.exam.name} — {tabulation.schoolClass.name}
                                </h2>
                                <div className="flex flex-wrap items-center gap-3 mt-1 text-xs text-slate-500">
                                    <span className="inline-flex items-center gap-1">
                                        <Users className="w-3.5 h-3.5 text-slate-400" />
                                        {tabulation.rows.length} Students
                                    </span>
                                    <span className="inline-flex items-center gap-1">
                                        <BookOpen className="w-3.5 h-3.5 text-slate-400" />
                                        {tabulation.subjects.length} Subjects
                                    </span>
                                    <span className="inline-flex items-center gap-1 text-emerald-700 font-semibold">
                                        <CheckCircle2 className="w-3.5 h-3.5" />
                                        Passed: {passedCount}
                                    </span>
                                    <span className="inline-flex items-center gap-1 text-rose-600 font-semibold">
                                        <XCircle className="w-3.5 h-3.5" />
                                        Failed: {failedCount}
                                    </span>
                                </div>
                            </div>

                            <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto">
                                <select
                                    value={sortBy}
                                    onChange={(e) => {
                                        const val = e.target.value === 'roll' ? 'roll' : 'rank';
                                        setSortBy(val);
                                    }}
                                    aria-label="Sort tabulation rows"
                                    className="px-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                                >
                                    <option value="rank">Sort: Rank (Default)</option>
                                    <option value="roll">Sort: Roll Number</option>
                                </select>

                                <div className="relative w-full sm:w-64">
                                    <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                    <input
                                        type="text"
                                        value={searchTerm}
                                        onChange={(e) => setSearchTerm(e.target.value)}
                                        placeholder="Filter student or roll..."
                                        className="w-full pl-8 pr-7 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                                    />
                                    {searchTerm && (
                                        <button
                                            type="button"
                                            onClick={() => setSearchTerm('')}
                                            className="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X className="w-3.5 h-3.5" />
                                        </button>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Horizontal Scroll Broadsheet */}
                        <div className="overflow-x-auto">
                            <table className="w-full text-xs text-left border-collapse">
                                <thead>
                                    <tr>
                                        <th rowSpan={2} className="px-3 py-2 border-r border-slate-200 text-center w-12">
                                            Roll
                                        </th>
                                        <th rowSpan={2} className="px-3 py-2 border-r border-slate-200 min-w-[150px]">
                                            Student Name
                                        </th>
                                        <th rowSpan={2} className="px-2 py-2 border-r border-slate-200 text-center w-14">
                                            Sec
                                        </th>
                                        {tabulation.subjects.map((sub) => (
                                            <th
                                                key={sub.id}
                                                colSpan={3}
                                                className="px-2 py-1.5 border-r border-slate-200 text-center"
                                            >
                                                {sub.name}
                                            </th>
                                        ))}
                                        <th rowSpan={2} className="px-2 py-2 border-r border-slate-200 text-center w-14">
                                            Full
                                        </th>
                                        <th rowSpan={2} className="px-2 py-2 border-r border-slate-200 text-center w-14">
                                            Obtd
                                        </th>
                                        <th rowSpan={2} className="px-2 py-2 border-r border-slate-200 text-center w-14">
                                            GPA
                                        </th>
                                        <th rowSpan={2} className="px-2 py-2 border-r border-slate-200 text-center w-12">
                                            Grade
                                        </th>
                                        <th rowSpan={2} className="px-2 py-2 border-r border-slate-200 text-center w-14">
                                            Rank
                                        </th>
                                        <th rowSpan={2} className="px-2 py-2 text-center w-16">
                                            Status
                                        </th>
                                    </tr>
                                    <tr>
                                        {tabulation.subjects.map((sub) => (
                                            <React.Fragment key={sub.id}>
                                                <th className="px-1.5 py-1 text-center border-r border-slate-200">
                                                    Mark
                                                </th>
                                                <th className="px-1.5 py-1 text-center border-r border-slate-200">
                                                    GP
                                                </th>
                                                <th className="px-1.5 py-1 text-center border-r border-slate-200">
                                                    Grd
                                                </th>
                                            </React.Fragment>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {filteredRows.length > 0 ? (
                                        filteredRows.map((row) => (
                                            <tr key={row.student_id} className="hover:bg-slate-50/80 transition-colors">
                                                <td className="px-3 py-2 text-center font-mono font-semibold text-slate-800 border-r border-slate-100">
                                                    {row.roll_number || '—'}
                                                </td>
                                                <td className="px-3 py-2 font-medium text-slate-900 border-r border-slate-100">
                                                    {row.student_name}
                                                </td>
                                                <td className="px-2 py-2 text-center text-slate-500 border-r border-slate-100">
                                                    {row.section_name || '—'}
                                                </td>
                                                {tabulation.subjects.map((sub) => {
                                                    const sm = row.subject_marks[sub.id];
                                                    return (
                                                        <React.Fragment key={sub.id}>
                                                            <td className="px-1.5 py-2 text-center font-mono border-r border-slate-100">
                                                                {sm?.is_absent ? (
                                                                    <span className="text-rose-600 font-bold">AB</span>
                                                                ) : (
                                                                    sm?.obtained_marks ?? '—'
                                                                )}
                                                            </td>
                                                            <td className="px-1.5 py-2 text-center font-mono border-r border-slate-100 text-slate-600">
                                                                {sm
                                                                    ? typeof sm.grade_point === 'number'
                                                                        ? sm.grade_point.toFixed(2)
                                                                        : sm.grade_point
                                                                    : '—'}
                                                            </td>
                                                            <td
                                                                className={`px-1.5 py-2 text-center font-semibold border-r border-slate-200 ${
                                                                    sm?.grade === 'F'
                                                                        ? 'text-rose-600'
                                                                        : 'text-slate-700'
                                                                }`}
                                                            >
                                                                {sm?.grade ?? '—'}
                                                            </td>
                                                        </React.Fragment>
                                                    );
                                                })}
                                                <td className="px-2 py-2 text-center font-mono text-slate-500 border-r border-slate-100">
                                                    {row.total_marks ?? '—'}
                                                </td>
                                                <td className="px-2 py-2 text-center font-mono font-bold text-slate-900 border-r border-slate-100">
                                                    {row.obtained_marks ?? '—'}
                                                </td>
                                                <td
                                                    className={`px-2 py-2 text-center font-mono font-bold border-r border-slate-100 ${
                                                        row.result_status === 'pass'
                                                            ? 'text-emerald-700'
                                                            : 'text-rose-600'
                                                    }`}
                                                >
                                                    {row.gpa !== null ? Number(row.gpa).toFixed(2) : '—'}
                                                </td>
                                                <td
                                                    className={`px-2 py-2 text-center font-bold border-r border-slate-100 ${
                                                        row.grade === 'F'
                                                            ? 'text-rose-600'
                                                            : 'text-emerald-700'
                                                    }`}
                                                >
                                                    {row.grade ?? '—'}
                                                </td>
                                                <td className="px-2 py-2 text-center border-r border-slate-100">
                                                    {row.class_position ? (
                                                        <span
                                                            className={`inline-flex items-center px-1.5 py-0.5 rounded-full text-[11px] font-bold border ${
                                                                row.class_position === 1
                                                                    ? 'bg-amber-50 text-amber-700 border-amber-300'
                                                                    : 'bg-slate-50 text-slate-700 border-slate-200'
                                                            }`}
                                                        >
                                                            #{row.class_position}
                                                        </span>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </td>
                                                <td className="px-2 py-2 text-center">
                                                    {row.result_status === 'pass' ? (
                                                        <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                            PASS
                                                        </span>
                                                    ) : row.result_status === 'fail' ? (
                                                        <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                                            FAIL
                                                        </span>
                                                    ) : (
                                                        <span className="text-slate-400">—</span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))
                                    ) : (
                                        <tr>
                                            <td
                                                colSpan={9 + tabulation.subjects.length * 3}
                                                className="px-6 py-12 text-center text-slate-500"
                                            >
                                                No results found for this exam and class. Generate results from the Results page first.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                ) : (
                    <div className="bg-white rounded-xl border-2 border-dashed border-slate-200 py-12 px-4 text-center">
                        <FileSpreadsheet className="h-10 w-10 text-slate-300 mx-auto mb-2.5" />
                        <h3 className="text-sm font-semibold text-slate-800">No Tabulation Sheet Loaded</h3>
                        <p className="text-xs text-slate-500 max-w-md mx-auto mt-1">
                            Select an Examination and Class above to view the full subject-wise tabulation broadsheet.
                        </p>
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
