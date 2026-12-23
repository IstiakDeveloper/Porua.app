import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import Button from '@/Components/Button';
import FormPageHeader from '@/Components/FormPageHeader';
import FormCard from '@/Components/FormCard';
import DeleteModal from '@/Components/DeleteModal';
import StatusChangeModal from '@/Components/StatusChangeModal';
import StatusHistoryCard, { StatusHistoryItem } from '@/Components/StatusHistoryCard';
import { formatWhen } from '@/utils/datetime';
import {
    Edit,
    Trash2,
    User,
    Users,
    GraduationCap,
    FileText,
    Heart,
    DollarSign,
    CheckCircle,
    Printer,
    CreditCard,
    Clock,
    ShieldCheck,
    UserMinus,
    UserCheck,
    AlertCircle,
    Download,
    ArrowRight,
    History,
} from 'lucide-react';
import { useInstitute } from '@/hooks/useInstitute';
import { openStudentProfilePrint } from './StudentPrintProfile';

const appName = import.meta.env.VITE_APP_NAME || 'School Management System';

export interface Student {
    id: number;
    user_id: number;
    academic_year_id: number;
    class_id: number;
    section_id: number;
    parent_id: number | null;
    admission_number: string;
    student_id: string | null;
    form_number: string | null;
    monthly_fee: string | null;
    roll_number: string | null;
    admission_date: string;
    first_name: string;
    last_name: string;
    first_name_bengali: string | null;
    last_name_bengali: string | null;
    name_bn: string | null;
    name_en: string | null;
    date_of_birth: string;
    birth_place_district: string | null;
    gender: string;
    blood_group: string | null;
    birth_certificate_no: string | null;
    birth_certificate_number: string | null;
    religion: string | null;
    nationality: string | null;
    minorities: boolean;
    minority_name: string | null;
    handicap: string | null;
    present_address: string | null;
    permanent_address: string | null;
    city: string | null;
    state: string | null;
    postal_code: string | null;
    father_name: string | null;
    father_name_bn: string | null;
    father_phone: string | null;
    father_occupation: string | null;
    father_nid: string | null;
    father_dead: boolean;
    mother_name: string | null;
    mother_name_bn: string | null;
    mother_phone: string | null;
    mother_occupation: string | null;
    mother_nid: string | null;
    mother_dead: boolean;
    guardian_name: string | null;
    guardian_phone: string | null;
    guardian_relation: string | null;
    previous_school: string | null;
    previous_class: string | null;
    previous_exam_result: string | null;
    medical_conditions: string | null;
    allergies: string | null;
    special_notes: string | null;
    status: string;
    status_changed_at?: string | null;
    status_reason?: string | null;
    status_histories?: StatusHistoryItem[];
    information_correct: boolean;
    photo: string | null;
    photo_url: string | null;
    email?: string;
    phone?: string;
    academic_year?: { id: number; name: string };
    school_class?: { id: number; name: string };
    section?: { id: number; name: string };
    user?: { id: number; name: string; email: string; phone: string };
    parents?: Array<{
        id: number;
        relation?: string;
        father_name?: string;
        user?: { id: number; name: string; username?: string; email?: string; phone?: string };
    }>;
    documents?: Array<{ id: number; title: string; type?: string; document_type?: string }>;
    attendance?: Array<{ id: number; date: string; status: string }>;
    fee_collections?: Array<{
        id: number;
        receipt_number?: string;
        total_amount: string | number;
        paid_amount: string | number;
        status: string;
        payment_date?: string;
    }>;
    promotions?: Array<{
        id: number;
        status: string;
        promotion_date: string | null;
        from_roll: string | null;
        to_roll: string | null;
        remarks: string | null;
        from_academic_year?: { id: number; name: string } | null;
        to_academic_year?: { id: number; name: string } | null;
        from_class?: { id: number; name: string } | null;
        to_class?: { id: number; name: string } | null;
        from_section?: { id: number; name: string } | null;
        to_section?: { id: number; name: string } | null;
        promoter?: { id: number; name: string } | null;
    }>;
    sessions?: Array<{
        id: number;
        roll_number: string | null;
        status: string;
        academic_year?: { id: number; name: string } | null;
        school_class?: { id: number; name: string } | null;
        section?: { id: number; name: string } | null;
    }>;
}

interface ShowProps {
    student: Student;
    canToggleStatus?: boolean;
}

const STATUS_BADGE: Record<string, string> = {
    active: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    passed: 'bg-blue-50 text-blue-700 border-blue-200',
    transferred: 'bg-amber-50 text-amber-700 border-amber-200',
    dropped: 'bg-rose-50 text-rose-700 border-rose-200',
    suspended: 'bg-slate-100 text-slate-700 border-slate-200',
};

function InfoRow({ label, value }: { label: string; value?: React.ReactNode }) {
    return (
        <div className="flex items-start justify-between gap-3 py-1.5 border-b border-slate-100 last:border-b-0 text-xs">
            <span className="text-slate-500 shrink-0">{label}</span>
            <span className="font-medium text-slate-800 text-right">{value || '—'}</span>
        </div>
    );
}

export default function Show({ student, canToggleStatus = false }: ShowProps) {
    const institute = useInstitute();
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [statusModalOpen, setStatusModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const fullName = `${student.first_name} ${student.last_name}`.trim();
    const linkedParent = student.parents?.[0];

    const handleDeleteConfirm = () => {
        setIsDeleting(true);
        router.delete(`/students/${student.id}`, {
            onFinish: () => {
                setIsDeleting(false);
                setDeleteModalOpen(false);
            },
        });
    };

    const handlePrintIdCard = () => {
        window.open(`/students/${student.id}/id-card`, '_blank');
    };

    const attendanceList = student.attendance || [];
    const presentCount = attendanceList.filter((a) => a.status === 'present').length;
    const feeList = student.fee_collections || [];
    const totalPaid = feeList.reduce((sum, f) => sum + Number(f.paid_amount || 0), 0);
    const totalAmount = feeList.reduce((sum, f) => sum + Number(f.total_amount || 0), 0);

    return (
        <AuthenticatedLayout>
            <Head title={`${fullName} - Student Profile`} />

            <div className="max-w-6xl mx-auto space-y-4 pb-10">
                <FormPageHeader
                    badge="Student Profile"
                    title={fullName}
                    subtitle={`${student.school_class?.name || 'Class N/A'} · Sec: ${student.section?.name || 'A'} · Roll: ${student.roll_number || 'N/A'} · Adm: ${student.admission_number}`}
                    backUrl="/students"
                    backLabel="Students"
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                size="sm"
                                className="bg-slate-800 hover:bg-slate-900 text-white"
                                onClick={handlePrintIdCard}
                                icon={<CreditCard className="w-3.5 h-3.5" />}
                            >
                                Print ID Card
                            </Button>
                            <Button
                                size="sm"
                                variant="secondary"
                                onClick={() => openStudentProfilePrint(student, institute, appName)}
                                icon={<Printer className="w-3.5 h-3.5" />}
                            >
                                Profile Slip
                            </Button>
                            {canToggleStatus && (
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setStatusModalOpen(true)}
                                    icon={
                                        student.status === 'active' ? (
                                            <UserMinus className="w-3.5 h-3.5 text-rose-600" />
                                        ) : (
                                            <UserCheck className="w-3.5 h-3.5 text-emerald-600" />
                                        )
                                    }
                                >
                                    {student.status === 'active' ? 'Record Exit' : 'Update Status'}
                                </Button>
                            )}
                            <Link href={`/students/${student.id}/edit`}>
                                <Button
                                    size="sm"
                                    className="bg-emerald-600 hover:bg-emerald-700 text-white"
                                    icon={<Edit className="w-3.5 h-3.5" />}
                                >
                                    Edit
                                </Button>
                            </Link>
                            <Button
                                size="sm"
                                variant="danger"
                                onClick={() => setDeleteModalOpen(true)}
                                icon={<Trash2 className="w-3.5 h-3.5" />}
                            >
                                Delete
                            </Button>
                        </div>
                    }
                />

                {/* Exit Banner when Inactive / Left */}
                {student.status !== 'active' && (
                    <div className="p-3.5 rounded-xl bg-amber-50 border border-amber-200 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div className="flex items-start gap-2 text-amber-900">
                            <AlertCircle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                            <div>
                                <span className="font-semibold capitalize">
                                    Student Status: {student.status}
                                </span>
                                {student.status_changed_at && (
                                    <span className="text-amber-700">
                                        {' '}
                                        · Effective {formatWhen(student.status_changed_at)}
                                    </span>
                                )}
                                {student.status_reason && (
                                    <p className="text-amber-800 mt-0.5">
                                        Reason: {student.status_reason}
                                    </p>
                                )}
                            </div>
                        </div>
                    </div>
                )}

                {/* Single-Page 2-Column Layout */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
                    {/* LEFT COLUMN */}
                    <div className="space-y-4">
                        {/* Identity Card */}
                        <div className="bg-white rounded-xl border border-slate-200/80 p-4 shadow-xs text-center">
                            <div className="inline-block relative">
                                {student.photo_url ? (
                                    <img
                                        src={student.photo_url}
                                        alt={fullName}
                                        className="w-16 h-16 rounded-full object-cover border-2 border-slate-200 mx-auto"
                                    />
                                ) : (
                                    <div className="w-16 h-16 rounded-full bg-emerald-50 border-2 border-emerald-200 flex items-center justify-center font-bold text-base text-emerald-700 mx-auto">
                                        {student.first_name?.charAt(0)}
                                        {student.last_name?.charAt(0)}
                                    </div>
                                )}
                                <span
                                    className={`absolute bottom-0 right-0 w-3.5 h-3.5 rounded-full border-2 border-white ${
                                        student.status === 'active' ? 'bg-emerald-500' : 'bg-slate-400'
                                    }`}
                                />
                            </div>

                            <h3 className="text-sm font-bold text-slate-900 mt-2">{fullName}</h3>
                            {(student.name_bn || student.first_name_bengali) && (
                                <p className="text-xs text-slate-500">
                                    {student.name_bn ||
                                        `${student.first_name_bengali || ''} ${student.last_name_bengali || ''}`.trim()}
                                </p>
                            )}

                            <div className="mt-2 flex items-center justify-center gap-1.5">
                                <span
                                    className={`px-2 py-0.5 rounded-full text-[11px] font-semibold border capitalize ${
                                        STATUS_BADGE[student.status] ||
                                        'bg-slate-100 text-slate-700 border-slate-200'
                                    }`}
                                >
                                    {student.status}
                                </span>
                                {student.information_correct && (
                                    <span className="inline-flex items-center gap-1 text-[11px] text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full font-medium border border-emerald-200">
                                        <CheckCircle className="w-3 h-3" /> Verified
                                    </span>
                                )}
                            </div>

                            <div className="mt-3 pt-2 border-t border-slate-100 text-left">
                                <InfoRow
                                    label="Admission No"
                                    value={<span className="font-mono">{student.admission_number}</span>}
                                />
                                <InfoRow
                                    label="Roll Number"
                                    value={<span className="font-mono">{student.roll_number || '—'}</span>}
                                />
                                {student.student_id && (
                                    <InfoRow
                                        label="Student ID"
                                        value={<span className="font-mono">{student.student_id}</span>}
                                    />
                                )}
                                <InfoRow
                                    label="Session"
                                    value={student.academic_year?.name || '—'}
                                />
                                <InfoRow
                                    label="Admission Date"
                                    value={student.admission_date ? formatWhen(student.admission_date) : '—'}
                                />
                                {student.monthly_fee && (
                                    <InfoRow
                                        label="Monthly Fee"
                                        value={`৳${Number(student.monthly_fee).toLocaleString()}`}
                                    />
                                )}
                            </div>
                        </div>

                        {/* Status & Exit History */}
                        <StatusHistoryCard
                            histories={student.status_histories}
                            currentStatus={student.status}
                            fallbackDate={student.status_changed_at}
                            fallbackReason={student.status_reason}
                        />

                        {/* Linked Parent Portal */}
                        <FormCard
                            title="Linked Parent Portal"
                            description="Family portal credentials"
                            icon={<ShieldCheck className="w-4 h-4 text-emerald-600" />}
                        >
                            {linkedParent ? (
                                <div className="space-y-2 text-xs">
                                    <div className="p-2.5 bg-slate-50 border border-slate-200/70 rounded-xl space-y-1">
                                        <div className="flex items-center justify-between">
                                            <span className="font-semibold text-slate-900">
                                                {linkedParent.user?.name ||
                                                    linkedParent.father_name ||
                                                    'Linked Parent'}
                                            </span>
                                            <span className="text-[10px] text-emerald-700 bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 rounded font-semibold capitalize">
                                                {linkedParent.relation || 'Parent'}
                                            </span>
                                        </div>
                                        {linkedParent.user?.username && (
                                            <div className="flex items-center justify-between text-[11px] pt-1 border-t border-slate-200/60">
                                                <span className="text-slate-500">Username:</span>
                                                <span className="font-mono font-semibold text-slate-800">
                                                    {linkedParent.user.username}
                                                </span>
                                            </div>
                                        )}
                                        {linkedParent.user?.phone && (
                                            <div className="flex items-center justify-between text-[11px]">
                                                <span className="text-slate-500">Phone:</span>
                                                <span className="font-mono text-slate-700">
                                                    {linkedParent.user.phone}
                                                </span>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            ) : (
                                <p className="text-xs text-slate-500">No parent account linked yet.</p>
                            )}
                        </FormCard>
                    </div>

                    {/* RIGHT COLUMN (All Sections on 1 Page, No Tabs) */}
                    <div className="lg:col-span-2 space-y-4">
                        {/* Personal & Contact */}
                        <FormCard
                            title="Personal & Contact Information"
                            icon={<User className="w-4 h-4 text-emerald-600" />}
                        >
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-x-6">
                                <InfoRow
                                    label="Date of Birth"
                                    value={student.date_of_birth ? formatWhen(student.date_of_birth) : '—'}
                                />
                                <InfoRow label="Gender" value={<span className="capitalize">{student.gender}</span>} />
                                <InfoRow label="Blood Group" value={student.blood_group || '—'} />
                                <InfoRow label="Religion" value={student.religion || '—'} />
                                <InfoRow label="Nationality" value={student.nationality || 'Bangladeshi'} />
                                <InfoRow
                                    label="Birth Cert No"
                                    value={
                                        student.birth_certificate_no ||
                                        student.birth_certificate_number ||
                                        '—'
                                    }
                                />
                                <InfoRow label="Phone" value={student.phone || student.user?.phone || '—'} />
                                <InfoRow label="Email" value={student.email || student.user?.email || '—'} />
                            </div>
                            <div className="mt-2 pt-2 border-t border-slate-100 space-y-1 text-xs">
                                <div className="flex justify-between gap-4 py-1">
                                    <span className="text-slate-500 shrink-0">Present Address</span>
                                    <span className="text-slate-800 text-right">
                                        {student.present_address || '—'}
                                    </span>
                                </div>
                                <div className="flex justify-between gap-4 py-1">
                                    <span className="text-slate-500 shrink-0">Permanent Address</span>
                                    <span className="text-slate-800 text-right">
                                        {student.permanent_address || '—'}
                                    </span>
                                </div>
                            </div>
                        </FormCard>

                        {/* Family & Guardians */}
                        <FormCard
                            title="Family & Guardian Details"
                            icon={<Users className="w-4 h-4 text-emerald-600" />}
                        >
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                                <div className="p-3 rounded-xl bg-slate-50 border border-slate-200/70 space-y-1">
                                    <p className="text-[11px] font-semibold uppercase text-slate-400">
                                        Father
                                    </p>
                                    <p className="font-semibold text-slate-900">
                                        {student.father_name || '—'}
                                        {student.father_dead ? ' (Late)' : ''}
                                    </p>
                                    <p className="text-slate-600">{student.father_phone || 'No phone'}</p>
                                    <p className="text-slate-500">{student.father_occupation || '—'}</p>
                                </div>

                                <div className="p-3 rounded-xl bg-slate-50 border border-slate-200/70 space-y-1">
                                    <p className="text-[11px] font-semibold uppercase text-slate-400">
                                        Mother
                                    </p>
                                    <p className="font-semibold text-slate-900">
                                        {student.mother_name || '—'}
                                        {student.mother_dead ? ' (Late)' : ''}
                                    </p>
                                    <p className="text-slate-600">{student.mother_phone || 'No phone'}</p>
                                    <p className="text-slate-500">{student.mother_occupation || '—'}</p>
                                </div>
                            </div>
                            {(student.guardian_name || student.guardian_phone) && (
                                <div className="mt-3 pt-2 border-t border-slate-100">
                                    <InfoRow
                                        label="Local Guardian"
                                        value={`${student.guardian_name || '—'} (${student.guardian_relation || 'Guardian'}) · ${student.guardian_phone || ''}`}
                                    />
                                </div>
                            )}
                        </FormCard>

                        {/* Academic & Promotion History */}
                        <FormCard
                            title="Academic & Promotion History"
                            icon={<History className="w-4 h-4 text-emerald-600" />}
                        >
                            {student.promotions && student.promotions.length > 0 ? (
                                <div className="space-y-2.5">
                                    {student.promotions.map((promo) => (
                                        <div
                                            key={promo.id}
                                            className="p-3 rounded-xl bg-slate-50 border border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs"
                                        >
                                            <div className="space-y-1">
                                                <div className="flex flex-wrap items-center gap-1.5 font-semibold text-slate-900">
                                                    <span>
                                                        {promo.from_class?.name || '—'}
                                                        {promo.from_section ? ` (${promo.from_section.name})` : ''}
                                                        {promo.from_roll ? ` · Roll ${promo.from_roll}` : ''}
                                                    </span>
                                                    <ArrowRight className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                                                    <span className="text-emerald-700">
                                                        {promo.to_class?.name || '—'}
                                                        {promo.to_section ? ` (${promo.to_section.name})` : ''}
                                                        {promo.to_roll ? ` · Roll ${promo.to_roll}` : ''}
                                                    </span>
                                                </div>
                                                <div className="text-[11px] text-slate-500 flex flex-wrap items-center gap-2">
                                                    <span>
                                                        {promo.from_academic_year?.name || '—'} →{' '}
                                                        {promo.to_academic_year?.name || '—'}
                                                    </span>
                                                    {promo.promotion_date && (
                                                        <span>· {formatWhen(promo.promotion_date)}</span>
                                                    )}
                                                    {promo.promoter?.name && (
                                                        <span>· By {promo.promoter.name}</span>
                                                    )}
                                                </div>
                                                {promo.remarks && (
                                                    <p className="text-[11px] text-slate-600">{promo.remarks}</p>
                                                )}
                                            </div>
                                            <span
                                                className={`self-start sm:self-center inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold uppercase border ${
                                                    promo.status === 'promoted'
                                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                        : promo.status === 'passed_out'
                                                          ? 'bg-blue-50 text-blue-700 border-blue-200'
                                                          : 'bg-amber-50 text-amber-700 border-amber-200'
                                                }`}
                                            >
                                                {promo.status.replace(/_/g, ' ')}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-xs text-slate-500">No promotion records yet.</p>
                            )}

                            {student.sessions && student.sessions.length > 0 && (
                                <div className="mt-3 pt-3 border-t border-slate-100">
                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-2">
                                        Class History by Academic Year
                                    </p>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        {student.sessions.map((sess) => (
                                            <div
                                                key={sess.id}
                                                className="px-2.5 py-2 rounded-lg bg-white border border-slate-200/80 flex items-center justify-between text-xs"
                                            >
                                                <div>
                                                    <span className="font-semibold text-slate-800">
                                                        {sess.academic_year?.name || 'Year'}
                                                    </span>
                                                    <span className="text-slate-500">
                                                        {' '}
                                                        · {sess.school_class?.name || '—'}
                                                        {sess.section ? ` (${sess.section.name})` : ''}
                                                        {sess.roll_number ? ` · Roll ${sess.roll_number}` : ''}
                                                    </span>
                                                </div>
                                                <span className="text-[10px] font-semibold uppercase text-slate-500">
                                                    {sess.status.replace(/_/g, ' ')}
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </FormCard>

                        {/* Previous Academic & Medical */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <FormCard
                                title="Previous Academic"
                                icon={<GraduationCap className="w-4 h-4 text-emerald-600" />}
                            >
                                <InfoRow label="Previous School" value={student.previous_school || '—'} />
                                <InfoRow label="Previous Class" value={student.previous_class || '—'} />
                                <InfoRow label="Result" value={student.previous_exam_result || '—'} />
                            </FormCard>

                            <FormCard
                                title="Health & Notes"
                                icon={<Heart className="w-4 h-4 text-rose-500" />}
                            >
                                <InfoRow label="Medical Conditions" value={student.medical_conditions || 'None'} />
                                <InfoRow label="Allergies" value={student.allergies || 'None'} />
                                <InfoRow label="Special Notes" value={student.special_notes || '—'} />
                            </FormCard>
                        </div>

                        {/* Attendance & Fee Summary */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <FormCard
                                title="Attendance Summary"
                                icon={<Clock className="w-4 h-4 text-emerald-600" />}
                            >
                                <InfoRow label="Recent Records" value={`${attendanceList.length} days`} />
                                <InfoRow label="Present" value={`${presentCount} days`} />
                                <InfoRow
                                    label="Rate"
                                    value={
                                        attendanceList.length > 0
                                            ? `${Math.round((presentCount / attendanceList.length) * 100)}%`
                                            : '—'
                                    }
                                />
                            </FormCard>

                            <FormCard
                                title="Fee Summary"
                                icon={<DollarSign className="w-4 h-4 text-emerald-600" />}
                            >
                                <InfoRow label="Invoices" value={`${feeList.length}`} />
                                <InfoRow label="Total Billed" value={`৳${totalAmount.toLocaleString()}`} />
                                <InfoRow label="Total Paid" value={`৳${totalPaid.toLocaleString()}`} />
                            </FormCard>
                        </div>

                        {/* Documents */}
                        <FormCard
                            title="Documents"
                            icon={<FileText className="w-4 h-4 text-emerald-600" />}
                            action={
                                <Link
                                    href={`/students/${student.id}/documents`}
                                    className="text-xs font-semibold text-emerald-700 hover:underline"
                                >
                                    Manage Documents
                                </Link>
                            }
                        >
                            {student.documents && student.documents.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    {student.documents.map((doc) => (
                                        <div
                                            key={doc.id}
                                            className="p-2.5 bg-slate-50 border border-slate-200/80 rounded-xl flex items-center justify-between text-xs"
                                        >
                                            <span className="font-medium text-slate-800 truncate">
                                                {doc.title}
                                            </span>
                                            <a
                                                href={`/student-documents/${doc.id}/download`}
                                                className="inline-flex items-center gap-1 text-emerald-700 hover:underline shrink-0"
                                            >
                                                <Download className="w-3.5 h-3.5" />
                                            </a>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-xs text-slate-500">No uploaded documents.</p>
                            )}
                        </FormCard>
                    </div>
                </div>
            </div>

            <StatusChangeModal
                isOpen={statusModalOpen}
                onClose={() => setStatusModalOpen(false)}
                entityKind="student"
                target={{
                    id: student.id,
                    name: fullName,
                    currentStatus: student.status,
                }}
            />

            <DeleteModal
                isOpen={deleteModalOpen}
                onClose={() => setDeleteModalOpen(false)}
                onConfirm={handleDeleteConfirm}
                title="Delete Student Record"
                message="Are you sure you want to delete this student? All attendance, document links, and profile history will be permanently deleted."
                itemName={fullName}
                isDeleting={isDeleting}
            />
        </AuthenticatedLayout>
    );
}
