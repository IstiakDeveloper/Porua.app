import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import IndexPagination from '@/Components/IndexPagination';
import DeleteModal from '@/Components/DeleteModal';
import FormPageHeader from '@/Components/FormPageHeader';
import StatusChangeModal, { StatusTarget } from '@/Components/StatusChangeModal';
import ComboSelect from '@/Components/ComboSelect';
import {
    Plus,
    Edit,
    Trash2,
    Eye,
    Users,
    Search,
    BookOpen,
    Calendar,
    Filter,
    RotateCcw,
    UserMinus,
    UserCheck,
} from 'lucide-react';

interface Teacher {
    id: number;
    employee_id: string;
    first_name: string;
    last_name: string;
    full_name: string;
    email: string;
    phone: string;
    qualification: string;
    experience_years: number;
    status: string;
    leaving_date?: string | null;
    leaving_reason?: string | null;
    photo: string | null;
    subjects_count: number;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface IndexProps {
    teachers: {
        data: Teacher[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from?: number;
        to?: number;
        links?: PaginationLink[];
    };
    filters?: { search?: string; status?: string };
    statusCounts?: { all: number; active: number; inactive: number };
    canToggleStatus?: boolean;
}

const STATUS_BADGE_MAP: Record<string, string> = {
    active: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    inactive: 'bg-slate-100 text-slate-700 border-slate-200',
    resigned: 'bg-amber-50 text-amber-700 border-amber-200',
    retired: 'bg-indigo-50 text-indigo-700 border-indigo-200',
};

const STATUS_LABEL_MAP: Record<string, string> = {
    active: 'Active',
    inactive: 'Inactive',
    resigned: 'Resigned',
    retired: 'Retired',
};

export default function Index({
    teachers,
    filters = {},
    statusCounts,
    canToggleStatus = false,
}: IndexProps) {
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || '');
    const [imageErrors, setImageErrors] = useState<Record<number, boolean>>({});
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedTeacher, setSelectedTeacher] = useState<Teacher | null>(null);
    const [statusTarget, setStatusTarget] = useState<StatusTarget | null>(null);

    const openDeleteModal = (t: Teacher) => {
        setSelectedTeacher(t);
        setDeleteModalOpen(true);
    };

    const handleExecuteDelete = () => {
        if (!selectedTeacher) return;
        router.delete(`/teachers/${selectedTeacher.id}`, {
            onSuccess: () => setDeleteModalOpen(false),
        });
    };

    const applyFilters = (nextSearch = searchTerm, nextStatus = statusFilter) => {
        router.get(
            '/teachers',
            {
                search: nextSearch || undefined,
                status: nextStatus || undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    const handleReset = () => {
        setSearchTerm('');
        setStatusFilter('');
        router.get('/teachers');
    };

    const getPhotoUrl = (photo: string | null) => {
        if (!photo) return null;
        if (photo.startsWith('http')) return photo;
        if (photo.startsWith('storage/')) return `/${photo}`;
        return `/storage/${photo}`;
    };

    const data = teachers.data || [];
    const counts = statusCounts ?? { all: teachers.total, active: 0, inactive: 0 };

    return (
        <AuthenticatedLayout>
            <Head title="Teachers" />

            <div className="space-y-5 pb-10">
                <FormPageHeader
                    badge="Faculty Directory"
                    title="Teachers"
                    subtitle="Manage teaching staff, subject allocations, and exit records"
                    badges={[{ label: `${teachers.total} Faculty`, variant: 'neutral' }]}
                    badgeIcon={<Users className="w-3.5 h-3.5 text-emerald-600" />}
                    actionSlot={
                        <div className="flex flex-wrap items-center gap-2">
                            <Link href="/teachers/subjects">
                                <Button size="sm" variant="secondary" icon={<BookOpen className="w-3.5 h-3.5" />}>
                                    Subjects
                                </Button>
                            </Link>
                            <Link href="/teachers/subjects/schedule">
                                <Button size="sm" variant="secondary" icon={<Calendar className="w-3.5 h-3.5" />}>
                                    Timetable
                                </Button>
                            </Link>
                            <Link href="/teachers/create">
                                <Button
                                    size="sm"
                                    className="bg-emerald-600 hover:bg-emerald-700 text-white"
                                    icon={<Plus className="w-4 h-4" />}
                                >
                                    Add Teacher
                                </Button>
                            </Link>
                        </div>
                    }
                />

                {/* Summary Cards */}
                <div className="grid grid-cols-3 gap-3">
                    <div className="bg-white rounded-xl border border-slate-200/80 p-3 shadow-xs">
                        <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                            Total Teachers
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
                    <div className="flex flex-wrap items-center gap-2.5">
                        <div className="relative flex-1 min-w-[200px]">
                            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                type="text"
                                placeholder="Search name, email, employee ID..."
                                value={searchTerm}
                                onChange={(e) => setSearchTerm(e.target.value)}
                                onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                                className="w-full text-xs sm:text-sm py-2 pl-9 pr-3 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 focus:bg-white"
                            />
                        </div>

                        <ComboSelect
                            size="sm"
                            value={statusFilter !== undefined && statusFilter !== null ? String(statusFilter) : ''}
                            onChange={(val) => {
                                const next = val ?? '';
                                setStatusFilter(next);
                                applyFilters(searchTerm, next);
                            }}
                            placeholder="All Status"
                            className="w-full sm:w-40"
                            items={[
                                { value: 'active', label: 'Active' },
                                { value: 'resigned', label: 'Resigned' },
                                { value: 'retired', label: 'Retired' },
                                { value: 'inactive', label: 'Inactive' },
                            ]}
                        />

                        <Button
                            size="sm"
                            variant="secondary"
                            onClick={() => applyFilters()}
                            icon={<Filter className="w-3.5 h-3.5" />}
                        >
                            Filter
                        </Button>

                        {(searchTerm || statusFilter) && (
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

                {/* Table & Mobile List */}
                <div className="bg-white rounded-xl border border-slate-200/80 shadow-xs overflow-hidden">
                    {data.length > 0 ? (
                        <>
                            {/* Mobile */}
                            <div className="block md:hidden divide-y divide-slate-100">
                                {data.map((teacher) => (
                                    <div key={teacher.id} className="p-4 space-y-3">
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="flex items-center gap-3 min-w-0">
                                                {teacher.photo && !imageErrors[teacher.id] ? (
                                                    <img
                                                        src={getPhotoUrl(teacher.photo) || ''}
                                                        alt=""
                                                        className="w-10 h-10 rounded-full object-cover border border-slate-200 shrink-0"
                                                        onError={() =>
                                                            setImageErrors((prev) => ({
                                                                ...prev,
                                                                [teacher.id]: true,
                                                            }))
                                                        }
                                                    />
                                                ) : (
                                                    <div className="w-10 h-10 rounded-full bg-emerald-50 text-emerald-700 flex items-center justify-center text-xs font-bold border border-emerald-200 shrink-0">
                                                        {teacher.full_name?.charAt(0) || 'T'}
                                                    </div>
                                                )}
                                                <div className="min-w-0">
                                                    <Link
                                                        href={`/teachers/${teacher.id}`}
                                                        className="text-sm font-semibold text-slate-900 truncate block hover:text-emerald-700"
                                                    >
                                                        {teacher.full_name}
                                                    </Link>
                                                    <p className="text-xs text-slate-500 font-mono">
                                                        {teacher.employee_id}
                                                    </p>
                                                </div>
                                            </div>
                                            <span
                                                className={`px-2 py-0.5 rounded-full text-[11px] font-semibold border shrink-0 ${
                                                    STATUS_BADGE_MAP[teacher.status] ||
                                                    'bg-slate-100 text-slate-700 border-slate-200'
                                                }`}
                                            >
                                                {STATUS_LABEL_MAP[teacher.status] || teacher.status}
                                            </span>
                                        </div>

                                        <div className="flex items-center justify-end gap-1.5 pt-2 border-t border-slate-100">
                                            {canToggleStatus && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setStatusTarget({
                                                            id: teacher.id,
                                                            name: teacher.full_name,
                                                            currentStatus: teacher.status,
                                                        })
                                                    }
                                                    className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-medium border ${
                                                        teacher.status === 'active'
                                                            ? 'text-rose-700 bg-rose-50 border-rose-200'
                                                            : 'text-emerald-700 bg-emerald-50 border-emerald-200'
                                                    }`}
                                                >
                                                    {teacher.status === 'active' ? (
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
                                                href={`/teachers/${teacher.id}`}
                                                className="px-2.5 py-1 rounded-lg text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200"
                                            >
                                                View
                                            </Link>
                                            <Link
                                                href={`/teachers/${teacher.id}/edit`}
                                                className="px-2.5 py-1 rounded-lg text-xs font-medium text-emerald-700 bg-emerald-50 border border-emerald-200"
                                            >
                                                Edit
                                            </Link>
                                            <button
                                                type="button"
                                                onClick={() => openDeleteModal(teacher)}
                                                className="p-1.5 rounded-lg text-rose-600 bg-rose-50 border border-rose-200"
                                            >
                                                <Trash2 className="w-3 h-3" />
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            {/* Desktop */}
                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-left border-collapse">
                                    <thead>
                                        <tr>
                                            <th className="px-4 py-2.5">Teacher</th>
                                            <th className="px-4 py-2.5">Employee ID</th>
                                            <th className="px-4 py-2.5">Contact</th>
                                            <th className="px-4 py-2.5">Qualification</th>
                                            <th className="px-4 py-2.5 text-center">Subjects</th>
                                            <th className="px-4 py-2.5">Status</th>
                                            <th className="px-4 py-2.5 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 text-xs">
                                        {data.map((teacher) => (
                                            <tr
                                                key={teacher.id}
                                                className="hover:bg-slate-50/70 transition-colors"
                                            >
                                                <td className="px-4 py-3">
                                                    <div className="flex items-center gap-3">
                                                        {teacher.photo && !imageErrors[teacher.id] ? (
                                                            <img
                                                                src={getPhotoUrl(teacher.photo) || ''}
                                                                alt=""
                                                                className="w-9 h-9 rounded-full object-cover border border-slate-200 shrink-0"
                                                                onError={() =>
                                                                    setImageErrors((prev) => ({
                                                                        ...prev,
                                                                        [teacher.id]: true,
                                                                    }))
                                                                }
                                                            />
                                                        ) : (
                                                            <div className="w-9 h-9 rounded-full bg-emerald-50 text-emerald-700 flex items-center justify-center font-bold text-xs border border-emerald-200 shrink-0">
                                                                {teacher.full_name?.charAt(0) || 'T'}
                                                            </div>
                                                        )}
                                                        <div>
                                                            <Link
                                                                href={`/teachers/${teacher.id}`}
                                                                className="font-semibold text-slate-900 hover:text-emerald-700 transition-colors"
                                                            >
                                                                {teacher.full_name}
                                                            </Link>
                                                            <p className="text-xs text-slate-500">
                                                                {teacher.experience_years} yrs exp.
                                                            </p>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3 font-mono text-xs font-medium text-slate-800">
                                                    {teacher.employee_id}
                                                </td>
                                                <td className="px-4 py-3 text-xs text-slate-600">
                                                    <div>{teacher.email}</div>
                                                    {teacher.phone && (
                                                        <div className="text-slate-500">{teacher.phone}</div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-xs text-slate-700 font-medium">
                                                    {teacher.qualification || '—'}
                                                </td>
                                                <td className="px-4 py-3 text-center">
                                                    <span className="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-slate-100 text-slate-700">
                                                        {teacher.subjects_count}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="space-y-0.5">
                                                        <span
                                                            className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border ${
                                                                STATUS_BADGE_MAP[teacher.status] ||
                                                                'bg-slate-100 text-slate-700 border-slate-200'
                                                            }`}
                                                        >
                                                            {STATUS_LABEL_MAP[teacher.status] || teacher.status}
                                                        </span>
                                                        {teacher.status !== 'active' && teacher.leaving_date && (
                                                            <p className="text-[11px] text-slate-500">
                                                                {teacher.leaving_date}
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
                                                                        id: teacher.id,
                                                                        name: teacher.full_name,
                                                                        currentStatus: teacher.status,
                                                                    })
                                                                }
                                                                title={
                                                                    teacher.status === 'active'
                                                                        ? 'Record Exit / Resignation'
                                                                        : 'Update / Reactivate Status'
                                                                }
                                                                className={`inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs font-medium border transition-colors ${
                                                                    teacher.status === 'active'
                                                                        ? 'text-rose-700 bg-rose-50/70 border-rose-200 hover:bg-rose-100'
                                                                        : 'text-emerald-700 bg-emerald-50/70 border-emerald-200 hover:bg-emerald-100'
                                                                }`}
                                                            >
                                                                {teacher.status === 'active' ? (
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
                                                            href={`/teachers/${teacher.id}`}
                                                            className="p-1.5 text-slate-400 hover:text-emerald-600 hover:bg-emerald-50 rounded-lg transition-colors"
                                                            title="View Profile"
                                                        >
                                                            <Eye className="w-4 h-4" />
                                                        </Link>
                                                        <Link
                                                            href={`/teachers/${teacher.id}/edit`}
                                                            className="p-1.5 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors"
                                                            title="Edit Teacher"
                                                        >
                                                            <Edit className="w-4 h-4" />
                                                        </Link>
                                                        <button
                                                            type="button"
                                                            onClick={() => openDeleteModal(teacher)}
                                                            className="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors"
                                                            title="Delete Teacher"
                                                        >
                                                            <Trash2 className="w-4 h-4" />
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    ) : (
                        <div className="text-center py-12">
                            <Users className="w-10 h-10 text-slate-300 mx-auto mb-2" />
                            <p className="text-sm font-medium text-slate-600">
                                No teachers found matching your criteria
                            </p>
                        </div>
                    )}

                    <IndexPagination
                        links={teachers.links ?? []}
                        from={teachers.from}
                        to={teachers.to}
                        total={teachers.total}
                        lastPage={teachers.last_page}
                    />
                </div>
            </div>

            <StatusChangeModal
                isOpen={Boolean(statusTarget)}
                onClose={() => setStatusTarget(null)}
                entityKind="teacher"
                target={statusTarget}
            />

            <DeleteModal
                isOpen={deleteModalOpen}
                title="Delete Teacher Record"
                itemName={selectedTeacher?.full_name || ''}
                onClose={() => setDeleteModalOpen(false)}
                onConfirm={handleExecuteDelete}
            />
        </AuthenticatedLayout>
    );
}
