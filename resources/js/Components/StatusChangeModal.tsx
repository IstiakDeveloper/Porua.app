import React, { FormEvent, useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import Button from '@/Components/Button';
import { X, Calendar, AlertCircle, CheckCircle2, UserMinus, UserCheck } from 'lucide-react';

export type StatusEntityKind = 'student' | 'teacher';

export interface StatusTarget {
    id: number;
    name: string;
    currentStatus: string;
}

interface StatusChangeModalProps {
    isOpen: boolean;
    onClose: () => void;
    entityKind: StatusEntityKind;
    target: StatusTarget | null;
}

const STUDENT_EXIT_OPTIONS = [
    { value: 'transferred', label: 'Transferred (TC)' },
    { value: 'dropped', label: 'Dropped Out' },
    { value: 'suspended', label: 'Suspended / Inactive' },
    { value: 'passed', label: 'Passed / Graduated' },
];

const TEACHER_EXIT_OPTIONS = [
    { value: 'resigned', label: 'Resigned' },
    { value: 'retired', label: 'Retired' },
    { value: 'inactive', label: 'Inactive / On Leave' },
];

const STUDENT_REASON_CHIPS = [
    'Family relocation / TC issued',
    'Financial constraints',
    'Personal / health reasons',
    'Completed final grade',
];

const TEACHER_REASON_CHIPS = [
    'Better career opportunity',
    'Family / personal reasons',
    'Health / medical leave',
    'Retired from service',
];

const REACTIVATE_CHIPS = ['Re-admitted / Rejoined', 'Leave ended', 'Administrative restoration'];

function getTodayYmd(): string {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

export default function StatusChangeModal({
    isOpen,
    onClose,
    entityKind,
    target,
}: StatusChangeModalProps) {
    const isCurrentlyActive = target?.currentStatus === 'active';
    const exitOptions = entityKind === 'student' ? STUDENT_EXIT_OPTIONS : TEACHER_EXIT_OPTIONS;
    const defaultExitStatus = exitOptions[0].value;

    const [status, setStatus] = useState<string>(isCurrentlyActive ? defaultExitStatus : 'active');
    const [effectiveDate, setEffectiveDate] = useState<string>(getTodayYmd());
    const [reason, setReason] = useState<string>('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (isOpen && target) {
            setStatus(target.currentStatus === 'active' ? defaultExitStatus : 'active');
            setEffectiveDate(getTodayYmd());
            setReason('');
            setErrors({});
        }
    }, [isOpen, target, defaultExitStatus]);

    if (!isOpen || !target) return null;

    const isReactivating = status === 'active';
    const reasonChips = isReactivating
        ? REACTIVATE_CHIPS
        : entityKind === 'student'
          ? STUDENT_REASON_CHIPS
          : TEACHER_REASON_CHIPS;

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        setProcessing(true);

        const endpoint =
            entityKind === 'student'
                ? `/students/${target.id}/toggle-status`
                : `/teachers/${target.id}/toggle-status`;

        router.patch(
            endpoint,
            {
                status,
                effective_date: effectiveDate,
                reason: reason.trim() || null,
            },
            {
                preserveScroll: true,
                onError: (errs) => {
                    setErrors(errs as Record<string, string>);
                    setProcessing(false);
                },
                onSuccess: () => {
                    setProcessing(false);
                    onClose();
                },
            }
        );
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-[2px]">
            <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xl w-full max-w-md overflow-hidden">
                {/* Header */}
                <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div className="flex items-center gap-2.5">
                        <div
                            className={`w-9 h-9 rounded-xl flex items-center justify-center ${
                                isReactivating
                                    ? 'bg-emerald-50 text-emerald-600'
                                    : 'bg-rose-50 text-rose-600'
                            }`}
                        >
                            {isReactivating ? (
                                <UserCheck className="w-4 h-4" />
                            ) : (
                                <UserMinus className="w-4 h-4" />
                            )}
                        </div>
                        <div>
                            <h3 className="text-sm font-bold text-slate-900">
                                {isCurrentlyActive ? 'Record Exit / Deactivate' : 'Update / Reactivate Status'}
                            </h3>
                            <p className="text-xs text-slate-500 truncate max-w-[260px]">{target.name}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                    >
                        <X className="w-4 h-4" />
                    </button>
                </div>

                <form onSubmit={handleSubmit} className="p-5 space-y-4">
                    {/* Status Choice */}
                    <div>
                        <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                            New Status <span className="text-red-500">*</span>
                        </label>
                        <select
                            value={status}
                            onChange={(e) => setStatus(e.target.value)}
                            className="w-full px-3 py-2 text-sm bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                        >
                            {!isCurrentlyActive && <option value="active">Active (Reactivate)</option>}
                            {exitOptions.map((opt) => (
                                <option key={opt.value} value={opt.value}>
                                    {opt.label}
                                </option>
                            ))}
                        </select>
                        {errors.status && <p className="text-xs text-red-600 mt-1">{errors.status}</p>}
                    </div>

                    {/* Effective / Leaving Date */}
                    <div>
                        <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                            {isReactivating ? 'Rejoin / Effective Date' : 'Leaving / Effective Date'}{' '}
                            <span className="text-red-500">*</span>
                        </label>
                        <div className="relative">
                            <Calendar className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input
                                type="date"
                                value={effectiveDate}
                                onChange={(e) => setEffectiveDate(e.target.value)}
                                required
                                className="w-full pl-9 pr-3 py-2 text-sm bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                            />
                        </div>
                        {errors.effective_date && (
                            <p className="text-xs text-red-600 mt-1">{errors.effective_date}</p>
                        )}
                    </div>

                    {/* Reason */}
                    <div>
                        <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                            Reason / Remarks {!isReactivating && <span className="text-red-500">*</span>}
                        </label>
                        <div className="flex flex-wrap gap-1.5 mb-2">
                            {reasonChips.map((chip) => (
                                <button
                                    key={chip}
                                    type="button"
                                    onClick={() => setReason(chip)}
                                    className={`px-2 py-0.5 rounded-md text-[11px] font-medium border transition-colors ${
                                        reason === chip
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-300'
                                            : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                                    }`}
                                >
                                    {chip}
                                </button>
                            ))}
                        </div>
                        <textarea
                            rows={3}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            required={!isReactivating}
                            placeholder={
                                isReactivating
                                    ? 'Optional note for reactivation...'
                                    : 'Enter exact reason for leaving or deactivation...'
                            }
                            className="w-full px-3 py-2 text-sm bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                        />
                        {errors.reason && <p className="text-xs text-red-600 mt-1">{errors.reason}</p>}
                    </div>

                    {/* Account Impact Notice */}
                    <div className="p-3 rounded-xl bg-slate-50 border border-slate-200/70 text-xs text-slate-600 flex items-start gap-2">
                        {isReactivating ? (
                            <>
                                <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
                                <span>
                                    Portal login will be <strong>re-enabled</strong> and recorded in status history.
                                </span>
                            </>
                        ) : (
                            <>
                                <AlertCircle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                <span>
                                    Portal login will be <strong>disabled</strong> and exit details will be saved to history.
                                </span>
                            </>
                        )}
                    </div>

                    <div className="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <Button type="button" variant="secondary" size="sm" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            loading={processing}
                            className={
                                isReactivating
                                    ? 'bg-emerald-600 hover:bg-emerald-700 text-white'
                                    : 'bg-rose-600 hover:bg-rose-700 text-white'
                            }
                        >
                            {isReactivating ? 'Confirm Reactivation' : 'Confirm Status Change'}
                        </Button>
                    </div>
                </form>
            </div>
        </div>
    );
}
