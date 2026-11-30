import React, { FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import FormPageHeader from '@/Components/FormPageHeader';
import {
    Save,
    PenLine,
    Users,
    Search,
    CheckCircle2,
    RotateCcw,
    AlertCircle,
    Check,
    X,
} from 'lucide-react';
import { Exam, SchoolClass, Subject } from '@/types/exam';

interface SectionItem {
    id: number;
    name: string;
    class_id: number;
}

interface StudentRow {
    id: number;
    admission_number: string;
    roll_number: string | null;
    first_name: string;
    last_name: string;
    full_name?: string;
    section?: { id: number; name: string } | null;
    user?: { name: string } | null;
    marks?: Array<{
        id: number;
        theory_marks?: number | null;
        practical_marks?: number | null;
        obtained_marks?: number | null;
        total_marks?: number | null;
        is_absent?: boolean;
        grade?: string | null;
        remarks?: string | null;
    }>;
}

interface CreateProps {
    exams: Exam[];
    classes: SchoolClass[];
    sections?: SectionItem[];
    subjects: Subject[];
    preselected?: {
        exam_id?: string | null;
        class_id?: string | null;
        subject_id?: string | null;
    };
}

interface StudentMark {
    student_id: number;
    theory_marks: string;
    practical_marks: string;
    total_marks: string;
    is_absent: boolean;
    grade: string;
    remarks: string;
    saved?: boolean;
}

function calculateGrade(obtained: number, fullMarks: number): string {
    const pct = fullMarks > 0 ? (obtained / fullMarks) * 100 : 0;
    if (pct >= 80) return 'A+';
    if (pct >= 70) return 'A';
    if (pct >= 60) return 'A-';
    if (pct >= 50) return 'B';
    if (pct >= 40) return 'C';
    if (pct >= 33) return 'D';
    return 'F';
}

function gradeBadgeClass(grade: string): string {
    switch (grade) {
        case 'A+':
            return 'bg-emerald-100 text-emerald-800 border-emerald-200 font-bold';
        case 'A':
            return 'bg-teal-100 text-teal-800 border-teal-200 font-semibold';
        case 'A-':
            return 'bg-cyan-100 text-cyan-800 border-cyan-200';
        case 'B':
            return 'bg-blue-100 text-blue-800 border-blue-200';
        case 'C':
            return 'bg-amber-100 text-amber-800 border-amber-200';
        case 'D':
            return 'bg-orange-100 text-orange-800 border-orange-200';
        case 'AB':
            return 'bg-slate-200 text-slate-700 border-slate-300 font-semibold';
        case 'F':
            return 'bg-rose-100 text-rose-800 border-rose-200 font-bold';
        default:
            return 'bg-slate-100 text-slate-500 border-slate-200';
    }
}

export default function Create({
    exams,
    classes,
    sections = [],
    subjects,
    preselected,
}: CreateProps) {
    const initialExamId =
        preselected?.exam_id && exams.some((e) => e.id.toString() === String(preselected.exam_id))
            ? String(preselected.exam_id)
            : exams[0]?.id?.toString() || '';
    const initialClassId =
        preselected?.class_id && classes.some((c) => c.id.toString() === String(preselected.class_id))
            ? String(preselected.class_id)
            : classes[0]?.id?.toString() || '';
    const initialSubjectId =
        preselected?.subject_id && subjects.some((s) => s.id.toString() === String(preselected.subject_id))
            ? String(preselected.subject_id)
            : subjects[0]?.id?.toString() || '';

    const [examId, setExamId] = useState(initialExamId);
    const [classId, setClassId] = useState(initialClassId);
    const [sectionId, setSectionId] = useState('');
    const [subjectId, setSubjectId] = useState(initialSubjectId);

    const [students, setStudents] = useState<StudentRow[]>([]);
    const [marksByStudent, setMarksByStudent] = useState<Record<number, StudentMark>>({});
    const [searchTerm, setSearchTerm] = useState('');
    const [entryFilter, setEntryFilter] = useState<'all' | 'pending' | 'entered'>('all');

    const [isLoading, setIsLoading] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [savingStudentId, setSavingStudentId] = useState<number | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [toastMsg, setToastMsg] = useState<string | null>(null);

    const inputRefs = useRef<Record<number, HTMLInputElement | null>>({});

    const selectedSubject = useMemo(
        () => subjects.find((s) => s.id.toString() === subjectId),
        [subjects, subjectId]
    );
    const subjectFullMarks = Number((selectedSubject as any)?.total_marks ?? 100) || 100;
    const isTheoryOnly = (selectedSubject as any)?.type === 'theory';

    const availableSections = useMemo(
        () => sections.filter((s) => s.class_id.toString() === classId),
        [sections, classId]
    );

    useEffect(() => {
        if (!examId || !classId || !subjectId) {
            setStudents([]);
            return;
        }

        let cancelled = false;
        const load = async () => {
            setIsLoading(true);
            setErrors({});
            try {
                const params = new URLSearchParams({
                    exam_id: examId,
                    class_id: classId,
                    subject_id: subjectId,
                });
                if (sectionId) params.set('section_id', sectionId);

                const res = await fetch(`/marks/students?${params.toString()}`);
                const data: StudentRow[] = await res.json();
                if (cancelled) return;

                setStudents(data);
                const nextMap: Record<number, StudentMark> = {};
                data.forEach((student) => {
                    const existing = student.marks?.[0];
                    const isAbsent = Boolean(existing?.is_absent);
                    const obtained = existing?.obtained_marks;
                    const theory = existing?.theory_marks != null ? String(existing.theory_marks) : '';
                    const practical = existing?.practical_marks != null ? String(existing.practical_marks) : '';
                    const total =
                        isAbsent
                            ? '0'
                            : obtained != null
                              ? String(obtained)
                              : theory || practical
                                ? String((parseFloat(theory) || 0) + (parseFloat(practical) || 0))
                                : '';
                    const grade = isAbsent
                        ? 'AB'
                        : existing?.grade || (total !== '' ? calculateGrade(parseFloat(total) || 0, subjectFullMarks) : '');

                    nextMap[student.id] = {
                        student_id: student.id,
                        theory_marks: isAbsent ? '' : theory,
                        practical_marks: isAbsent ? '' : practical,
                        total_marks: total,
                        is_absent: isAbsent,
                        grade,
                        remarks: existing?.remarks || '',
                        saved: Boolean(existing),
                    };
                });
                setMarksByStudent(nextMap);
            } catch (err) {
                console.error('Failed to fetch students', err);
            } finally {
                if (!cancelled) setIsLoading(false);
            }
        };

        load();
        return () => {
            cancelled = true;
        };
    }, [examId, classId, sectionId, subjectId, subjectFullMarks]);

    const updateStudentMark = (studentId: number, patch: Partial<StudentMark>) => {
        setMarksByStudent((prev) => {
            const current = prev[studentId] || {
                student_id: studentId,
                theory_marks: '',
                practical_marks: '',
                total_marks: '',
                is_absent: false,
                grade: '',
                remarks: '',
            };
            const updated: StudentMark = { ...current, ...patch, saved: false };

            if (updated.is_absent) {
                updated.theory_marks = '';
                updated.practical_marks = '';
                updated.total_marks = '0';
                updated.grade = 'AB';
            } else if ('theory_marks' in patch || 'practical_marks' in patch) {
                const t = updated.theory_marks !== '' ? parseFloat(updated.theory_marks) || 0 : null;
                const p = updated.practical_marks !== '' ? parseFloat(updated.practical_marks) || 0 : null;
                if (t === null && p === null) {
                    updated.total_marks = '';
                    updated.grade = '';
                } else {
                    const sum = (t ?? 0) + (p ?? 0);
                    updated.total_marks = String(sum);
                    updated.grade = calculateGrade(sum, subjectFullMarks);
                }
            } else if ('total_marks' in patch) {
                if (updated.total_marks === '') {
                    updated.grade = '';
                } else {
                    const val = parseFloat(updated.total_marks) || 0;
                    updated.grade = calculateGrade(val, subjectFullMarks);
                }
            }

            return { ...prev, [studentId]: updated };
        });
    };

    const isRowEntered = (m?: StudentMark) =>
        Boolean(m && (m.is_absent || m.total_marks !== ''));

    const stats = useMemo(() => {
        let entered = 0;
        let absent = 0;
        students.forEach((s) => {
            const m = marksByStudent[s.id];
            if (m?.is_absent) {
                absent++;
                entered++;
            } else if (m && m.total_marks !== '') {
                entered++;
            }
        });
        return {
            total: students.length,
            entered,
            absent,
            pending: Math.max(0, students.length - entered),
        };
    }, [students, marksByStudent]);

    const filteredStudents = useMemo(() => {
        const q = searchTerm.trim().toLowerCase();
        return students.filter((s) => {
            const name = (s.full_name || s.user?.name || `${s.first_name} ${s.last_name}`).toLowerCase();
            const roll = (s.roll_number || '').toLowerCase();
            const adm = (s.admission_number || '').toLowerCase();
            const matchesSearch = !q || name.includes(q) || roll.includes(q) || adm.includes(q);
            if (!matchesSearch) return false;

            const entered = isRowEntered(marksByStudent[s.id]);
            if (entryFilter === 'pending') return !entered;
            if (entryFilter === 'entered') return entered;
            return true;
        });
    }, [students, searchTerm, entryFilter, marksByStudent]);

    const handleKeyDownEnter = (e: React.KeyboardEvent, currentIndex: number) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const nextStudent = filteredStudents[currentIndex + 1];
        if (nextStudent) {
            inputRefs.current[nextStudent.id]?.focus();
            inputRefs.current[nextStudent.id]?.select();
        }
    };

    const saveSingleStudent = async (studentId: number) => {
        const row = marksByStudent[studentId];
        if (!row || (!row.is_absent && row.total_marks === '')) return;

        setSavingStudentId(studentId);
        setErrors({});
        try {
            const csrf =
                document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '';
            const res = await fetch('/marks', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    exam_id: examId,
                    class_id: classId,
                    subject_id: subjectId,
                    marks: [row],
                }),
            });

            if (!res.ok) {
                const errData = await res.json().catch(() => ({}));
                const firstErr =
                    errData?.errors && Object.values(errData.errors).flat()[0]
                        ? String(Object.values(errData.errors).flat()[0])
                        : errData?.message || 'Failed to save mark.';
                setErrors({ marks: firstErr });
                return;
            }

            setMarksByStudent((prev) => ({
                ...prev,
                [studentId]: { ...prev[studentId], saved: true },
            }));
            setToastMsg('Student mark saved.');
            setTimeout(() => setToastMsg(null), 2500);
        } catch {
            setErrors({ marks: 'Network error while saving mark.' });
        } finally {
            setSavingStudentId(null);
        }
    };

    const handleBulkSubmit = (e: FormEvent) => {
        e.preventDefault();
        setErrors({});

        const filledMarks = Object.values(marksByStudent).filter(
            (m) => m.is_absent || (m.total_marks !== '' && parseFloat(m.total_marks) >= 0)
        );

        if (filledMarks.length === 0) {
            setErrors({ marks: 'Please enter marks (or mark Absent) for at least one student.' });
            return;
        }

        setIsSubmitting(true);
        router.post(
            '/marks',
            {
                exam_id: examId,
                class_id: classId,
                subject_id: subjectId,
                marks: filledMarks,
            },
            {
                onError: (errs) => {
                    setErrors(errs as Record<string, string>);
                    setIsSubmitting(false);
                },
                onSuccess: () => setIsSubmitting(false),
            }
        );
    };

    const clearAll = () => {
        setMarksByStudent((prev) => {
            const next: Record<number, StudentMark> = {};
            Object.keys(prev).forEach((k) => {
                const id = Number(k);
                next[id] = {
                    student_id: id,
                    theory_marks: '',
                    practical_marks: '',
                    total_marks: '',
                    is_absent: false,
                    grade: '',
                    remarks: '',
                    saved: false,
                };
            });
            return next;
        });
    };

    return (
        <AuthenticatedLayout>
            <Head title="Enter Exam Marks" />

            <div className="max-w-6xl mx-auto space-y-4 pb-10">
                <FormPageHeader
                    badge="Marks Entry"
                    title="Student Marks Entry"
                    subtitle="Search by roll or name, save individual students or bulk-save entered marks"
                    backUrl="/marks"
                    backLabel="Marks"
                    badgeIcon={<PenLine className="w-3.5 h-3.5 text-emerald-600" />}
                />

                {exams.length === 0 && (
                    <div className="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-center gap-2">
                        <AlertCircle className="w-4 h-4 text-amber-600 shrink-0" />
                        <span>
                            No <strong>Ongoing</strong> or <strong>Completed</strong> exams are open for mark entry right now.
                        </span>
                    </div>
                )}

                {/* Selection Bar */}
                <div className="bg-white rounded-xl border border-slate-200/80 p-3.5 shadow-xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 uppercase mb-1">
                            Examination
                        </label>
                        <select
                            value={examId}
                            onChange={(e) => setExamId(e.target.value)}
                            className="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                        >
                            <option value="">Select Exam</option>
                            {exams.map((ex) => (
                                <option key={ex.id} value={ex.id}>
                                    {ex.name} ({ex.status})
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 uppercase mb-1">
                            Class
                        </label>
                        <select
                            value={classId}
                            onChange={(e) => {
                                setClassId(e.target.value);
                                setSectionId('');
                            }}
                            className="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                        >
                            <option value="">Select Class</option>
                            {classes.map((cls) => (
                                <option key={cls.id} value={cls.id}>
                                    {cls.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 uppercase mb-1">
                            Section
                        </label>
                        <select
                            value={sectionId}
                            onChange={(e) => setSectionId(e.target.value)}
                            disabled={availableSections.length === 0}
                            className="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 disabled:opacity-50"
                        >
                            <option value="">All Sections</option>
                            {availableSections.map((sec) => (
                                <option key={sec.id} value={sec.id}>
                                    {sec.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 uppercase mb-1">
                            Subject (Full: {subjectFullMarks})
                        </label>
                        <select
                            value={subjectId}
                            onChange={(e) => setSubjectId(e.target.value)}
                            className="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                        >
                            <option value="">Select Subject</option>
                            {subjects.map((sub) => (
                                <option key={sub.id} value={sub.id}>
                                    {sub.name} ({sub.code})
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                {/* Alerts */}
                {(errors.exam_id || errors.subject_id || errors.marks) && (
                    <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700 flex items-center gap-2">
                        <AlertCircle className="w-4 h-4 shrink-0" />
                        <span>{errors.exam_id || errors.subject_id || errors.marks}</span>
                    </div>
                )}

                {toastMsg && (
                    <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-800 flex items-center gap-2">
                        <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
                        <span>{toastMsg}</span>
                    </div>
                )}

                {/* Search + Filter + Progress Toolbar */}
                <form onSubmit={handleBulkSubmit} className="bg-white rounded-xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <div className="p-3.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap items-center gap-2 flex-1 min-w-[240px]">
                            <div className="relative flex-1 max-w-xs">
                                <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={searchTerm}
                                    onChange={(e) => setSearchTerm(e.target.value)}
                                    placeholder="Search by Roll, Name, or Adm No..."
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

                            <div className="inline-flex items-center p-0.5 rounded-lg bg-slate-100 text-[11px] font-semibold">
                                {[
                                    { key: 'all', label: `All (${stats.total})` },
                                    { key: 'pending', label: `Pending (${stats.pending})` },
                                    { key: 'entered', label: `Entered (${stats.entered})` },
                                ].map((tab) => (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => setEntryFilter(tab.key as any)}
                                        className={`px-2.5 py-1 rounded-md transition-colors ${
                                            entryFilter === tab.key
                                                ? 'bg-white text-slate-900 shadow-2xs'
                                                : 'text-slate-600 hover:text-slate-900'
                                        }`}
                                    >
                                        {tab.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="flex items-center gap-2 text-xs">
                            <span className="text-slate-500">
                                Absent: <strong className="text-slate-800">{stats.absent}</strong>
                            </span>
                            <button
                                type="button"
                                onClick={clearAll}
                                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-medium"
                            >
                                <RotateCcw className="w-3 h-3" /> Clear
                            </button>
                        </div>
                    </div>

                    {/* Marks Table */}
                    <div className="overflow-x-auto">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr>
                                    <th className="px-4 py-2.5">Roll</th>
                                    <th className="px-4 py-2.5">Student</th>
                                    <th className="px-4 py-2.5 text-center">Absent</th>
                                    {!isTheoryOnly && <th className="px-4 py-2.5">Theory</th>}
                                    {!isTheoryOnly && <th className="px-4 py-2.5">Practical</th>}
                                    <th className="px-4 py-2.5">Obtained (/{subjectFullMarks})</th>
                                    <th className="px-4 py-2.5 text-center">Grade</th>
                                    <th className="px-4 py-2.5">Remarks</th>
                                    <th className="px-4 py-2.5 text-right">Row Save</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-xs">
                                {isLoading ? (
                                    <tr>
                                        <td colSpan={9} className="px-4 py-10 text-center text-slate-500">
                                            Loading students...
                                        </td>
                                    </tr>
                                ) : filteredStudents.length > 0 ? (
                                    filteredStudents.map((student, idx) => {
                                        const row = marksByStudent[student.id] || {
                                            student_id: student.id,
                                            theory_marks: '',
                                            practical_marks: '',
                                            total_marks: '',
                                            is_absent: false,
                                            grade: '',
                                            remarks: '',
                                        };
                                        const displayName =
                                            student.full_name ||
                                            student.user?.name ||
                                            `${student.first_name} ${student.last_name}`;

                                        return (
                                            <tr key={student.id} className="hover:bg-slate-50/70">
                                                <td className="px-4 py-2.5 font-mono font-semibold text-slate-800">
                                                    {student.roll_number || '—'}
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <p className="font-semibold text-slate-900">{displayName}</p>
                                                    <p className="text-[11px] text-slate-500 font-mono">
                                                        {student.admission_number}
                                                        {student.section ? ` · Sec ${student.section.name}` : ''}
                                                    </p>
                                                </td>
                                                <td className="px-4 py-2.5 text-center">
                                                    <input
                                                        type="checkbox"
                                                        checked={row.is_absent}
                                                        onChange={(e) =>
                                                            updateStudentMark(student.id, {
                                                                is_absent: e.target.checked,
                                                            })
                                                        }
                                                        className="rounded border-slate-300 text-rose-600 focus:ring-rose-500"
                                                    />
                                                </td>
                                                {!isTheoryOnly && (
                                                    <td className="px-4 py-2.5">
                                                        <input
                                                            type="number"
                                                            min={0}
                                                            max={subjectFullMarks}
                                                            step="0.5"
                                                            disabled={row.is_absent}
                                                            value={row.theory_marks}
                                                            onChange={(e) =>
                                                                updateStudentMark(student.id, {
                                                                    theory_marks: e.target.value,
                                                                })
                                                            }
                                                            onKeyDown={(e) => handleKeyDownEnter(e, idx)}
                                                            placeholder="0"
                                                            className="w-20 px-2 py-1 text-xs bg-white border border-slate-200 rounded-lg disabled:bg-slate-100"
                                                        />
                                                    </td>
                                                )}
                                                {!isTheoryOnly && (
                                                    <td className="px-4 py-2.5">
                                                        <input
                                                            type="number"
                                                            min={0}
                                                            max={subjectFullMarks}
                                                            step="0.5"
                                                            disabled={row.is_absent}
                                                            value={row.practical_marks}
                                                            onChange={(e) =>
                                                                updateStudentMark(student.id, {
                                                                    practical_marks: e.target.value,
                                                                })
                                                            }
                                                            onKeyDown={(e) => handleKeyDownEnter(e, idx)}
                                                            placeholder="0"
                                                            className="w-20 px-2 py-1 text-xs bg-white border border-slate-200 rounded-lg disabled:bg-slate-100"
                                                        />
                                                    </td>
                                                )}
                                                <td className="px-4 py-2.5">
                                                    <input
                                                        ref={(el) => {
                                                            inputRefs.current[student.id] = el;
                                                        }}
                                                        type="number"
                                                        min={0}
                                                        max={subjectFullMarks}
                                                        step="0.5"
                                                        disabled={row.is_absent}
                                                        value={row.total_marks}
                                                        onChange={(e) =>
                                                            updateStudentMark(student.id, {
                                                                total_marks: e.target.value,
                                                            })
                                                        }
                                                        onKeyDown={(e) => handleKeyDownEnter(e, idx)}
                                                        placeholder="Marks"
                                                        className="w-24 px-2.5 py-1 text-xs font-semibold bg-white border border-slate-200 rounded-lg disabled:bg-slate-100"
                                                    />
                                                </td>
                                                <td className="px-4 py-2.5 text-center">
                                                    <span
                                                        className={`inline-flex items-center px-2 py-0.5 rounded-full text-[11px] border ${gradeBadgeClass(
                                                            row.grade
                                                        )}`}
                                                    >
                                                        {row.grade || '—'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <input
                                                        type="text"
                                                        value={row.remarks}
                                                        onChange={(e) =>
                                                            updateStudentMark(student.id, {
                                                                remarks: e.target.value,
                                                            })
                                                        }
                                                        placeholder="Optional note"
                                                        className="w-32 px-2 py-1 text-xs bg-white border border-slate-200 rounded-lg"
                                                    />
                                                </td>
                                                <td className="px-4 py-2.5 text-right">
                                                    <button
                                                        type="button"
                                                        disabled={
                                                            savingStudentId === student.id ||
                                                            (!row.is_absent && row.total_marks === '')
                                                        }
                                                        onClick={() => saveSingleStudent(student.id)}
                                                        className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition-colors disabled:opacity-40 ${
                                                            row.saved
                                                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                                                        }`}
                                                    >
                                                        {row.saved ? (
                                                            <>
                                                                <Check className="w-3 h-3" /> Saved
                                                            </>
                                                        ) : savingStudentId === student.id ? (
                                                            'Saving...'
                                                        ) : (
                                                            <>
                                                                <Save className="w-3 h-3" /> Save
                                                            </>
                                                        )}
                                                    </button>
                                                </td>
                                            </tr>
                                        );
                                    })
                                ) : (
                                    <tr>
                                        <td colSpan={9} className="px-4 py-12 text-center text-slate-500">
                                            <Users className="w-8 h-8 text-slate-300 mx-auto mb-1.5" />
                                            No matching students found.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Footer Bulk Save */}
                    <div className="px-4 py-3 bg-slate-50 border-t border-slate-200/80 flex flex-wrap items-center justify-between gap-3">
                        <p className="text-xs text-slate-600">
                            Tip: Press <kbd className="px-1.5 py-0.5 bg-white border border-slate-300 rounded text-[10px]">Enter</kbd> to jump to the next student. Unfilled students remain <strong>Pending</strong>.
                        </p>
                        <Button
                            type="submit"
                            size="sm"
                            loading={isSubmitting}
                            disabled={stats.entered === 0}
                            className="bg-emerald-600 hover:bg-emerald-700 text-white"
                            icon={<Save className="w-3.5 h-3.5" />}
                        >
                            Save Entered Marks ({stats.entered})
                        </Button>
                    </div>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}
