import React, { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import Button from '@/Components/Button';
import {
    Sparkles,
    Save,
    Copy,
    CheckSquare,
    Square,
    Calendar,
    Clock,
    AlertCircle,
} from 'lucide-react';
import { Exam, ExamSchedule, SchoolClass, Subject } from '@/types/exam';
import { toDateInputValue, toTimeInputValue } from './examUtils';

interface RoutineRow {
    subject_id: number;
    subject_name: string;
    subject_code?: string;
    included: boolean;
    exam_date: string;
    start_time: string;
    end_time: string;
    room_number: string;
}

interface RoutineBuilderProps {
    exam: Exam;
    allSubjects: Subject[];
}

function addDaysSkippingWeekend(dateStr: string, step: number, skipFriday: boolean): string {
    if (!dateStr) return '';
    const date = new Date(`${dateStr}T00:00:00`);
    let remaining = step;
    while (remaining > 0) {
        date.setDate(date.getDate() + 1);
        if (skipFriday && date.getDay() === 5) {
            continue;
        }
        remaining--;
    }
    if (skipFriday && date.getDay() === 5) {
        date.setDate(date.getDate() + 1);
    }
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

export default function RoutineBuilder({ exam, allSubjects }: RoutineBuilderProps) {
    const examClasses: SchoolClass[] = exam.classes || [];
    const schedules: ExamSchedule[] = exam.schedules || [];
    const examStart = toDateInputValue(exam.start_date);
    const examEnd = toDateInputValue(exam.end_date);

    const [activeClassId, setActiveClassId] = useState<number>(examClasses[0]?.id ?? 0);
    const [defaultStartTime, setDefaultStartTime] = useState('10:00');
    const [defaultEndTime, setDefaultEndTime] = useState('13:00');
    const [defaultRoom, setDefaultRoom] = useState('');
    const [skipFriday, setSkipFriday] = useState(true);
    const [saving, setSaving] = useState(false);

    const activeClass = examClasses.find((c) => c.id === activeClassId) || examClasses[0];

    const classSubjects = useMemo(() => {
        if (!activeClass) return [];
        const assigned = activeClass.subjects || [];
        return assigned.length > 0 ? assigned : allSubjects;
    }, [activeClass, allSubjects]);

    const buildRowsForClass = (classId: number, subjects: Subject[]): RoutineRow[] => {
        const existingBySubject = new Map<number, ExamSchedule>();
        schedules
            .filter((s) => s.class_id === classId)
            .forEach((s) => existingBySubject.set(s.subject_id, s));

        const hasExisting = existingBySubject.size > 0;

        return subjects.map((subj) => {
            const existing = existingBySubject.get(subj.id);
            return {
                subject_id: subj.id,
                subject_name: subj.name,
                subject_code: subj.code,
                included: hasExisting ? Boolean(existing) : true,
                exam_date: existing ? toDateInputValue(existing.exam_date || existing.date) : examStart,
                start_time: existing ? toTimeInputValue(existing.start_time, defaultStartTime) : defaultStartTime,
                end_time: existing ? toTimeInputValue(existing.end_time, defaultEndTime) : defaultEndTime,
                room_number: existing?.room_number || '',
            };
        });
    };

    const [rows, setRows] = useState<RoutineRow[]>(() =>
        activeClass ? buildRowsForClass(activeClass.id, classSubjects) : []
    );

    useEffect(() => {
        if (activeClass) {
            setRows(buildRowsForClass(activeClass.id, classSubjects));
        }
    }, [activeClassId, schedules.length]);

    const scheduledCountByClass = useMemo(() => {
        const map = new Map<number, number>();
        schedules.forEach((s) => {
            map.set(s.class_id, (map.get(s.class_id) || 0) + 1);
        });
        return map;
    }, [schedules]);

    const classesWithSchedules = useMemo(
        () => examClasses.filter((c) => c.id !== activeClassId && (scheduledCountByClass.get(c.id) || 0) > 0),
        [examClasses, activeClassId, scheduledCountByClass]
    );

    const handleAutoFill = () => {
        if (!examStart) return;
        let dayIndex = 0;
        setRows((prev) =>
            prev.map((row) => {
                if (!row.included) return row;
                const dateStr = addDaysSkippingWeekend(examStart, dayIndex, skipFriday);
                dayIndex++;
                const clampedDate = examEnd && dateStr > examEnd ? examEnd : dateStr;
                return {
                    ...row,
                    exam_date: clampedDate,
                    start_time: defaultStartTime,
                    end_time: defaultEndTime,
                    room_number: row.room_number || defaultRoom,
                };
            })
        );
    };

    const handleCopyFromClass = (sourceClassId: number) => {
        if (!sourceClassId) return;
        const sourceSchedules = schedules
            .filter((s) => s.class_id === sourceClassId)
            .sort((a, b) =>
                toDateInputValue(a.exam_date || a.date).localeCompare(
                    toDateInputValue(b.exam_date || b.date)
                )
            );

        if (sourceSchedules.length === 0) return;

        const bySubject = new Map(sourceSchedules.map((s) => [s.subject_id, s]));

        setRows((prev) =>
            prev.map((row, idx) => {
                const matched = bySubject.get(row.subject_id) || sourceSchedules[idx % sourceSchedules.length];
                if (!matched) return row;
                return {
                    ...row,
                    included: true,
                    exam_date: toDateInputValue(matched.exam_date || matched.date) || row.exam_date,
                    start_time: toTimeInputValue(matched.start_time, defaultStartTime),
                    end_time: toTimeInputValue(matched.end_time, defaultEndTime),
                    room_number: row.room_number || matched.room_number || '',
                };
            })
        );
    };

    const updateRow = (subjectId: number, patch: Partial<RoutineRow>) => {
        setRows((prev) =>
            prev.map((r) => (r.subject_id === subjectId ? { ...r, ...patch } : r))
        );
    };

    const handleSaveClassRoutine = () => {
        if (!activeClass) return;
        setSaving(true);

        router.post(
            `/exams/${exam.id}/schedules/bulk`,
            {
                class_id: activeClass.id,
                rows: rows.map((r) => ({
                    subject_id: r.subject_id,
                    included: r.included,
                    exam_date: r.included ? r.exam_date : null,
                    start_time: r.included ? r.start_time : null,
                    end_time: r.included ? r.end_time : null,
                    room_number: r.included ? r.room_number : null,
                })),
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            }
        );
    };

    if (examClasses.length === 0) {
        return (
            <div className="p-6 text-center text-sm text-slate-500 flex flex-col items-center gap-2">
                <AlertCircle className="w-6 h-6 text-amber-500" />
                <p>No participating classes assigned to this exam yet. Edit the exam to select classes first.</p>
            </div>
        );
    }

    const includedCount = rows.filter((r) => r.included).length;

    return (
        <div className="space-y-4">
            {/* Class Tabs */}
            <div className="flex flex-wrap items-center gap-2 pb-3 border-b border-slate-100">
                {examClasses.map((cls) => {
                    const isActive = cls.id === activeClass?.id;
                    const count = scheduledCountByClass.get(cls.id) || 0;
                    return (
                        <button
                            key={cls.id}
                            type="button"
                            onClick={() => setActiveClassId(cls.id)}
                            className={`inline-flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-semibold border transition-all ${
                                isActive
                                    ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                            }`}
                        >
                            <span>{cls.name}</span>
                            <span
                                className={`px-1.5 py-0.2 rounded-full text-[10px] ${
                                    isActive
                                        ? 'bg-white/20 text-white'
                                        : count > 0
                                          ? 'bg-emerald-50 text-emerald-700'
                                          : 'bg-slate-100 text-slate-500'
                                }`}
                            >
                                {count}
                            </span>
                        </button>
                    );
                })}
            </div>

            {/* Smart Auto-Fill Toolbar */}
            <div className="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 flex flex-wrap items-end justify-between gap-3">
                <div className="flex flex-wrap items-end gap-3">
                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 uppercase mb-1">
                            Start Time
                        </label>
                        <input
                            type="time"
                            value={defaultStartTime}
                            onChange={(e) => setDefaultStartTime(e.target.value)}
                            className="px-2.5 py-1.5 text-xs bg-white border border-slate-200 rounded-lg"
                        />
                    </div>
                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 uppercase mb-1">
                            End Time
                        </label>
                        <input
                            type="time"
                            value={defaultEndTime}
                            onChange={(e) => setDefaultEndTime(e.target.value)}
                            className="px-2.5 py-1.5 text-xs bg-white border border-slate-200 rounded-lg"
                        />
                    </div>
                    <div>
                        <label className="block text-[11px] font-semibold text-slate-500 uppercase mb-1">
                            Default Room
                        </label>
                        <input
                            type="text"
                            value={defaultRoom}
                            onChange={(e) => setDefaultRoom(e.target.value)}
                            placeholder="e.g. Room 101"
                            className="w-28 px-2.5 py-1.5 text-xs bg-white border border-slate-200 rounded-lg"
                        />
                    </div>
                    <label className="inline-flex items-center gap-1.5 text-xs text-slate-700 pb-1.5 cursor-pointer select-none">
                        <input
                            type="checkbox"
                            checked={skipFriday}
                            onChange={(e) => setSkipFriday(e.target.checked)}
                            className="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                        />
                        Skip Fridays
                    </label>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {classesWithSchedules.length > 0 && (
                        <div className="inline-flex items-center gap-1.5">
                            <Copy className="w-3.5 h-3.5 text-slate-400" />
                            <select
                                defaultValue=""
                                onChange={(e) => {
                                    const id = Number(e.target.value);
                                    if (id) handleCopyFromClass(id);
                                    e.target.value = '';
                                }}
                                className="px-2.5 py-1.5 text-xs bg-white border border-slate-200 rounded-lg text-slate-700"
                            >
                                <option value="">Copy dates from class...</option>
                                {classesWithSchedules.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name} ({scheduledCountByClass.get(c.id)} papers)
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}

                    <button
                        type="button"
                        onClick={handleAutoFill}
                        className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg bg-amber-50 text-amber-800 border border-amber-200 hover:bg-amber-100 transition-colors"
                    >
                        <Sparkles className="w-3.5 h-3.5 text-amber-600" />
                        Auto-Fill Dates &amp; Times
                    </button>
                </div>
            </div>

            {/* Subject Rows Table */}
            <div className="overflow-x-auto border border-slate-200/80 rounded-xl">
                <table className="w-full text-left text-xs">
                    <thead className="bg-slate-50 border-b border-slate-200 text-slate-600">
                        <tr>
                            <th className="px-3 py-2.5 w-10 text-center">
                                <button
                                    type="button"
                                    onClick={() => {
                                        const allIncluded = rows.every((r) => r.included);
                                        setRows((prev) =>
                                            prev.map((r) => ({ ...r, included: !allIncluded }))
                                        );
                                    }}
                                    title="Toggle all subjects"
                                    className="text-slate-500 hover:text-emerald-600"
                                >
                                    {rows.every((r) => r.included) ? (
                                        <CheckSquare className="w-4 h-4 text-emerald-600" />
                                    ) : (
                                        <Square className="w-4 h-4" />
                                    )}
                                </button>
                            </th>
                            <th className="px-3 py-2.5 font-semibold">Subject</th>
                            <th className="px-3 py-2.5 font-semibold">
                                <span className="inline-flex items-center gap-1">
                                    <Calendar className="w-3 h-3" /> Exam Date
                                </span>
                            </th>
                            <th className="px-3 py-2.5 font-semibold">
                                <span className="inline-flex items-center gap-1">
                                    <Clock className="w-3 h-3" /> Start Time
                                </span>
                            </th>
                            <th className="px-3 py-2.5 font-semibold">
                                <span className="inline-flex items-center gap-1">
                                    <Clock className="w-3 h-3" /> End Time
                                </span>
                            </th>
                            <th className="px-3 py-2.5 font-semibold">Room (Optional)</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 bg-white">
                        {rows.length > 0 ? (
                            rows.map((row) => (
                                <tr
                                    key={row.subject_id}
                                    className={row.included ? 'hover:bg-slate-50/70' : 'bg-slate-50/50 opacity-60'}
                                >
                                    <td className="px-3 py-2 text-center">
                                        <input
                                            type="checkbox"
                                            checked={row.included}
                                            onChange={(e) =>
                                                updateRow(row.subject_id, { included: e.target.checked })
                                            }
                                            className="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                        />
                                    </td>
                                    <td className="px-3 py-2 font-medium text-slate-900">
                                        {row.subject_name}
                                        {row.subject_code && (
                                            <span className="ml-1.5 text-[11px] text-slate-400">
                                                ({row.subject_code})
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-3 py-2">
                                        <input
                                            type="date"
                                            value={row.exam_date}
                                            min={examStart || undefined}
                                            max={examEnd || undefined}
                                            disabled={!row.included}
                                            onChange={(e) =>
                                                updateRow(row.subject_id, { exam_date: e.target.value })
                                            }
                                            className="px-2.5 py-1.5 text-xs bg-white border border-slate-200 rounded-lg disabled:bg-slate-100"
                                        />
                                    </td>
                                    <td className="px-3 py-2">
                                        <input
                                            type="time"
                                            value={row.start_time}
                                            disabled={!row.included}
                                            onChange={(e) =>
                                                updateRow(row.subject_id, { start_time: e.target.value })
                                            }
                                            className="px-2.5 py-1.5 text-xs bg-white border border-slate-200 rounded-lg disabled:bg-slate-100"
                                        />
                                    </td>
                                    <td className="px-3 py-2">
                                        <input
                                            type="time"
                                            value={row.end_time}
                                            disabled={!row.included}
                                            onChange={(e) =>
                                                updateRow(row.subject_id, { end_time: e.target.value })
                                            }
                                            className="px-2.5 py-1.5 text-xs bg-white border border-slate-200 rounded-lg disabled:bg-slate-100"
                                        />
                                    </td>
                                    <td className="px-3 py-2">
                                        <input
                                            type="text"
                                            value={row.room_number}
                                            disabled={!row.included}
                                            placeholder="Room"
                                            onChange={(e) =>
                                                updateRow(row.subject_id, { room_number: e.target.value })
                                            }
                                            className="w-28 px-2.5 py-1.5 text-xs bg-white border border-slate-200 rounded-lg disabled:bg-slate-100"
                                        />
                                    </td>
                                </tr>
                            ))
                        ) : (
                            <tr>
                                <td colSpan={6} className="px-4 py-8 text-center text-slate-500">
                                    No active subjects found for this class.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>

            {/* Footer Save */}
            <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                <p className="text-xs text-slate-500">
                    {includedCount} of {rows.length} subject(s) selected for{' '}
                    <strong className="text-slate-700">{activeClass?.name}</strong>
                </p>
                <Button
                    type="button"
                    loading={saving}
                    onClick={handleSaveClassRoutine}
                    className="bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm"
                    icon={<Save className="w-4 h-4" />}
                >
                    Save Routine for {activeClass?.name}
                </Button>
            </div>
        </div>
    );
}
