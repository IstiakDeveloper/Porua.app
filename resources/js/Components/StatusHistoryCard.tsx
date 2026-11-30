import React from 'react';
import { History, ArrowRight, Calendar, User } from 'lucide-react';
import { formatWhen } from '@/utils/datetime';

export interface StatusHistoryItem {
    id: number;
    previous_status: string | null;
    new_status: string;
    effective_date: string;
    reason: string | null;
    changed_by?: { id: number; name: string } | null;
}

interface StatusHistoryCardProps {
    histories?: StatusHistoryItem[];
    currentStatus: string;
    fallbackDate?: string | null;
    fallbackReason?: string | null;
}

const STATUS_BADGE: Record<string, string> = {
    active: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    passed: 'bg-blue-50 text-blue-700 border-blue-200',
    transferred: 'bg-amber-50 text-amber-700 border-amber-200',
    dropped: 'bg-rose-50 text-rose-700 border-rose-200',
    suspended: 'bg-slate-100 text-slate-700 border-slate-200',
    inactive: 'bg-slate-100 text-slate-700 border-slate-200',
    resigned: 'bg-amber-50 text-amber-700 border-amber-200',
    retired: 'bg-indigo-50 text-indigo-700 border-indigo-200',
};

function badgeClass(status: string) {
    return STATUS_BADGE[status] || 'bg-slate-100 text-slate-700 border-slate-200';
}

export default function StatusHistoryCard({
    histories = [],
    currentStatus,
    fallbackDate,
    fallbackReason,
}: StatusHistoryCardProps) {
    const hasRecords = histories.length > 0;

    return (
        <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div className="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
                <div className="flex items-center gap-2">
                    <History className="w-4 h-4 text-emerald-600" />
                    <h3 className="text-sm font-semibold text-slate-900">Status &amp; Exit History</h3>
                </div>
                <span className="text-xs text-slate-500">
                    {hasRecords ? `${histories.length} record(s)` : 'No changes recorded'}
                </span>
            </div>

            <div className="p-5">
                {hasRecords ? (
                    <div className="space-y-4">
                        {histories.map((item) => (
                            <div
                                key={item.id}
                                className="relative pl-5 pb-4 last:pb-0 border-l-2 border-slate-200 last:border-l-transparent"
                            >
                                <span className="w-2.5 h-2.5 rounded-full bg-emerald-500 ring-4 ring-white absolute -left-[6px] top-1" />

                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-1.5 text-xs">
                                        {item.previous_status && (
                                            <>
                                                <span
                                                    className={`px-2 py-0.5 rounded-full font-medium border capitalize ${badgeClass(item.previous_status)}`}
                                                >
                                                    {item.previous_status}
                                                </span>
                                                <ArrowRight className="w-3 h-3 text-slate-400" />
                                            </>
                                        )}
                                        <span
                                            className={`px-2 py-0.5 rounded-full font-semibold border capitalize ${badgeClass(item.new_status)}`}
                                        >
                                            {item.new_status}
                                        </span>
                                    </div>

                                    <span className="inline-flex items-center gap-1 text-xs text-slate-500">
                                        <Calendar className="w-3 h-3" />
                                        {formatWhen(item.effective_date)}
                                    </span>
                                </div>

                                {item.reason && (
                                    <p className="text-xs text-slate-700 mt-1.5 bg-slate-50 border border-slate-100 rounded-lg px-3 py-2">
                                        {item.reason}
                                    </p>
                                )}

                                {item.changed_by?.name && (
                                    <p className="text-[11px] text-slate-400 mt-1 flex items-center gap-1">
                                        <User className="w-3 h-3" /> Updated by {item.changed_by.name}
                                    </p>
                                )}
                            </div>
                        ))}
                    </div>
                ) : currentStatus !== 'active' && (fallbackDate || fallbackReason) ? (
                    <div className="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200/70 space-y-1 text-xs">
                        <p className="font-semibold text-amber-900 capitalize">
                            Status: {currentStatus}
                            {fallbackDate ? ` · ${formatWhen(fallbackDate)}` : ''}
                        </p>
                        {fallbackReason && <p className="text-amber-800">{fallbackReason}</p>}
                    </div>
                ) : (
                    <p className="text-xs text-slate-500">
                        Currently <strong className="text-emerald-700 capitalize">{currentStatus}</strong>. No exit or status changes recorded yet.
                    </p>
                )}
            </div>
        </div>
    );
}
