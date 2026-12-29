import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import DeleteModal from '@/Components/DeleteModal';
import IndexPagination from '@/Components/IndexPagination';
import ComboSelect from '@/Components/ComboSelect';
import {
    Plus,
    Edit,
    Trash2,
    Eye,
    Calendar,
    FileText,
    CheckCircle2,
    Clock,
    AlertCircle,
    BookOpen,
    Trophy,
    Search,
    Ban,
    RotateCcw,
} from 'lucide-react';
import { Exam, PaginatedData, AcademicYear } from '@/types/exam';
import { formatWhen } from '@/utils/datetime';
import {
    ExamStatus,
    STATUS_STYLE_MAP,
    getExamKindLabel,
    getExamTimelineHint,
} from './examUtils';

interface StatusCounts {
    all: number;
    upcoming: number;
    ongoing: number;
    completed: number;
    cancelled: number;
}

interface IndexProps {
    exams: PaginatedData<Exam>;
    filters?: {
        academic_year_id?: string;
        exam_type?: string;
        status?: string;
    };
    academicYears: AcademicYear[];
    statusCounts?: StatusCounts;
}

const STATUS_TABS: { key: '' | ExamStatus; label: string }[] = [
    { key: '', label: 'All' },
    { key: 'upcoming', label: 'Upcoming' },
    { key: 'ongoing', label: 'Ongoing' },
    { key: 'completed', label: 'Completed' },
    { key: 'cancelled', label: 'Cancelled' },
];

export default function Index({ exams, filters, academicYears, statusCounts }: IndexProps) {
    const [academicYearId, setAcademicYearId] = useState(filters?.academic_year_id || '');
    const [examType, setExamType] = useState(filters?.exam_type || '');
    const [statusFilter, setStatusFilter] = useState<string>(filters?.status || '');
    const [searchTerm, setSearchTerm] = useState('');
    const [deleteModal, setDeleteModal] = useState<{ isOpen: boolean; id: number | null; name: string }>({
        isOpen: false,
        id: null,
        name: '',
    });
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (year: string, type: string, status: string) => {
        router.get(
            '/exams',
            {
                academic_year_id: year || undefined,
                exam_type: type || undefined,
                status: status || undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    const handleClearFilters = () => {
        setAcademicYearId('');
        setExamType('');
        setStatusFilter('');
        setSearchTerm('');
        applyFilters('', '', '');
    };

    const handleDeleteConfirm = () => {
        if (!deleteModal.id) return;
        setIsDeleting(true);
        router.delete(`/exams/${deleteModal.id}`, {
            onFinish: () => {
                setIsDeleting(false);
                setDeleteModal({ isOpen: false, id: null, name: '' });
            },
        });
    };

    const data = exams.data ?? [];
    const filteredData = data.filter(
        (e) =>
            !searchTerm ||
            e.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
            (e.academic_year?.name && e.academic_year.name.toLowerCase().includes(searchTerm.toLowerCase()))
    );

    const counts: StatusCounts = statusCounts ?? {
        all: exams.total ?? data.length,
        upcoming: data.filter((e) => e.status === 'upcoming').length,
        ongoing: data.filter((e) => e.status === 'ongoing').length,
        completed: data.filter((e) => e.status === 'completed').length,
        cancelled: data.filter((e) => e.status === 'cancelled').length,
    };

    const hasPagination = Boolean(exams.links && exams.links.length > 3);
    const hasActiveFilters = Boolean(searchTerm || academicYearId || examType || statusFilter);

    const renderStatusIcon = (status: ExamStatus) => {
        switch (status) {
            case 'upcoming':
                return <Clock className="w-3 h-3 text-blue-600" />;
            case 'ongoing':
                return <AlertCircle className="w-3 h-3 text-amber-600" />;
            case 'completed':
                return <CheckCircle2 className="w-3 h-3 text-emerald-600" />;
            case 'cancelled':
                return <Ban className="w-3 h-3 text-rose-600" />;
        }
    };

    return (
        <AuthenticatedLayout>
            <Head title="Examinations" />

            <div className="space-y-6 pb-10">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <div className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200/60 mb-1.5">
                            <Trophy className="w-3.5 h-3.5 text-emerald-600" />
                            <span>Academic Assessments</span>
                        </div>
                        <h1 className="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900">
                            Examinations
                        </h1>
                        <p className="text-sm text-slate-500 mt-0.5">
                            Statuses sync automatically with exam start &amp; end dates
                        </p>
                    </div>
                    <Link href="/exams/create">
                        <Button
                            className="bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm"
                            icon={<Plus className="w-4 h-4" />}
                        >
                            Create Exam
                        </Button>
                    </Link>
                </div>

                {/* Status Summary Cards */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                    <div className="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs">
                        <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                            Total Exams
                        </p>
                        <p className="text-2xl font-bold text-slate-900 mt-1">{counts.all}</p>
                    </div>
                    <div className="bg-white rounded-2xl border border-blue-200/60 p-4 shadow-xs">
                        <p className="text-[11px] font-semibold uppercase tracking-wider text-blue-600">
                            Upcoming
                        </p>
                        <p className="text-2xl font-bold text-slate-900 mt-1">{counts.upcoming}</p>
                    </div>
                    <div className="bg-white rounded-2xl border border-amber-200/60 p-4 shadow-xs">
                        <p className="text-[11px] font-semibold uppercase tracking-wider text-amber-600">
                            Ongoing
                        </p>
                        <p className="text-2xl font-bold text-slate-900 mt-1">{counts.ongoing}</p>
                    </div>
                    <div className="bg-white rounded-2xl border border-emerald-200/60 p-4 shadow-xs">
                        <p className="text-[11px] font-semibold uppercase tracking-wider text-emerald-600">
                            Completed
                        </p>
                        <p className="text-2xl font-bold text-slate-900 mt-1">{counts.completed}</p>
                    </div>
                </div>

                {/* Main Card */}
                <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                    {/* Status Tabs + Filters */}
                    <div className="p-4 border-b border-slate-100 space-y-3">
                        <div className="flex flex-wrap items-center gap-1.5">
                            {STATUS_TABS.map((tab) => {
                                const isActive = statusFilter === tab.key;
                                const count = tab.key === '' ? counts.all : counts[tab.key];
                                return (
                                    <button
                                        key={tab.label}
                                        type="button"
                                        onClick={() => {
                                            setStatusFilter(tab.key);
                                            applyFilters(academicYearId, examType, tab.key);
                                        }}
                                        className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors ${
                                            isActive
                                                ? 'bg-slate-900 text-white shadow-xs'
                                                : 'bg-slate-100/80 text-slate-600 hover:bg-slate-200/70'
                                        }`}
                                    >
                                        <span>{tab.label}</span>
                                        <span
                                            className={`px-1.5 py-0.2 rounded-full text-[10px] ${
                                                isActive
                                                    ? 'bg-white/20 text-white'
                                                    : 'bg-white text-slate-600'
                                            }`}
                                        >
                                            {count}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                            <div className="relative sm:col-span-2">
                                <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                                <input
                                    type="text"
                                    value={searchTerm}
                                    onChange={(e) => setSearchTerm(e.target.value)}
                                    placeholder="Search exam name or year..."
                                    className="w-full pl-9 pr-3 py-2 text-sm bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus:bg-white transition-all"
                                />
                            </div>

                            <ComboSelect
                                size="sm"
                                className="w-44"
                                value={academicYearId !== undefined && academicYearId !== null ? String(academicYearId) : ''}
                                onChange={(val) => {
                                    const next = val ?? '';
                                    setAcademicYearId(next);
                                    applyFilters(next, examType, statusFilter);
                                }}
                                placeholder="All Academic Years"
                                items={academicYears.map((year) => ({
                                    value: String(year.id),
                                    label: year.name,
                                }))}
                            />

                            <div className="flex items-center gap-2">
                                <ComboSelect
                                    size="sm"
                                    className="w-full sm:w-40"
                                    value={examType !== undefined && examType !== null ? String(examType) : ''}
                                    onChange={(val) => {
                                        const next = val ?? '';
                                        setExamType(next);
                                        applyFilters(academicYearId, next, statusFilter);
                                    }}
                                    placeholder="All Types"
                                    items={[
                                        { value: 'first_term', label: 'Semester 1' },
                                        { value: 'mid_term', label: 'Semester 2' },
                                        { value: 'final', label: 'Annual' },
                                        { value: 'test', label: 'Class Test' },
                                        { value: 'practical', label: 'Practical' },
                                    ]}
                                />

                                {hasActiveFilters && (
                                    <button
                                        type="button"
                                        onClick={handleClearFilters}
                                        title="Reset filters"
                                        className="p-2 rounded-xl border border-slate-200 text-slate-500 hover:text-slate-800 hover:bg-slate-50 shrink-0"
                                    >
                                        <RotateCcw className="w-4 h-4" />
                                    </button>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* Table */}
                    <div className="overflow-x-auto">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr>
                                    <th className="px-5 py-3">Examination</th>
                                    <th className="px-4 py-3">Schedule</th>
                                    <th className="px-4 py-3">Classes</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="px-5 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-xs">
                                {filteredData.length > 0 ? (
                                    filteredData.map((exam) => {
                                        const meta =
                                            STATUS_STYLE_MAP[exam.status as ExamStatus] ||
                                            STATUS_STYLE_MAP.upcoming;
                                        const hint = getExamTimelineHint(
                                            exam.start_date,
                                            exam.end_date,
                                            exam.status
                                        );
                                        const classList = exam.classes || [];

                                        return (
                                            <tr
                                                key={exam.id}
                                                className="hover:bg-slate-50/70 transition-colors"
                                            >
                                                <td className="px-5 py-4">
                                                    <Link
                                                        href={`/exams/${exam.id}`}
                                                        className="font-semibold text-slate-900 hover:text-emerald-700 transition-colors"
                                                    >
                                                        {exam.name}
                                                    </Link>
                                                    <div className="flex flex-wrap items-center gap-2 mt-1 text-xs text-slate-500">
                                                        <span className="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-medium">
                                                            {getExamKindLabel(exam)}
                                                        </span>
                                                        <span>
                                                            {exam.academic_year?.name ||
                                                                exam.academicYear?.name ||
                                                                '—'}
                                                        </span>
                                                    </div>
                                                </td>

                                                <td className="px-4 py-4">
                                                    <div className="flex items-center gap-1.5 text-slate-800 font-medium text-xs sm:text-sm">
                                                        <Calendar className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                                        <span>
                                                            {formatWhen(exam.start_date)} –{' '}
                                                            {formatWhen(exam.end_date)}
                                                        </span>
                                                    </div>
                                                    <div className="flex flex-wrap items-center gap-2 mt-1">
                                                        <span className="text-xs text-slate-500">{hint}</span>
                                                        <Link
                                                            href={`/exams/${exam.id}?tab=builder`}
                                                            className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold transition-colors ${
                                                                (exam.schedules_count ?? 0) > 0
                                                                    ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                                                    : 'bg-amber-50 text-amber-700 hover:bg-amber-100'
                                                            }`}
                                                        >
                                                            {(exam.schedules_count ?? 0) > 0
                                                                ? `${exam.schedules_count} papers`
                                                                : 'Build routine →'}
                                                        </Link>
                                                    </div>
                                                </td>

                                                <td className="px-4 py-4">
                                                    {classList.length > 0 ? (
                                                        <div className="flex flex-wrap items-center gap-1">
                                                            {classList.slice(0, 3).map((c) => (
                                                                <span
                                                                    key={c.id}
                                                                    className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-xs font-medium"
                                                                >
                                                                    <BookOpen className="w-3 h-3" />
                                                                    {c.name}
                                                                </span>
                                                            ))}
                                                            {classList.length > 3 && (
                                                                <span className="text-xs text-slate-500 font-medium px-1">
                                                                    +{classList.length - 3} more
                                                                </span>
                                                            )}
                                                        </div>
                                                    ) : (
                                                        <span className="text-xs text-slate-400">
                                                            No classes
                                                        </span>
                                                    )}
                                                </td>

                                                <td className="px-4 py-4">
                                                    <span
                                                        className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border ${meta.badgeClass}`}
                                                    >
                                                        {renderStatusIcon(exam.status as ExamStatus)}
                                                        {meta.label}
                                                    </span>
                                                </td>

                                                <td className="px-5 py-4 text-right">
                                                    <div className="inline-flex items-center justify-end gap-1">
                                                        <Link
                                                            href={`/exams/${exam.id}`}
                                                            className="p-1.5 text-slate-400 hover:text-emerald-600 hover:bg-emerald-50 rounded-lg transition-colors"
                                                            title="View Exam Dashboard"
                                                        >
                                                            <Eye className="w-4 h-4" />
                                                        </Link>
                                                        <Link
                                                            href={`/exams/${exam.id}/edit`}
                                                            className="p-1.5 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors"
                                                            title="Edit Exam"
                                                        >
                                                            <Edit className="w-4 h-4" />
                                                        </Link>
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setDeleteModal({
                                                                    isOpen: true,
                                                                    id: exam.id,
                                                                    name: exam.name,
                                                                })
                                                            }
                                                            className="p-1.5 text-slate-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors"
                                                            title="Delete Exam"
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
                                        <td colSpan={5} className="px-6 py-16 text-center">
                                            <div className="max-w-sm mx-auto space-y-3">
                                                <div className="w-12 h-12 bg-slate-100 rounded-full flex items-center justify-center mx-auto text-slate-400">
                                                    <FileText className="w-6 h-6" />
                                                </div>
                                                <p className="text-sm font-medium text-slate-700">
                                                    No exams found
                                                </p>
                                                <p className="text-xs text-slate-500">
                                                    {hasActiveFilters
                                                        ? 'Try clearing the active filters'
                                                        : 'Create your first exam to begin scheduling routines'}
                                                </p>
                                                {hasActiveFilters ? (
                                                    <Button
                                                        size="sm"
                                                        variant="secondary"
                                                        onClick={handleClearFilters}
                                                    >
                                                        Reset Filters
                                                    </Button>
                                                ) : (
                                                    <Link href="/exams/create">
                                                        <Button
                                                            size="sm"
                                                            icon={<Plus className="w-4 h-4" />}
                                                        >
                                                            Create Exam
                                                        </Button>
                                                    </Link>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {hasPagination && (
                        <div className="p-4 border-t border-slate-100">
                            <IndexPagination
                                links={exams.links!}
                                from={exams.from}
                                to={exams.to}
                                total={exams.total}
                            />
                        </div>
                    )}
                </div>
            </div>

            <DeleteModal
                isOpen={deleteModal.isOpen}
                onClose={() => setDeleteModal({ isOpen: false, id: null, name: '' })}
                onConfirm={handleDeleteConfirm}
                title="Delete Examination"
                message={`Are you sure you want to delete "${deleteModal.name}"? This action will remove associated exam schedules, marks, and student result records.`}
                isDeleting={isDeleting}
            />
        </AuthenticatedLayout>
    );
}
