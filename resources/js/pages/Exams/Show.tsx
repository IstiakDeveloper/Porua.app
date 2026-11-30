import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { formatTimeRange, formatWhen } from '@/utils/datetime';
import {
    ArrowLeft,
    Edit,
    Calendar,
    Clock,
    FileText,
    BookOpen,
    CheckCircle2,
    AlertCircle,
    Trophy,
    ClipboardList,
    Award,
    Ban,
    ChevronRight,
    Wrench,
    ListChecks,
} from 'lucide-react';
import { Exam, Subject } from '@/types/exam';
import {
    ExamStatus,
    STATUS_STYLE_MAP,
    getExamDurationDays,
    getExamKindLabel,
    getExamTimelineHint,
    getTodayDateString,
    toDateInputValue,
} from './examUtils';
import RoutineBuilder from './RoutineBuilder';

interface ShowProps {
    exam: Exam;
    allSubjects?: Subject[];
}

const LIFECYCLE_STEPS: { key: ExamStatus; label: string }[] = [
    { key: 'upcoming', label: 'Upcoming' },
    { key: 'ongoing', label: 'Ongoing' },
    { key: 'completed', label: 'Completed' },
];

export default function Show({ exam, allSubjects = [] }: ShowProps) {
    const initialTab =
        typeof window !== 'undefined' &&
        (new URLSearchParams(window.location.search).get('tab') === 'builder' ||
            (exam.schedules?.length || 0) === 0)
            ? 'builder'
            : 'overview';
    const [routineTab, setRoutineTab] = useState<'builder' | 'overview'>(initialTab);
    const yearName = exam.academic_year?.name || exam.academicYear?.name;
    const status = (exam.status as ExamStatus) || 'upcoming';
    const statusMeta = STATUS_STYLE_MAP[status] || STATUS_STYLE_MAP.upcoming;
    const timelineHint = getExamTimelineHint(exam.start_date, exam.end_date, exam.status);
    const durationDays = getExamDurationDays(exam.start_date, exam.end_date);

    const activeStepIndex =
        status === 'upcoming' ? 0 : status === 'ongoing' ? 1 : status === 'completed' ? 2 : -1;

    return (
        <AuthenticatedLayout>
            <Head title={exam.name} />

            <div className="max-w-6xl mx-auto space-y-6 pb-10">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <div className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200/60 mb-1.5">
                            <FileText className="w-3 h-3 text-emerald-600" />
                            <span>Examination</span>
                        </div>
                        <h1 className="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">
                            {exam.name}
                        </h1>
                        <p className="text-sm text-slate-500 mt-0.5">
                            {yearName || 'Academic year not set'} · {getExamKindLabel(exam)}
                            {exam.exam_kind === 'annual' && exam.min_attendance_percent
                                ? ` · Min Attendance ${exam.min_attendance_percent}%`
                                : ''}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Link
                            href={`/exams/${exam.id}/edit`}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition-colors"
                        >
                            <Edit className="w-3.5 h-3.5" />
                            Edit Exam
                        </Link>
                        <button
                            type="button"
                            onClick={() => router.visit('/exams')}
                            className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 transition-colors"
                        >
                            <ArrowLeft className="w-3.5 h-3.5" />
                            Back
                        </button>
                    </div>
                </div>

                {/* Overview & Lifecycle Card */}
                <div className="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-5">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                                Current Status
                            </p>
                            <div className="mt-1.5 flex items-center gap-2">
                                <span
                                    className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border ${statusMeta.badgeClass}`}
                                >
                                    {status === 'completed' ? (
                                        <CheckCircle2 className="w-3 h-3" />
                                    ) : status === 'cancelled' ? (
                                        <Ban className="w-3 h-3" />
                                    ) : (
                                        <AlertCircle className="w-3 h-3" />
                                    )}
                                    {statusMeta.label}
                                </span>
                                <span className="text-xs text-slate-500">{timelineHint}</span>
                            </div>
                        </div>

                        <div>
                            <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400 flex items-center gap-1">
                                <Calendar className="w-3 h-3" /> Starts
                            </p>
                            <p className="mt-1.5 text-sm font-semibold text-slate-900">
                                {formatWhen(exam.start_date)}
                            </p>
                        </div>

                        <div>
                            <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400 flex items-center gap-1">
                                <Calendar className="w-3 h-3" /> Ends
                            </p>
                            <p className="mt-1.5 text-sm font-semibold text-slate-900">
                                {formatWhen(exam.end_date)}
                                {durationDays ? (
                                    <span className="ml-1.5 text-xs font-normal text-slate-500">
                                        ({durationDays}d)
                                    </span>
                                ) : null}
                            </p>
                        </div>

                        <div>
                            <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400 flex items-center gap-1">
                                <Trophy className="w-3 h-3" /> Result Publish Date
                            </p>
                            <p className="mt-1.5 text-sm font-semibold text-emerald-700">
                                {exam.result_publish_date
                                    ? formatWhen(exam.result_publish_date)
                                    : 'Not set'}
                            </p>
                        </div>
                    </div>

                    {/* Lifecycle Stepper */}
                    {status !== 'cancelled' && (
                        <div className="pt-4 border-t border-slate-100">
                            <div className="grid grid-cols-3 gap-2">
                                {LIFECYCLE_STEPS.map((step, idx) => {
                                    const isDone = idx < activeStepIndex;
                                    const isCurrent = idx === activeStepIndex;
                                    return (
                                        <div
                                            key={step.key}
                                            className={`flex items-center gap-2 px-3 py-2 rounded-xl border text-xs font-medium ${
                                                isCurrent
                                                    ? 'bg-emerald-50 border-emerald-200 text-emerald-800 font-semibold'
                                                    : isDone
                                                      ? 'bg-slate-50 border-slate-200 text-slate-600'
                                                      : 'bg-white border-slate-100 text-slate-400'
                                            }`}
                                        >
                                            <span
                                                className={`w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0 ${
                                                    isCurrent
                                                        ? 'bg-emerald-600 text-white'
                                                        : isDone
                                                          ? 'bg-emerald-100 text-emerald-700'
                                                          : 'bg-slate-100 text-slate-400'
                                                }`}
                                            >
                                                {isDone ? '✓' : idx + 1}
                                            </span>
                                            <span className="truncate">{step.label}</span>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    {exam.description && (
                        <p className="pt-4 border-t border-slate-100 text-sm text-slate-700">
                            {exam.description}
                        </p>
                    )}
                </div>

                {/* Quick Actions */}
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <Link
                        href={`/exam-schedules?exam_id=${exam.id}`}
                        className="group flex items-center justify-between rounded-2xl border border-slate-200/80 bg-white px-4 py-3.5 shadow-xs hover:border-emerald-300 hover:bg-emerald-50/30 transition-all"
                    >
                        <div className="flex items-center gap-3">
                            <div className="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                                <Calendar className="w-4 h-4" />
                            </div>
                            <div>
                                <p className="text-sm font-semibold text-slate-900">Manage Schedules</p>
                                <p className="text-xs text-slate-500">Set exam dates &amp; rooms</p>
                            </div>
                        </div>
                        <ChevronRight className="w-4 h-4 text-slate-400 group-hover:text-emerald-600" />
                    </Link>

                    <Link
                        href={`/marks?exam_id=${exam.id}`}
                        className="group flex items-center justify-between rounded-2xl border border-slate-200/80 bg-white px-4 py-3.5 shadow-xs hover:border-emerald-300 hover:bg-emerald-50/30 transition-all"
                    >
                        <div className="flex items-center gap-3">
                            <div className="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center">
                                <ClipboardList className="w-4 h-4" />
                            </div>
                            <div>
                                <p className="text-sm font-semibold text-slate-900">Enter Marks</p>
                                <p className="text-xs text-slate-500">Record student scores</p>
                            </div>
                        </div>
                        <ChevronRight className="w-4 h-4 text-slate-400 group-hover:text-emerald-600" />
                    </Link>

                    <Link
                        href={`/results?exam_id=${exam.id}`}
                        className="group flex items-center justify-between rounded-2xl border border-slate-200/80 bg-white px-4 py-3.5 shadow-xs hover:border-emerald-300 hover:bg-emerald-50/30 transition-all"
                    >
                        <div className="flex items-center gap-3">
                            <div className="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                                <Award className="w-4 h-4" />
                            </div>
                            <div>
                                <p className="text-sm font-semibold text-slate-900">View Results</p>
                                <p className="text-xs text-slate-500">Merit list &amp; report cards</p>
                            </div>
                        </div>
                        <ChevronRight className="w-4 h-4 text-slate-400 group-hover:text-emerald-600" />
                    </Link>
                </div>

                {/* Participating Classes */}
                {exam.classes && exam.classes.length > 0 && (
                    <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs">
                        <h2 className="text-sm font-semibold text-slate-900 mb-3">
                            Participating Classes ({exam.classes.length})
                        </h2>
                        <div className="flex flex-wrap gap-2">
                            {exam.classes.map((cls) => (
                                <span
                                    key={cls.id}
                                    className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-100 text-xs font-medium text-indigo-800"
                                >
                                    <BookOpen className="w-3.5 h-3.5" />
                                    {cls.name}
                                </span>
                            ))}
                        </div>
                    </div>
                )}

                {/* Exam Routine (Builder + Overview) */}
                <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <div className="p-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <h2 className="text-sm font-semibold text-slate-900">Exam Routine</h2>
                            <span className="px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600">
                                {exam.schedules?.length || 0} papers
                            </span>
                        </div>

                        <div className="inline-flex items-center p-1 rounded-xl bg-slate-100">
                            <button
                                type="button"
                                onClick={() => setRoutineTab('builder')}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all ${
                                    routineTab === 'builder'
                                        ? 'bg-white text-slate-900 shadow-xs'
                                        : 'text-slate-600 hover:text-slate-900'
                                }`}
                            >
                                <Wrench className="w-3.5 h-3.5 text-emerald-600" />
                                Routine Builder
                            </button>
                            <button
                                type="button"
                                onClick={() => setRoutineTab('overview')}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all ${
                                    routineTab === 'overview'
                                        ? 'bg-white text-slate-900 shadow-xs'
                                        : 'text-slate-600 hover:text-slate-900'
                                }`}
                            >
                                <ListChecks className="w-3.5 h-3.5 text-blue-600" />
                                Schedule Overview
                            </button>
                        </div>
                    </div>

                    {routineTab === 'builder' ? (
                        <div className="p-4 sm:p-5">
                            <RoutineBuilder exam={exam} allSubjects={allSubjects} />
                        </div>
                    ) : exam.schedules && exam.schedules.length > 0 ? (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="bg-slate-50 border-b border-slate-200">
                                    <tr>
                                        <th className="px-4 py-3 font-semibold text-slate-600">Class</th>
                                        <th className="px-4 py-3 font-semibold text-slate-600">Subject</th>
                                        <th className="px-4 py-3 font-semibold text-slate-600">Date</th>
                                        <th className="px-4 py-3 font-semibold text-slate-600">Time</th>
                                        <th className="px-4 py-3 font-semibold text-slate-600">Room</th>
                                        <th className="px-4 py-3 font-semibold text-slate-600 text-right">Marks</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {exam.schedules.map((schedule) => {
                                        const scheduleDate = toDateInputValue(schedule.exam_date || schedule.date);
                                        const canEnterMarks =
                                            (status === 'ongoing' || status === 'completed') &&
                                            (!scheduleDate || scheduleDate <= getTodayDateString());

                                        return (
                                            <tr key={schedule.id} className="hover:bg-slate-50/70">
                                                <td className="px-4 py-3 text-slate-800">
                                                    {schedule.school_class?.name ||
                                                        schedule.schoolClass?.name ||
                                                        '—'}
                                                </td>
                                                <td className="px-4 py-3 font-medium text-slate-900">
                                                    {schedule.subject?.name || '—'}
                                                </td>
                                                <td className="px-4 py-3 text-slate-700">
                                                    {formatWhen(schedule.exam_date || schedule.date)}
                                                </td>
                                                <td className="px-4 py-3 text-slate-700 font-mono">
                                                    <span className="inline-flex items-center gap-1">
                                                        <Clock className="w-3 h-3 text-slate-400" />
                                                        {formatTimeRange(
                                                            schedule.start_time,
                                                            schedule.end_time
                                                        )}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 text-slate-600">
                                                    {schedule.room_number || '—'}
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    {status === 'cancelled' ? (
                                                        <span className="text-[11px] font-medium text-rose-600">
                                                            Cancelled
                                                        </span>
                                                    ) : canEnterMarks ? (
                                                        <Link
                                                            href={`/marks/create?exam_id=${exam.id}&class_id=${schedule.class_id}&subject_id=${schedule.subject_id}`}
                                                            className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 font-semibold transition-colors"
                                                        >
                                                            Enter Marks →
                                                        </Link>
                                                    ) : (
                                                        <span className="text-[11px] font-medium text-slate-400">
                                                            Scheduled
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <p className="p-6 text-sm text-slate-500">
                            No papers scheduled yet. Switch to <strong>Routine Builder</strong> to schedule subjects in bulk.
                        </p>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
