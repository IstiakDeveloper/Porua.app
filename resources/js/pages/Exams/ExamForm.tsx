import React, { FormEvent, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import Button from '@/Components/Button';
import Input from '@/Components/Input';
import FormPageHeader from '@/Components/FormPageHeader';
import FormCard from '@/Components/FormCard';
import PresetPills from '@/Components/PresetPills';
import {
    Save,
    FileText,
    Calendar,
    Sparkles,
    CheckSquare,
    Square,
    Check,
    Layers,
    Clock,
    Trophy,
    AlertCircle,
    CheckCircle2,
    Ban,
    Info,
} from 'lucide-react';
import { AcademicYear, Exam, SchoolClass } from '@/types/exam';
import {
    EXAM_TYPE_PRESETS,
    ExamTypePreset,
    STATUS_STYLE_MAP,
    getExamDurationDays,
    getExamTimelineHint,
    resolveExamStatus,
    toDateInputValue,
} from './examUtils';

interface ExamFormProps {
    mode: 'create' | 'edit';
    exam?: Exam;
    academicYears: AcademicYear[];
    classes: SchoolClass[];
}

export default function ExamForm({ mode, exam, academicYears, classes }: ExamFormProps) {
    const isEdit = mode === 'edit' && Boolean(exam);
    const defaultYearId = isEdit
        ? String(exam!.academic_year_id)
        : academicYears[0]?.id
          ? String(academicYears[0].id)
          : '';

    const [formData, setFormData] = useState({
        academic_year_id: defaultYearId,
        name: isEdit ? exam!.name : '',
        exam_type: isEdit ? exam!.exam_type : 'first_term',
        exam_kind: isEdit ? exam!.exam_kind || 'semester' : 'semester',
        term_number: isEdit ? (exam!.term_number ?? null) : (1 as number | null),
        min_attendance_percent: isEdit
            ? exam!.min_attendance_percent
                ? String(exam!.min_attendance_percent)
                : ''
            : '',
        start_date: isEdit ? toDateInputValue(exam!.start_date) : '',
        end_date: isEdit ? toDateInputValue(exam!.end_date) : '',
        result_publish_date: isEdit ? toDateInputValue(exam!.result_publish_date) : '',
        status: isEdit ? exam!.status : 'upcoming',
        description: isEdit ? exam!.description || '' : '',
        classes: isEdit ? (exam!.classes || []).map((c) => c.id) : classes.map((c) => c.id),
    });

    const [isCancelled, setIsCancelled] = useState(isEdit && exam!.status === 'cancelled');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const effectiveStatus = useMemo(
        () => resolveExamStatus(formData.start_date, formData.end_date, isCancelled),
        [formData.start_date, formData.end_date, isCancelled]
    );

    const timelineHint = useMemo(
        () => getExamTimelineHint(formData.start_date, formData.end_date, effectiveStatus),
        [formData.start_date, formData.end_date, effectiveStatus]
    );

    const durationDays = useMemo(
        () => getExamDurationDays(formData.start_date, formData.end_date),
        [formData.start_date, formData.end_date]
    );

    const getYearName = (yearId: string) =>
        academicYears.find((y) => y.id.toString() === yearId)?.name || '';

    const generateExamName = (type: string, yearId: string) => {
        const yearStr = getYearName(yearId);
        const preset = EXAM_TYPE_PRESETS.find((p) => p.type === type);
        const title = preset?.nameSuffix || 'Terminal Examination';
        return yearStr ? `${title} ${yearStr}` : title;
    };

    const handleTypeSelect = (preset: ExamTypePreset) => {
        const autoName = generateExamName(preset.type, formData.academic_year_id);
        setFormData((prev) => ({
            ...prev,
            exam_type: preset.type,
            exam_kind: preset.kind,
            term_number: preset.term,
            min_attendance_percent:
                preset.kind === 'annual' ? prev.min_attendance_percent : '',
            name: isEdit && prev.name ? prev.name : autoName,
        }));
    };

    const handleYearChange = (yearId: string) => {
        const autoName = generateExamName(formData.exam_type, yearId);
        setFormData((prev) => ({
            ...prev,
            academic_year_id: yearId,
            name:
                !prev.name ||
                prev.name === generateExamName(prev.exam_type, prev.academic_year_id)
                    ? autoName
                    : prev.name,
        }));
    };

    const addDays = (dateStr: string, days: number): string => {
        const date = new Date(`${dateStr}T00:00:00`);
        date.setDate(date.getDate() + days);
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    };

    const handleStartDateChange = (startDateStr: string) => {
        if (!startDateStr) {
            setFormData((prev) => ({ ...prev, start_date: startDateStr }));
            return;
        }

        setFormData((prev) => ({
            ...prev,
            start_date: startDateStr,
            end_date: prev.end_date || addDays(startDateStr, 10),
            result_publish_date: prev.result_publish_date || addDays(startDateStr, 18),
        }));
    };

    const toggleClass = (classId: number) => {
        setFormData((prev) => ({
            ...prev,
            classes: prev.classes.includes(classId)
                ? prev.classes.filter((id) => id !== classId)
                : [...prev.classes, classId],
        }));
    };

    const submitExam = (redirectTo: 'index' | 'show') => {
        setProcessing(true);

        const payload = {
            ...formData,
            status: effectiveStatus,
            redirect_to: redirectTo,
        };

        const options = {
            onError: (errs: Record<string, string>) => {
                setErrors(errs);
                setProcessing(false);
            },
            onSuccess: () => setProcessing(false),
        };

        if (isEdit && exam) {
            router.put(`/exams/${exam.id}`, payload, options);
        } else {
            router.post('/exams', payload, options);
        }
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        submitExam(isEdit ? 'index' : 'show');
    };

    const statusMeta = STATUS_STYLE_MAP[effectiveStatus];
    const selectedPreset = EXAM_TYPE_PRESETS.find((p) => p.type === formData.exam_type);

    return (
        <div className="max-w-6xl mx-auto pb-12">
            <FormPageHeader
                badge={isEdit ? 'Edit Examination' : 'Exam Configuration'}
                title={isEdit ? `Edit: ${exam?.name}` : 'Create New Exam'}
                subtitle={
                    isEdit
                        ? 'Update exam schedule, participating classes, or cancellation status'
                        : 'Set up an examination — status updates automatically from your dates'
                }
                backUrl="/exams"
                badgeIcon={<Trophy className="w-3.5 h-3.5 text-emerald-600" />}
            />

            <form onSubmit={handleSubmit} className="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
                {/* Main Form Column */}
                <div className="lg:col-span-2 space-y-6">
                    {/* Exam Type & Details */}
                    <FormCard
                        title="Examination Details"
                        description="Choose an exam type preset and academic year"
                        icon={<FileText className="w-4 h-4 text-emerald-600" />}
                    >
                        <div className="space-y-5">
                            <div>
                                <div className="flex items-center justify-between mb-2">
                                    <label className="text-xs font-semibold text-slate-600 uppercase tracking-wider flex items-center gap-1.5">
                                        <Sparkles className="w-3.5 h-3.5 text-amber-500" />
                                        Exam Type Preset
                                    </label>
                                    {selectedPreset && (
                                        <span className="text-xs text-slate-500">{selectedPreset.hint}</span>
                                    )}
                                </div>
                                <PresetPills
                                    title="Exam Type Preset"
                                    subtitle={selectedPreset?.hint}
                                    options={EXAM_TYPE_PRESETS.map((p) => ({
                                        label: p.label,
                                        active: formData.exam_type === p.type,
                                        onClick: () => handleTypeSelect(p),
                                    }))}
                                />
                                {errors.exam_type && (
                                    <p className="text-xs text-red-600 mt-1.5">{errors.exam_type}</p>
                                )}
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                                <div>
                                    <label className="block text-sm font-medium text-slate-700 mb-1">
                                        Academic Year <span className="text-red-500">*</span>
                                    </label>
                                    <select
                                        value={formData.academic_year_id}
                                        onChange={(e) => handleYearChange(e.target.value)}
                                        className="w-full px-3.5 py-2 text-sm bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all text-slate-900"
                                        required
                                    >
                                        <option value="">Select Academic Year</option>
                                        {academicYears.map((year) => (
                                            <option key={year.id} value={year.id}>
                                                {year.name}
                                            </option>
                                        ))}
                                    </select>
                                    {errors.academic_year_id && (
                                        <p className="text-xs text-red-600 mt-1">{errors.academic_year_id}</p>
                                    )}
                                </div>

                                <div>
                                    <Input
                                        label="Exam Name"
                                        value={formData.name}
                                        onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                                        placeholder="e.g., Semester 1 Examination 2026"
                                        error={errors.name}
                                        required
                                    />
                                </div>
                            </div>

                            {formData.exam_kind === 'annual' && (
                                <div className="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200/70 grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
                                    <div>
                                        <p className="text-xs font-semibold text-amber-900">
                                            Annual Promotion Requirement
                                        </p>
                                        <p className="text-xs text-amber-700 mt-0.5">
                                            Optional: leave blank if attendance should not block passing.
                                        </p>
                                    </div>
                                    <Input
                                        label="Minimum Attendance (%)"
                                        type="number"
                                        min="0"
                                        max="100"
                                        value={formData.min_attendance_percent}
                                        onChange={(e) =>
                                            setFormData({ ...formData, min_attendance_percent: e.target.value })
                                        }
                                        placeholder="Optional (e.g. 75)"
                                        error={errors.min_attendance_percent}
                                    />
                                </div>
                            )}
                        </div>
                    </FormCard>

                    {/* Dates & Auto-Status */}
                    <FormCard
                        title="Schedule & Result Timeline"
                        description="Exam status transitions automatically from Upcoming → Ongoing → Completed"
                        icon={<Calendar className="w-4 h-4 text-emerald-600" />}
                    >
                        <div className="space-y-4">
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div>
                                    <Input
                                        label="Start Date"
                                        type="date"
                                        value={formData.start_date}
                                        onChange={(e) => handleStartDateChange(e.target.value)}
                                        error={errors.start_date}
                                        required
                                    />
                                </div>

                                <div>
                                    <Input
                                        label="End Date"
                                        type="date"
                                        value={formData.end_date}
                                        min={formData.start_date || undefined}
                                        onChange={(e) =>
                                            setFormData({ ...formData, end_date: e.target.value })
                                        }
                                        error={errors.end_date}
                                        required
                                    />
                                    {!isEdit && (
                                        <p className="text-[11px] text-slate-400 mt-1 flex items-center gap-1">
                                            <Clock className="w-3 h-3" /> Auto-filled (+10 days)
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <Input
                                        label="Result Publish Date"
                                        type="date"
                                        value={formData.result_publish_date}
                                        min={formData.end_date || formData.start_date || undefined}
                                        onChange={(e) =>
                                            setFormData({
                                                ...formData,
                                                result_publish_date: e.target.value,
                                            })
                                        }
                                        error={errors.result_publish_date}
                                    />
                                    <p className="text-[11px] text-slate-400 mt-1">
                                        Auto-publishes generated results
                                    </p>
                                </div>
                            </div>

                            {/* Live Timeline Bar */}
                            <div className="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
                                <div className="flex items-center gap-2 text-slate-600">
                                    <span className={`w-2 h-2 rounded-full ${statusMeta.dotClass}`} />
                                    <span className="font-semibold text-slate-800">{statusMeta.label}</span>
                                    <span className="text-slate-400">·</span>
                                    <span>{timelineHint}</span>
                                    {durationDays !== null && (
                                        <>
                                            <span className="text-slate-400">·</span>
                                            <span>
                                                {durationDays} {durationDays === 1 ? 'day' : 'days'} duration
                                            </span>
                                        </>
                                    )}
                                </div>

                                {isEdit && (
                                    <button
                                        type="button"
                                        onClick={() => setIsCancelled((prev) => !prev)}
                                        className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg font-medium border transition-colors ${
                                            isCancelled
                                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'
                                                : 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-rose-100'
                                        }`}
                                    >
                                        <Ban className="w-3 h-3" />
                                        {isCancelled ? 'Restore from Cancelled' : 'Mark as Cancelled'}
                                    </button>
                                )}
                            </div>

                            <div>
                                <Input
                                    label="Instructions / Guidelines (Optional)"
                                    value={formData.description}
                                    onChange={(e) =>
                                        setFormData({ ...formData, description: e.target.value })
                                    }
                                    placeholder="Special student instructions, dress code, or notice..."
                                />
                            </div>
                        </div>
                    </FormCard>

                    {/* Participating Classes */}
                    <FormCard
                        title="Participating Classes"
                        description="Select which classes will participate in this examination"
                        icon={<Layers className="w-4 h-4 text-emerald-600" />}
                        action={
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() =>
                                        setFormData((prev) => ({
                                            ...prev,
                                            classes: classes.map((c) => c.id),
                                        }))
                                    }
                                    className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg border border-emerald-200/60 transition-colors"
                                >
                                    <CheckSquare className="w-3.5 h-3.5" />
                                    Select All
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setFormData((prev) => ({ ...prev, classes: [] }))}
                                    className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors"
                                >
                                    <Square className="w-3.5 h-3.5" />
                                    Clear
                                </button>
                            </div>
                        }
                    >
                        <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2.5">
                            {classes.map((cls) => {
                                const isSelected = formData.classes.includes(cls.id);
                                return (
                                    <button
                                        key={cls.id}
                                        type="button"
                                        onClick={() => toggleClass(cls.id)}
                                        className={`flex items-center justify-between px-3 py-2.5 rounded-xl border text-left transition-all ${
                                            isSelected
                                                ? 'bg-emerald-50/90 border-emerald-500 text-emerald-900 shadow-xs'
                                                : 'bg-white border-slate-200 text-slate-700 hover:border-slate-300 hover:bg-slate-50'
                                        }`}
                                    >
                                        <span className="text-sm font-medium truncate pr-2">
                                            {cls.name}
                                        </span>
                                        <span
                                            className={`w-4 h-4 rounded-md flex items-center justify-center shrink-0 transition-colors ${
                                                isSelected
                                                    ? 'bg-emerald-600 text-white'
                                                    : 'border border-slate-300 bg-white'
                                            }`}
                                        >
                                            {isSelected && <Check className="w-3 h-3 stroke-[3]" />}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        {errors.classes && (
                            <p className="text-xs text-red-600 mt-3 flex items-center gap-1">
                                <AlertCircle className="w-3.5 h-3.5 shrink-0" />
                                {errors.classes}
                            </p>
                        )}
                    </FormCard>
                </div>

                {/* Sticky Summary Column */}
                <div className="lg:col-span-1 lg:sticky lg:top-6 space-y-4">
                    <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5 space-y-4">
                        <div className="flex items-center justify-between pb-3 border-b border-slate-100">
                            <h3 className="text-sm font-bold text-slate-900">Exam Summary</h3>
                            <span
                                className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border ${statusMeta.badgeClass}`}
                            >
                                <span className={`w-1.5 h-1.5 rounded-full ${statusMeta.dotClass}`} />
                                {statusMeta.label}
                            </span>
                        </div>

                        <dl className="space-y-2.5 text-xs">
                            <div className="flex items-center justify-between gap-2">
                                <dt className="text-slate-500">Type</dt>
                                <dd className="font-semibold text-slate-800">
                                    {selectedPreset?.label || formData.exam_type}
                                </dd>
                            </div>
                            <div className="flex items-center justify-between gap-2">
                                <dt className="text-slate-500">Academic Year</dt>
                                <dd className="font-semibold text-slate-800">
                                    {getYearName(formData.academic_year_id) || 'Not selected'}
                                </dd>
                            </div>
                            <div className="flex items-center justify-between gap-2">
                                <dt className="text-slate-500">Exam Dates</dt>
                                <dd className="font-semibold text-slate-800 text-right">
                                    {formData.start_date && formData.end_date
                                        ? `${formData.start_date} → ${formData.end_date}`
                                        : 'Not set'}
                                </dd>
                            </div>
                            <div className="flex items-center justify-between gap-2">
                                <dt className="text-slate-500">Classes</dt>
                                <dd className="font-semibold text-slate-800">
                                    {formData.classes.length} of {classes.length} selected
                                </dd>
                            </div>
                        </dl>

                        <div className="p-3 rounded-xl bg-slate-50 border border-slate-200/70 text-xs text-slate-600 flex items-start gap-2">
                            {formData.exam_kind === 'class_test' ? (
                                <>
                                    <Info className="w-4 h-4 text-blue-500 shrink-0 mt-0.5" />
                                    <span>
                                        <strong>Class Test:</strong> No exam fees will be generated for students.
                                    </span>
                                </>
                            ) : isEdit ? (
                                <>
                                    <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
                                    <span>
                                        Status automatically syncs with your start &amp; end dates unless cancelled.
                                    </span>
                                </>
                            ) : (
                                <>
                                    <Info className="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
                                    <span>
                                        Pending <strong>Exam Fees</strong> will be auto-generated for active students in{' '}
                                        {formData.classes.length} selected class(es).
                                    </span>
                                </>
                            )}
                        </div>

                        <div className="pt-2 space-y-2">
                            <Button
                                type="submit"
                                loading={processing}
                                className="w-full justify-center bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm"
                                icon={<Save className="w-4 h-4" />}
                            >
                                {isEdit ? 'Save Changes' : 'Create & Build Routine'}
                            </Button>
                            {!isEdit && (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    disabled={processing}
                                    className="w-full justify-center"
                                    onClick={() => submitExam('index')}
                                >
                                    Save Exam Only
                                </Button>
                            )}
                            <Button
                                type="button"
                                variant="secondary"
                                className="w-full justify-center"
                                onClick={() => router.visit('/exams')}
                            >
                                Cancel
                            </Button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    );
}
