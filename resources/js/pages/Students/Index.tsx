import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import DeleteModal from '@/Components/DeleteModal';
import IndexPagination from '@/Components/IndexPagination';
import FormPageHeader from '@/Components/FormPageHeader';
import StatusChangeModal, { StatusTarget } from '@/Components/StatusChangeModal';
import ComboSelect from '@/Components/ComboSelect';
import { usePermission } from '@/hooks/usePermission';
import {
    Plus,
    Edit,
    Trash2,
    Eye,
    Users,
    Search,
    Mail,
    Phone,
    Filter,
    GraduationCap,
    RotateCcw,
    UserMinus,
    UserCheck,
    Printer,
    FileSpreadsheet,
} from 'lucide-react';

interface Student {
    id: number;
    admission_number: string;
    roll_number: string;
    first_name: string;
    last_name: string;
    full_name: string;
    email: string;
    phone: string;
    photo: string | null;
    photo_url: string | null;
    status: string;
    status_changed_at?: string | null;
    status_reason?: string | null;
    session_status?: string;
    academic_year?: { name: string };
    school_class?: { name: string };
    section?: { name: string };
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface IndexProps {
    students: {
        data: Student[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from?: number;
        to?: number;
        links?: PaginationLink[];
    };
    filters?: { search?: string; class_id?: string; section_id?: string; academic_year_id?: string; status?: string };
    classes: Array<{ id: number; name: string }>;
    academicYears: Array<{ id: number; name: string; is_current?: boolean }>;
    statusCounts?: { all: number; active: number; inactive: number };
    canToggleStatus?: boolean;
}

const STATUS_BADGE_MAP: Record<string, string> = {
    active: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    passed: 'bg-blue-50 text-blue-700 border-blue-200',
    transferred: 'bg-amber-50 text-amber-700 border-amber-200',
    dropped: 'bg-rose-50 text-rose-700 border-rose-200',
    suspended: 'bg-slate-100 text-slate-700 border-slate-200',
};

const STATUS_LABEL_MAP: Record<string, string> = {
    active: 'Active',
    passed: 'Passed',
    transferred: 'Transferred',
    dropped: 'Dropped',
    suspended: 'Inactive',
};

export default function Index({
    students,
    filters = {},
    classes,
    academicYears,
    statusCounts,
    canToggleStatus = false,
}: IndexProps) {
    const { can, canAny } = usePermission();
    const canCreateStudent = can('create_students');
    const canEditStudent = can('edit_students');
    const canDeleteStudent = can('delete_students');
    const canPromoteStudent = canAny(['promote_students', 'edit_students']);
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [academicYearId, setAcademicYearId] = useState(filters.academic_year_id || '');
    const [classId, setClassId] = useState(filters.class_id || '');
    const [status, setStatus] = useState(filters.status || '');
    const [deleteModal, setDeleteModal] = useState<{ isOpen: boolean; id: number | null; name: string }>({
        isOpen: false,
        id: null,
        name: '',
    });
    const [isDeleting, setIsDeleting] = useState(false);
    const [statusTarget, setStatusTarget] = useState<StatusTarget | null>(null);

    const handleDeleteConfirm = () => {
        if (!deleteModal.id) return;
        setIsDeleting(true);
        router.delete(`/students/${deleteModal.id}`, {
            onFinish: () => {
                setIsDeleting(false);
                setDeleteModal({ isOpen: false, id: null, name: '' });
            },
        });
    };

    const applyFilters = (overrides: Partial<{ search: string; class_id: string; status: string; academic_year_id: string }> = {}) => {
        router.get(
            '/students',
            {
                search: (overrides.search ?? searchTerm) || undefined,
                class_id: (overrides.class_id ?? classId) || undefined,
                status: (overrides.status ?? status) || undefined,
                academic_year_id: (overrides.academic_year_id ?? academicYearId) || undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    const buildExportUrl = (basePath: string) => {
        const params = new URLSearchParams();
        if (searchTerm) params.set('search', searchTerm);
        if (academicYearId) params.set('academic_year_id', academicYearId);
        if (classId) params.set('class_id', classId);
        if (status) params.set('status', status);
        const query = params.toString();
        return query ? `${basePath}?${query}` : basePath;
    };

    const handleReset = () => {
        setSearchTerm('');
        setAcademicYearId('all');
        setClassId('');
        setStatus('');
        router.get('/students', { academic_year_id: 'all' });
    };

    const data = students.data ?? [];
    const counts = statusCounts ?? { all: students.total, active: 0, inactive: 0 };

    return (
        <AuthenticatedLayout>
            <Head title="Students" />

            <div className="space-y-5 pb-10">
                <FormPageHeader
                    badge="Student Directory"
                    title="Students"
                    subtitle="Manage admissions, class enrollment, and student exit records"
                    badges={[{ label: `${students.total} Total`, variant: 'neutral' }]}
                    badgeIcon={<Users className="w-3.5 h-3.5 text-emerald-600" />}
                    actionSlot={
                        <div className="flex flex-wrap items-center gap-2">
                            <a href={buildExportUrl('/students/export/print')} target="_blank" rel="noopener noreferrer">
                                <Button size="sm" variant="secondary" icon={<Printer className="w-3.5 h-3.5" />}>
                                    Print / PDF
                                </Button>
                            </a>
                            <a href={buildExportUrl('/students/export/excel')}>
                                <Button size="sm" variant="secondary" icon={<FileSpreadsheet className="w-3.5 h-3.5" />}>
                                    Excel
                                </Button>
                            </a>
                            {canPromoteStudent && (
                                <Link href="/student-promotions/create">
                                    <Button size="sm" variant="secondary" icon={<GraduationCap className="w-3.5 h-3.5" />}>
                                        Promote
                                    </Button>
                                </Link>
                            )}
                            {canPromoteStudent && (
                                <Link href="/student-promotions">
                                    <Button size="sm" variant="secondary" icon={<GraduationCap className="w-3.5 h-3.5" />}>
                                        Promotions
                                    </Button>
                                </Link>
                            )}
                            {canCreateStudent && (
                                <Link href="/students/create">
                                    <Button
                                        size="sm"
                                        className="bg-emerald-600 hover:bg-emerald-700 text-white"
                                        icon={<Plus className="w-4 h-4" />}
                                    >
                                        Add Student
                                    </Button>
                                </Link>
                            )}
                        </div>
                    }
                />

                {/* Summary Cards */}
                <div className="grid grid-cols-3 gap-3">
                    <div className="bg-white rounded-xl border border-slate-200/80 p-3 shadow-xs">
                        <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                            Total Students
                        </p>
                        <p className="text-base sm:text-lg font-bold text-slate-900 mt-0.5">{counts.all}</p>
                    </div>
                    <div className="bg-white rounded-xl border border-emerald-200/70 p-3 shadow-xs">
                        <p className="text-[10px] font-semibold uppercase tracking-wider text-emerald-600">
                            Active
                        </p>
                        <p className="text-base sm:text-lg font-bold text-slate-900 mt-0.5">{counts.active}</p>
                    </div>
                    <div className="bg-white rounded-xl border border-slate-200/80 p-3 shadow-xs">
                        <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-500">
                            Inactive / Left
                        </p>
                        <p className="text-base sm:text-lg font-bold text-slate-900 mt-0.5">{counts.inactive}</p>
                    </div>
                </div>

                {/* Filters */}
                <div className="bg-white rounded-2xl border border-slate-200/80 p-3.5 shadow-xs">
                    <div className="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-2.5">
                        <div className="relative flex-1 min-w-[200px]">
                            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                type="text"
                                placeholder="Search name, admission no..."
                                value={searchTerm}
                                onChange={(e) => setSearchTerm(e.target.value)}
                                onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                                className="w-full text-xs sm:text-sm pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus:bg-white"
                            />
                        </div>

                        <div className="grid grid-cols-2 sm:flex items-center gap-2">
                            <ComboSelect
                                value={academicYearId && academicYearId !== 'all' ? String(academicYearId) : ''}
                                onChange={(val) => {
                                    const next = val || 'all';
                                    setAcademicYearId(next);
                                    applyFilters({ academic_year_id: next });
                                }}
                                items={academicYears.map((year) => ({
                                    value: String(year.id),
                                    label: `${year.name}${year.is_current ? ' (Current)' : ''}`,
                                }))}
                                placeholder="All Sessions"
                                size="sm"
                                className="col-span-2 sm:w-44"
                            />
                            <ComboSelect
                                value={classId !== undefined && classId !== null ? String(classId) : ''}
                                onChange={(val) => {
                                    const next = val ?? '';
                                    setClassId(next);
                                    applyFilters({ class_id: next });
                                }}
                                items={classes.map((c) => ({
                                    value: String(c.id),
                                    label: c.name,
                                }))}
                                placeholder="All Classes"
                                size="sm"
                                className="sm:w-36"
                            />
                            <ComboSelect
                                value={status !== undefined && status !== null ? String(status) : ''}
                                onChange={(val) => {
                                    const next = val ?? '';
                                    setStatus(next);
                                    applyFilters({ status: next });
                                }}
                                items={[
                                    { value: 'active', label: 'Active' },
                                    { value: 'transferred', label: 'Transferred' },
                                    { value: 'dropped', label: 'Dropped' },
                                    { value: 'suspended', label: 'Inactive' },
                                    { value: 'passed', label: 'Passed' },
                                ]}
                                placeholder="All Status"
                                size="sm"
                                className="sm:w-36"
                            />
                        </div>

                        <div className="flex items-center gap-2">
                            <Button
                                size="sm"
                                variant="secondary"
                                onClick={() => applyFilters()}
                                icon={<Filter className="w-3.5 h-3.5" />}
                            >
                                Filter
                            </Button>
                            {(searchTerm || academicYearId || classId || status) && (
                                <button
                                    type="button"
                                    onClick={handleReset}
                                    title="Reset filters"
                                    className="p-2 rounded-xl border border-slate-200 text-slate-500 hover:text-slate-800 hover:bg-slate-50"
                                >
                                    <RotateCcw className="w-3.5 h-3.5" />
                                </button>
                            )}
                        </div>
                    </div>
                </div>

                {/* Mobile Card View */}
                <div className="block md:hidden space-y-3">
                    {data.length > 0 ? (
                        data.map((student) => (
                            <div
                                key={student.id}
                                className="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs space-y-3"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div className="flex items-center gap-3 min-w-0">
                                        {student.photo_url ? (
                                            <img
                                                src={student.photo_url}
                                                alt=""
                                                className="h-10 w-10 rounded-full object-cover shrink-0 border border-slate-200"
                                            />
                                        ) : (
                                            <div className="h-10 w-10 rounded-full bg-emerald-50 text-emerald-700 flex items-center justify-center text-xs font-bold shrink-0 border border-emerald-200">
                                                {student.full_name?.charAt(0)?.toUpperCase() || '?'}
                                            </div>
                                        )}
                                        <div className="min-w-0">
                                            <Link
                                                href={`/students/${student.id}`}
                                                className="font-semibold text-sm text-slate-900 truncate block hover:text-emerald-700"
                                            >
                                                {student.full_name}
                                            </Link>
                                            <p className="text-xs text-slate-500 truncate">
                                                {student.school_class?.name}
                                                {student.section ? ` · Sec ${student.section.name}` : ''}
                                            </p>
                                        </div>
                                    </div>
                                    <span
                                        className={`px-2 py-0.5 rounded-full text-[11px] font-semibold border shrink-0 ${
                                            STATUS_BADGE_MAP[student.status] ||
                                            'bg-slate-100 text-slate-700 border-slate-200'
                                        }`}
                                    >
                                        {STATUS_LABEL_MAP[student.status] || student.status}
                                    </span>
                                </div>

                                <div className="grid grid-cols-2 gap-2 text-xs text-slate-600 pt-2 border-t border-slate-100">
                                    <div>
                                        <span className="text-slate-400">Adm:</span>{' '}
                                        <span className="font-mono font-medium text-slate-800">
                                            {student.admission_number}
                                        </span>
                                    </div>
                                    <div>
                                        <span className="text-slate-400">Roll:</span>{' '}
                                        <span className="font-mono font-medium text-slate-800">
                                            {student.roll_number || '—'}
                                        </span>
                                    </div>
                                </div>

                                <div className="flex items-center justify-end gap-1.5 pt-2 border-t border-slate-100">
                                    {canToggleStatus && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setStatusTarget({
                                                    id: student.id,
                                                    name: student.full_name,
                                                    currentStatus: student.status,
                                                })
                                            }
                                            className={`inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium rounded-lg border ${
                                                student.status === 'active'
                                                    ? 'text-rose-700 bg-rose-50 border-rose-200'
                                                    : 'text-emerald-700 bg-emerald-50 border-emerald-200'
                                            }`}
                                        >
                                            {student.status === 'active' ? (
                                                <>
                                                    <UserMinus className="w-3 h-3" /> Exit
                                                </>
                                            ) : (
                                                <>
                                                    <UserCheck className="w-3 h-3" /> Status
                                                </>
                                            )}
                                        </button>
                                    )}
                                    <Link
                                        href={`/students/${student.id}`}
                                        className="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-lg"
                                    >
                                        View
                                    </Link>
                                    {canEditStudent && (
                                        <Link
                                            href={`/students/${student.id}/edit`}
                                            className="px-2.5 py-1 text-xs font-medium text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg"
                                        >
                                            Edit
                                        </Link>
                                    )}
                                    {canDeleteStudent && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setDeleteModal({
                                                    isOpen: true,
                                                    id: student.id,
                                                    name: student.full_name,
                                                })
                                            }
                                            className="p-1.5 text-rose-600 bg-rose-50 border border-rose-200 rounded-lg"
                                        >
                                            <Trash2 className="w-3 h-3" />
                                        </button>
                                    )}
                                </div>
                            </div>
                        ))
                    ) : (
                        <div className="bg-white rounded-2xl border border-slate-200/80 p-8 text-center text-sm text-slate-500">
                            No students found.
                        </div>
                    )}
                </div>

                {/* Desktop Table */}
                <div className="hidden md:block bg-white rounded-xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr>
                                    <th className="px-4 py-2.5">Student</th>
                                    <th className="px-4 py-2.5">Adm / Roll</th>
                                    <th className="px-4 py-2.5">Class</th>
                                    <th className="px-4 py-2.5">Contact</th>
                                    <th className="px-4 py-2.5">Status</th>
                                    <th className="px-4 py-2.5 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-xs">
                                {data.length > 0 ? (
                                    data.map((student) => (
                                        <tr
                                            key={student.id}
                                            className="hover:bg-slate-50/70 transition-colors"
                                        >
                                            <td className="px-4 py-3">
                                                <div className="flex items-center gap-3">
                                                    {student.photo_url ? (
                                                        <img
                                                            src={student.photo_url}
                                                            alt=""
                                                            className="h-9 w-9 rounded-full object-cover border border-slate-200 shrink-0"
                                                        />
                                                    ) : (
                                                        <div className="h-9 w-9 rounded-full bg-emerald-50 border border-emerald-200 flex items-center justify-center text-xs font-bold text-emerald-700 shrink-0">
                                                            {student.full_name?.charAt(0)?.toUpperCase() || '?'}
                                                        </div>
                                                    )}
                                                    <div>
                                                        <Link
                                                            href={`/students/${student.id}`}
                                                            className="font-semibold text-slate-900 hover:text-emerald-700 transition-colors"
                                                        >
                                                            {student.full_name}
                                                        </Link>
                                                        {student.academic_year && (
                                                            <p className="text-xs text-slate-500">
                                                                {student.academic_year.name}
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <p className="font-mono font-medium text-slate-800">
                                                    {student.admission_number}
                                                </p>
                                                <p className="text-slate-500">
                                                    Roll: {student.roll_number || '—'}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-slate-700">
                                                <p className="font-medium">
                                                    {student.school_class?.name || '—'}
                                                    {student.section ? ` / ${student.section.name}` : ''}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-slate-600 space-y-0.5">
                                                {student.phone && (
                                                    <div className="flex items-center gap-1">
                                                        <Phone className="w-3 h-3 text-slate-400" />
                                                        {student.phone}
                                                    </div>
                                                )}
                                                {student.email && (
                                                    <div className="flex items-center gap-1 text-slate-500">
                                                        <Mail className="w-3 h-3 text-slate-400" />
                                                        {student.email}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="space-y-0.5">
                                                    <span
                                                        className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border ${
                                                            STATUS_BADGE_MAP[student.status] ||
                                                            'bg-slate-100 text-slate-700 border-slate-200'
                                                        }`}
                                                    >
                                                        {STATUS_LABEL_MAP[student.status] || student.status}
                                                    </span>
                                                    {student.status !== 'active' && student.status_changed_at && (
                                                        <p className="text-[11px] text-slate-500">
                                                            {student.status_changed_at}
                                                        </p>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="inline-flex items-center justify-end gap-1">
                                                    {canToggleStatus && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setStatusTarget({
                                                                    id: student.id,
                                                                    name: student.full_name,
                                                                    currentStatus: student.status,
                                                                })
                                                            }
                                                            title={
                                                                student.status === 'active'
                                                                    ? 'Record Exit / Deactivate'
                                                                    : 'Update / Reactivate Status'
                                                            }
                                                            className={`inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs font-medium border transition-colors ${
                                                                student.status === 'active'
                                                                    ? 'text-rose-700 bg-rose-50/70 border-rose-200 hover:bg-rose-100'
                                                                    : 'text-emerald-700 bg-emerald-50/70 border-emerald-200 hover:bg-emerald-100'
                                                            }`}
                                                        >
                                                            {student.status === 'active' ? (
                                                                <>
                                                                    <UserMinus className="w-3.5 h-3.5" />
                                                                    Exit
                                                                </>
                                                            ) : (
                                                                <>
                                                                    <UserCheck className="w-3.5 h-3.5" />
                                                                    Status
                                                                </>
                                                            )}
                                                        </button>
                                                    )}
                                                    <Link
                                                        href={`/students/${student.id}`}
                                                        className="p-1.5 text-slate-400 hover:text-emerald-600 hover:bg-emerald-50 rounded-lg transition-colors"
                                                        title="View Profile"
                                                    >
                                                        <Eye className="w-4 h-4" />
                                                    </Link>
                                                    {canEditStudent && (
                                                        <Link
                                                            href={`/students/${student.id}/edit`}
                                                            className="p-1.5 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors"
                                                            title="Edit Student"
                                                        >
                                                            <Edit className="w-4 h-4" />
                                                        </Link>
                                                    )}
                                                    {canDeleteStudent && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setDeleteModal({
                                                                    isOpen: true,
                                                                    id: student.id,
                                                                    name: student.full_name,
                                                                })
                                                            }
                                                            className="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors"
                                                            title="Delete Student"
                                                        >
                                                            <Trash2 className="w-4 h-4" />
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td colSpan={6} className="px-4 py-12 text-center text-sm text-slate-500">
                                            No students found.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <IndexPagination
                        links={students.links ?? []}
                        from={students.from}
                        to={students.to}
                        total={students.total}
                        lastPage={students.last_page}
                    />
                </div>

                {/* Mobile Pagination */}
                <div className="block md:hidden bg-white rounded-2xl border border-slate-200/80 overflow-hidden">
                    <IndexPagination
                        links={students.links ?? []}
                        from={students.from}
                        to={students.to}
                        total={students.total}
                        lastPage={students.last_page}
                    />
                </div>
            </div>

            <StatusChangeModal
                isOpen={Boolean(statusTarget)}
                onClose={() => setStatusTarget(null)}
                entityKind="student"
                target={statusTarget}
            />

            <DeleteModal
                isOpen={deleteModal.isOpen}
                onClose={() => setDeleteModal({ isOpen: false, id: null, name: '' })}
                onConfirm={handleDeleteConfirm}
                title="Delete Student"
                message="Are you sure you want to delete this student? All associated data will be permanently removed."
                itemName={deleteModal.name}
                isDeleting={isDeleting}
            />
        </AuthenticatedLayout>
    );
}
