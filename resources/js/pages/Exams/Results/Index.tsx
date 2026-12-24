import React, { FormEvent, useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import DeleteModal from '@/Components/DeleteModal';
import IndexPagination from '@/Components/IndexPagination';
import FormPageHeader from '@/Components/FormPageHeader';
import Modal from '@/Components/Modal';
import {
    Trophy,
    Eye,
    CheckCircle2,
    XCircle,
    Search,
    Trash2,
    Send,
    Calculator,
    BarChart3,
    Printer,
    RotateCcw,
    ShieldCheck,
    LockOpen,
    X,
    FileSpreadsheet,
} from 'lucide-react';
import { Result, PaginatedData, Exam, SchoolClass } from '@/types/exam';

interface SectionItem {
    id: number;
    name: string;
    class_id: number;
}

interface CohortStats {
    total: number;
    passed: number;
    failed: number;
    published: number;
    draft: number;
    avg_percentage: number;
}

interface WorkflowState {
    marks_count: number;
    verified_marks_count: number;
    generated_count: number;
    published_count: number;
}

interface IndexProps {
    results: PaginatedData<Result>;
    filters?: {
        exam_id?: string;
        class_id?: string;
        section_id?: string;
        search?: string;
        status_tab?: string;
    };
    exams: Exam[];
    classes: SchoolClass[];
    sections?: SectionItem[];
    stats?: CohortStats;
    workflow?: WorkflowState | null;
}

export default function Index({
    results,
    filters = {},
    exams,
    classes,
    sections = [],
    stats,
    workflow,
}: IndexProps) {
    const [examId, setExamId] = useState<string>(filters.exam_id?.toString() || '');
    const [classId, setClassId] = useState<string>(filters.class_id?.toString() || '');
    const [sectionId, setSectionId] = useState<string>(filters.section_id?.toString() || '');
    const [statusTab, setStatusTab] = useState<string>(filters.status_tab || 'all');
    const [searchTerm, setSearchTerm] = useState<string>(filters.search || '');

    const [deleteModal, setDeleteModal] = useState<{ isOpen: boolean; id: number | null; name: string }>({
        isOpen: false,
        id: null,
        name: '',
    });
    const [isDeleting, setIsDeleting] = useState(false);
    const [pendingAction, setPendingAction] = useState<
        'verify' | 'generate' | 'publish' | 'unpublish' | null
    >(null);
    const [modalExamId, setModalExamId] = useState<string>('');
    const [modalClassId, setModalClassId] = useState<string>('');
    const [modalError, setModalError] = useState<string>('');
    const [isActionRunning, setIsActionRunning] = useState(false);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [isBulkUnpublishing, setIsBulkUnpublishing] = useState(false);

    const availableSections = useMemo(
        () => sections.filter((s) => s.class_id.toString() === classId),
        [sections, classId]
    );

    const applyFilters = (
        overrides: Partial<{
            exam_id: string;
            class_id: string;
            section_id: string;
            search: string;
            status_tab: string;
        }> = {}
    ) => {
        const nextExam = overrides.exam_id ?? examId;
        const nextClass = overrides.class_id ?? classId;
        const nextSection = overrides.section_id ?? sectionId;
        const nextSearch = overrides.search ?? searchTerm;
        const nextTab = overrides.status_tab ?? statusTab;

        router.get(
            '/results',
            {
                exam_id: nextExam || undefined,
                class_id: nextClass || undefined,
                section_id: nextSection || undefined,
                search: nextSearch || undefined,
                status_tab: nextTab !== 'all' ? nextTab : undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    const isFirstRender = useRef(true);
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }
        const timer = setTimeout(() => {
            applyFilters();
        }, 300);
        return () => clearTimeout(timer);
    }, [searchTerm]);

    const handleResetFilters = () => {
        setExamId('');
        setClassId('');
        setSectionId('');
        setStatusTab('all');
        setSearchTerm('');
        router.get('/results');
    };

    const openActionModal = (action: 'verify' | 'generate' | 'publish' | 'unpublish') => {
        setModalExamId(examId || (action === 'unpublish' ? 'all' : ''));
        setModalClassId(classId || (action === 'unpublish' ? 'all' : ''));
        setModalError('');
        setPendingAction(action);
    };

    const handleUnpublishSingle = (resultId: number) => {
        router.post(
            '/results/unpublish',
            { result_id: resultId },
            { preserveScroll: true }
        );
    };

    const handleUnpublishSelected = () => {
        if (selectedIds.length === 0) return;
        setIsBulkUnpublishing(true);
        router.post(
            '/results/unpublish',
            { result_ids: selectedIds },
            {
                preserveScroll: true,
                onSuccess: () => setSelectedIds([]),
                onFinish: () => setIsBulkUnpublishing(false),
            }
        );
    };

    const confirmPendingAction = (e: FormEvent) => {
        e.preventDefault();
        if (!pendingAction || !modalExamId || !modalClassId) return;
        setIsActionRunning(true);
        setModalError('');

        const endpointMap = {
            verify: '/marks/verify',
            generate: '/results/generate',
            publish: '/results/publish',
            unpublish: '/results/unpublish',
        };

        router.post(
            endpointMap[pendingAction],
            { exam_id: modalExamId, class_id: modalClassId },
            {
                preserveScroll: true,
                onError: (errs) => {
                    const first = Object.values(errs)[0];
                    setModalError(first ? String(first) : 'Action failed. Please try again.');
                    setIsActionRunning(false);
                },
                onSuccess: () => {
                    setIsActionRunning(false);
                    setPendingAction(null);
                },
                onFinish: () => {
                    setIsActionRunning(false);
                },
            }
        );
    };

    const handleDeleteConfirm = () => {
        if (!deleteModal.id) return;
        setIsDeleting(true);
        router.delete(`/results/${deleteModal.id}`, {
            onFinish: () => {
                setIsDeleting(false);
                setDeleteModal({ isOpen: false, id: null, name: '' });
            },
        });
    };

    const data = results.data ?? [];
    const publishedRows = useMemo(
        () => data.filter((r: any) => Boolean(r.is_published)),
        [data]
    );
    const allPublishedSelected =
        publishedRows.length > 0 && publishedRows.every((r: any) => selectedIds.includes(r.id));

    useEffect(() => {
        setSelectedIds([]);
    }, [results.data]);

    const toggleSelectAllPublished = () => {
        if (allPublishedSelected) {
            setSelectedIds([]);
        } else {
            setSelectedIds(publishedRows.map((r: any) => r.id));
        }
    };

    const toggleSelectRow = (id: number) => {
        setSelectedIds((prev) =>
            prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
        );
    };
    const cohort: CohortStats = stats ?? {
        total: results.total ?? data.length,
        passed: data.filter((r) => r.result_status === 'pass').length,
        failed: data.filter((r) => r.result_status !== 'pass').length,
        published: data.filter((r) => r.is_published).length,
        draft: data.filter((r) => !r.is_published).length,
        avg_percentage: 0,
    };

    const passRate = cohort.total > 0 ? Math.round((cohort.passed / cohort.total) * 100) : 0;
    const hasPagination = Boolean(results.links && results.links.length > 3);
    const hasActiveFilters = Boolean(
        examId || classId || sectionId || searchTerm || statusTab !== 'all'
    );

    const tabulationUrl =
        examId && classId
            ? `/results/tabulation?exam_id=${examId}&class_id=${classId}${sectionId ? `&section_id=${sectionId}` : ''}`
            : '/results/tabulation';

    return (
        <AuthenticatedLayout>
            <Head title="Exam Results & Merit List" />

            <div className="space-y-4 pb-10">
                <FormPageHeader
                    badge="Result Processing"
                    title="Exam Results & Merit List"
                    subtitle="Verify marks, generate class merit positions, and publish student report cards"
                    badgeIcon={<Trophy className="w-3.5 h-3.5 text-emerald-600" />}
                    actionSlot={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                size="sm"
                                variant="secondary"
                                onClick={() => openActionModal('verify')}
                                icon={<ShieldCheck className="w-3.5 h-3.5 text-blue-600" />}
                            >
                                Verify Marks
                            </Button>
                            <Button
                                size="sm"
                                variant="secondary"
                                onClick={() => openActionModal('generate')}
                                icon={<Calculator className="w-3.5 h-3.5 text-amber-600" />}
                            >
                                Generate Results
                            </Button>
                            <Button
                                size="sm"
                                className="bg-emerald-600 hover:bg-emerald-700 text-white"
                                onClick={() => openActionModal('publish')}
                                icon={<Send className="w-3.5 h-3.5" />}
                            >
                                Publish
                            </Button>
                            {cohort.published > 0 && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => openActionModal('unpublish')}
                                    icon={<LockOpen className="w-3.5 h-3.5 text-rose-600" />}
                                >
                                    Unpublish
                                </Button>
                            )}
                            <Link href={tabulationUrl}>
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    icon={<FileSpreadsheet className="w-3.5 h-3.5" />}
                                >
                                    Tabulation
                                </Button>
                            </Link>
                        </div>
                    }
                />

                {/* Cohort Summary Cards */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white rounded-xl border border-slate-200/80 p-3 shadow-xs flex items-center justify-between">
                        <div>
                            <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                                Total Evaluated
                            </p>
                            <p className="text-base sm:text-lg font-bold text-slate-900 mt-0.5">
                                {cohort.total}
                            </p>
                        </div>
                        <div className="p-2 rounded-lg bg-emerald-50 text-emerald-600">
                            <Trophy className="w-4 h-4" />
                        </div>
                    </div>

                    <div className="bg-white rounded-xl border border-emerald-200/70 p-3 shadow-xs flex items-center justify-between">
                        <div>
                            <p className="text-[10px] font-semibold uppercase tracking-wider text-emerald-600">
                                Pass Rate
                            </p>
                            <p className="text-base sm:text-lg font-bold text-slate-900 mt-0.5">
                                {passRate}%{' '}
                                <span className="text-xs font-normal text-slate-500">
                                    ({cohort.passed})
                                </span>
                            </p>
                        </div>
                        <div className="p-2 rounded-lg bg-teal-50 text-teal-600">
                            <CheckCircle2 className="w-4 h-4" />
                        </div>
                    </div>

                    <div className="bg-white rounded-xl border border-slate-200/80 p-3 shadow-xs flex items-center justify-between">
                        <div>
                            <p className="text-[10px] font-semibold uppercase tracking-wider text-rose-600">
                                Failed
                            </p>
                            <p className="text-base sm:text-lg font-bold text-slate-900 mt-0.5">
                                {cohort.failed}
                            </p>
                        </div>
                        <div className="p-2 rounded-lg bg-rose-50 text-rose-600">
                            <XCircle className="w-4 h-4" />
                        </div>
                    </div>

                    <div className="bg-white rounded-xl border border-slate-200/80 p-3 shadow-xs flex items-center justify-between">
                        <div>
                            <p className="text-[10px] font-semibold uppercase tracking-wider text-blue-600">
                                Avg Score
                            </p>
                            <p className="text-base sm:text-lg font-bold text-slate-900 mt-0.5">
                                {cohort.avg_percentage}%
                            </p>
                        </div>
                        <div className="p-2 rounded-lg bg-blue-50 text-blue-600">
                            <BarChart3 className="w-4 h-4" />
                        </div>
                    </div>
                </div>

                {/* Main Table Card */}
                <div className="bg-white rounded-xl border border-slate-200/80 shadow-xs overflow-hidden">
                    {/* Status Tabs + Filter Row */}
                    <div className="p-3.5 border-b border-slate-100 space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-1.5">
                                {[
                                    { key: 'all', label: 'All', count: cohort.total },
                                    { key: 'passed', label: 'Passed', count: cohort.passed },
                                    { key: 'failed', label: 'Failed', count: cohort.failed },
                                    { key: 'published', label: 'Published', count: cohort.published },
                                    { key: 'draft', label: 'Draft', count: cohort.draft },
                                ].map((tab) => {
                                    const isActive = statusTab === tab.key;
                                    return (
                                        <button
                                            key={tab.key}
                                            type="button"
                                            onClick={() => {
                                                setStatusTab(tab.key);
                                                applyFilters({ status_tab: tab.key });
                                            }}
                                            className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold transition-colors ${
                                                isActive
                                                    ? 'bg-slate-900 text-white'
                                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200/70'
                                            }`}
                                        >
                                            <span>{tab.label}</span>
                                            <span
                                                className={`px-1.5 rounded-full text-[10px] ${
                                                    isActive ? 'bg-white/20 text-white' : 'bg-white text-slate-600'
                                                }`}
                                            >
                                                {tab.count}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>

                            {statusTab === 'published' && cohort.published > 0 && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => openActionModal('unpublish')}
                                    className="border-rose-200 text-rose-700 hover:bg-rose-50"
                                    icon={<LockOpen className="w-3.5 h-3.5 text-rose-600" />}
                                >
                                    Unpublish All ({cohort.published})
                                </Button>
                            )}
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5">
                            <div className="relative lg:col-span-2">
                                <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={searchTerm}
                                    onChange={(e) => setSearchTerm(e.target.value)}
                                    placeholder="Search by student name, roll, or adm no..."
                                    className="w-full pl-8 pr-7 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus:bg-white"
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

                            <select
                                value={examId}
                                onChange={(e) => {
                                    setExamId(e.target.value);
                                    applyFilters({ exam_id: e.target.value });
                                }}
                                className="px-2.5 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                            >
                                <option value="">All Examinations</option>
                                {exams.map((ex) => (
                                    <option key={ex.id} value={ex.id}>
                                        {ex.name}
                                    </option>
                                ))}
                            </select>

                            <select
                                value={classId}
                                onChange={(e) => {
                                    const nextClass = e.target.value;
                                    setClassId(nextClass);
                                    setSectionId('');
                                    applyFilters({ class_id: nextClass, section_id: '' });
                                }}
                                className="px-2.5 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                            >
                                <option value="">All Classes</option>
                                {classes.map((cls) => (
                                    <option key={cls.id} value={cls.id}>
                                        {cls.name}
                                    </option>
                                ))}
                            </select>

                            <div className="flex items-center gap-2">
                                <select
                                    value={sectionId}
                                    disabled={availableSections.length === 0}
                                    onChange={(e) => {
                                        setSectionId(e.target.value);
                                        applyFilters({ section_id: e.target.value });
                                    }}
                                    className="w-full px-2.5 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 disabled:opacity-50"
                                >
                                    <option value="">All Sections</option>
                                    {availableSections.map((sec) => (
                                        <option key={sec.id} value={sec.id}>
                                            {sec.name}
                                        </option>
                                    ))}
                                </select>

                                {hasActiveFilters && (
                                    <button
                                        type="button"
                                        onClick={handleResetFilters}
                                        title="Reset filters"
                                        className="p-1.5 rounded-lg border border-slate-200 text-slate-500 hover:text-slate-800 hover:bg-slate-50 shrink-0"
                                    >
                                        <RotateCcw className="w-3.5 h-3.5" />
                                    </button>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* Multi-select Action Bar */}
                    {selectedIds.length > 0 && (
                        <div className="px-4 py-2.5 bg-rose-50/80 border-b border-rose-200 flex flex-wrap items-center justify-between gap-2">
                            <span className="text-xs font-semibold text-rose-800">
                                {selectedIds.length} published result{selectedIds.length > 1 ? 's' : ''} selected
                            </span>
                            <div className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    disabled={isBulkUnpublishing}
                                    onClick={() => setSelectedIds([])}
                                >
                                    Clear
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    loading={isBulkUnpublishing}
                                    onClick={handleUnpublishSelected}
                                    className="bg-rose-600 hover:bg-rose-700 text-white"
                                    icon={<LockOpen className="w-3.5 h-3.5" />}
                                >
                                    Unpublish Selected ({selectedIds.length})
                                </Button>
                            </div>
                        </div>
                    )}

                    {/* Results Table */}
                    <div className="overflow-x-auto">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr>
                                    <th className="pl-4 pr-2 py-2.5 w-8">
                                        <input
                                            type="checkbox"
                                            checked={allPublishedSelected}
                                            disabled={publishedRows.length === 0}
                                            onChange={toggleSelectAllPublished}
                                            title="Select all published results on this page"
                                            className="w-3.5 h-3.5 text-rose-600 border-slate-300 rounded focus:ring-rose-500 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                                        />
                                    </th>
                                    <th className="px-4 py-2.5">Rank</th>
                                    <th className="px-4 py-2.5">Student</th>
                                    <th className="px-4 py-2.5">Exam &amp; Class</th>
                                    <th className="px-4 py-2.5">Marks</th>
                                    <th className="px-4 py-2.5">GPA / Grade</th>
                                    <th className="px-4 py-2.5">Result</th>
                                    <th className="px-4 py-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-xs">
                                {data.length > 0 ? (
                                    data.map((res: any) => {
                                        const pos = res.class_position;
                                        const studentName =
                                            res.student?.user?.name ||
                                            res.student?.full_name ||
                                            'Student';

                                        return (
                                            <tr key={res.id} className="hover:bg-slate-50/70">
                                                <td className="pl-4 pr-2 py-2.5">
                                                    <input
                                                        type="checkbox"
                                                        checked={selectedIds.includes(res.id)}
                                                        disabled={!res.is_published}
                                                        onChange={() => toggleSelectRow(res.id)}
                                                        title={
                                                            res.is_published
                                                                ? 'Select to unpublish'
                                                                : 'Already in draft'
                                                        }
                                                        className="w-3.5 h-3.5 text-rose-600 border-slate-300 rounded focus:ring-rose-500 cursor-pointer disabled:opacity-30 disabled:cursor-not-allowed"
                                                    />
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    {pos ? (
                                                        <span
                                                            className={`inline-flex items-center justify-center w-7 h-7 rounded-full text-xs font-bold border ${
                                                                pos === 1
                                                                    ? 'bg-amber-50 text-amber-700 border-amber-300'
                                                                    : pos === 2
                                                                      ? 'bg-slate-100 text-slate-700 border-slate-300'
                                                                      : pos === 3
                                                                        ? 'bg-orange-50 text-orange-700 border-orange-300'
                                                                        : 'bg-white text-slate-700 border-slate-200'
                                                            }`}
                                                        >
                                                            #{pos}
                                                        </span>
                                                    ) : (
                                                        <span className="text-slate-400">—</span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <p className="font-semibold text-slate-900">
                                                        {studentName}
                                                    </p>
                                                    <p className="text-[11px] text-slate-500 font-mono">
                                                        Roll: {res.student?.roll_number || '—'} · Adm:{' '}
                                                        {res.student?.admission_number || '—'}
                                                    </p>
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <p className="font-medium text-slate-800">
                                                        {res.exam?.name || '—'}
                                                    </p>
                                                    <p className="text-[11px] text-slate-500">
                                                        {res.school_class?.name || res.schoolClass?.name || '—'}
                                                        {res.student?.section?.name
                                                            ? ` · Sec ${res.student.section.name}`
                                                            : ''}
                                                    </p>
                                                </td>
                                                <td className="px-4 py-2.5 font-mono">
                                                    <p className="font-semibold text-slate-900">
                                                        {res.obtained_marks} / {res.total_marks}
                                                    </p>
                                                    <p className="text-[11px] text-slate-500">
                                                        {res.percentage}%
                                                    </p>
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <span className="font-bold text-slate-900 mr-1.5 font-mono">
                                                        {res.gpa !== null && res.gpa !== undefined
                                                            ? Number(res.gpa).toFixed(2)
                                                            : '—'}
                                                    </span>
                                                    <span
                                                        className={`px-2 py-0.5 rounded-md font-semibold border ${
                                                            res.grade === 'F'
                                                                ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                                : res.grade === 'A+'
                                                                  ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                                  : 'bg-slate-100 text-slate-700 border-slate-200'
                                                        }`}
                                                    >
                                                        {res.grade || '—'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span
                                                            className={`px-2 py-0.5 rounded-full text-[11px] font-semibold border capitalize ${
                                                                res.result_status === 'pass'
                                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                                    : 'bg-rose-50 text-rose-700 border-rose-200'
                                                            }`}
                                                        >
                                                            {res.result_status}
                                                        </span>
                                                        <span
                                                            className={`px-2 py-0.5 rounded-full text-[10px] font-semibold border ${
                                                                res.is_published
                                                                    ? 'bg-blue-50 text-blue-700 border-blue-200'
                                                                    : 'bg-amber-50 text-amber-700 border-amber-200'
                                                            }`}
                                                        >
                                                            {res.is_published ? 'Published' : 'Draft'}
                                                        </span>
                                                    </div>
                                                    {res.result_status !== 'pass' && res.remarks && (
                                                        <p className="text-[11px] text-rose-600 mt-1 max-w-[220px] truncate" title={res.remarks}>
                                                            {res.remarks}
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-4 py-2.5 text-right">
                                                    <div className="inline-flex items-center justify-end gap-1">
                                                        <Link
                                                            href={`/results/${res.id}`}
                                                            className="p-1.5 text-slate-400 hover:text-emerald-600 hover:bg-emerald-50 rounded-lg transition-colors"
                                                            title="View Marksheet"
                                                        >
                                                            <Eye className="w-4 h-4" />
                                                        </Link>
                                                        <a
                                                            href={`/results/${res.id}/print`}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="p-1.5 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors"
                                                            title="Print Marksheet"
                                                        >
                                                            <Printer className="w-4 h-4" />
                                                        </a>
                                                        {res.is_published && (
                                                            <button
                                                                type="button"
                                                                onClick={() => handleUnpublishSingle(res.id)}
                                                                className="p-1.5 text-slate-400 hover:text-amber-600 hover:bg-amber-50 rounded-lg transition-colors"
                                                                title="Unpublish Result"
                                                            >
                                                                <LockOpen className="w-4 h-4" />
                                                            </button>
                                                        )}
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setDeleteModal({
                                                                    isOpen: true,
                                                                    id: res.id,
                                                                    name: studentName,
                                                                })
                                                            }
                                                            className="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors"
                                                            title="Delete Result"
                                                        >
                                                            <Trash2 className="w-4 h-4" />
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })
                                ) : (
                                    <tr>
                                        <td colSpan={8} className="px-4 py-12 text-center text-slate-500">
                                            No results found. Click <strong>Generate Results</strong> above to process marks for a class.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {hasPagination && (
                        <div className="p-3 border-t border-slate-100">
                            <IndexPagination
                                links={results.links!}
                                from={results.from}
                                to={results.to}
                                total={results.total}
                            />
                        </div>
                    )}
                </div>
            </div>

            {/* Workflow Confirmation Modal */}
            <Modal
                show={Boolean(pendingAction)}
                onClose={() => !isActionRunning && setPendingAction(null)}
                title={
                    pendingAction === 'verify'
                        ? 'Verify Entered Marks'
                        : pendingAction === 'generate'
                          ? 'Generate Class Results'
                          : pendingAction === 'publish'
                            ? 'Publish Exam Results'
                            : 'Unpublish Exam Results'
                }
            >
                <form onSubmit={confirmPendingAction} className="space-y-4 text-xs text-slate-600">
                    <p>
                        {pendingAction === 'verify' &&
                            'Select the Examination and Class to mark all entered scores as verified.'}
                        {pendingAction === 'generate' &&
                            'Select the Examination and Class to calculate GPA, grades, pass/fail status, and merit positions.'}
                        {pendingAction === 'publish' &&
                            'Select the Examination and Class to publish report cards to Student & Parent portals.'}
                        {pendingAction === 'unpublish' &&
                            'Select the Examination and Class to revert published results back to Draft.'}
                    </p>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                                Examination <span className="text-rose-500">*</span>
                            </label>
                            <select
                                value={modalExamId}
                                onChange={(e) => setModalExamId(e.target.value)}
                                required
                                className="w-full px-3 py-2 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                            >
                                <option value="">Select Examination</option>
                                {pendingAction === 'unpublish' && (
                                    <option value="all">All Examinations</option>
                                )}
                                {exams.map((ex) => (
                                    <option key={ex.id} value={ex.id}>
                                        {ex.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                                Class <span className="text-rose-500">*</span>
                            </label>
                            <select
                                value={modalClassId}
                                onChange={(e) => setModalClassId(e.target.value)}
                                required
                                className="w-full px-3 py-2 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                            >
                                <option value="">Select Class</option>
                                <option value="all">All Classes</option>
                                {classes.map((cls) => (
                                    <option key={cls.id} value={cls.id}>
                                        {cls.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>

                    {modalError && (
                        <p className="text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-3 py-2">
                            {modalError}
                        </p>
                    )}

                    <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <Button
                            type="button"
                            size="sm"
                            variant="secondary"
                            disabled={isActionRunning}
                            onClick={() => setPendingAction(null)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            loading={isActionRunning}
                            disabled={!modalExamId || !modalClassId}
                            className={
                                pendingAction === 'unpublish'
                                    ? 'bg-rose-600 hover:bg-rose-700 text-white'
                                    : 'bg-emerald-600 hover:bg-emerald-700 text-white'
                            }
                        >
                            Confirm
                        </Button>
                    </div>
                </form>
            </Modal>

            <DeleteModal
                isOpen={deleteModal.isOpen}
                onClose={() => setDeleteModal({ isOpen: false, id: null, name: '' })}
                onConfirm={handleDeleteConfirm}
                title="Delete Result Record"
                message={`Are you sure you want to delete the result record for "${deleteModal.name}"?`}
                isDeleting={isDeleting}
            />
        </AuthenticatedLayout>
    );
}
