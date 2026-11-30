import React, { useEffect, useState } from 'react';
import { Head } from '@inertiajs/react';
import { Printer, X } from 'lucide-react';
import { useInstitute } from '@/hooks/useInstitute';

interface PrintIDCardProps {
    student: {
        id: number;
        first_name: string;
        last_name: string;
        admission_number: string;
        student_id?: string | null;
        roll_number?: string | null;
        blood_group?: string | null;
        date_of_birth?: string | null;
        phone?: string | null;
        father_phone?: string | null;
        present_address?: string | null;
        photo_url?: string | null;
        academic_year?: { name: string } | null;
        school_class?: { name: string } | null;
        section?: { name: string } | null;
    };
}

export default function PrintIDCard({ student }: PrintIDCardProps) {
    const institute = useInstitute();
    const [imageError, setImageError] = useState(false);

    useEffect(() => {
        const timer = setTimeout(() => {
            window.print();
        }, 400);
        return () => clearTimeout(timer);
    }, []);

    const fullName = `${student.first_name} ${student.last_name}`.trim();
    const emergencyPhone = student.father_phone || student.phone || institute.phone || 'N/A';

    return (
        <>
            <Head title={`${fullName} - Student ID Card`} />

            <style>{`
                @media print {
                    @page {
                        size: A4 landscape;
                        margin: 15mm;
                    }
                    body {
                        margin: 0;
                        padding: 0;
                        background: #ffffff !important;
                    }
                    * {
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }
                    .no-print {
                        display: none !important;
                    }
                }
            `}</style>

            <div className="min-h-screen bg-slate-100 py-8 px-4 flex flex-col items-center justify-center">
                {/* Print Toolbar */}
                <div className="no-print mb-6 flex items-center gap-2 bg-white px-4 py-2.5 rounded-xl border border-slate-200 shadow-xs">
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors"
                    >
                        <Printer className="w-3.5 h-3.5" />
                        Print ID Card
                    </button>
                    <button
                        type="button"
                        onClick={() => window.close()}
                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-semibold transition-colors"
                    >
                        <X className="w-3.5 h-3.5" />
                        Close
                    </button>
                </div>

                {/* CR80 Front + Back Cards */}
                <div className="flex flex-col sm:flex-row items-center justify-center gap-6">
                    {/* FRONT SIDE */}
                    <div
                        className="bg-white rounded-xl border border-slate-300 shadow-md overflow-hidden flex flex-col justify-between"
                        style={{ width: '85.6mm', height: '54mm' }}
                    >
                        {/* Header */}
                        <div className="bg-gradient-to-r from-emerald-800 to-teal-700 text-white px-3 py-2 flex items-center gap-2">
                            {institute.logo_url && (
                                <img
                                    src={institute.logo_url}
                                    alt=""
                                    className="w-7 h-7 rounded-md bg-white object-contain p-0.5 shrink-0"
                                />
                            )}
                            <div className="min-w-0">
                                <p className="text-[10px] font-bold uppercase tracking-wide truncate leading-tight">
                                    {institute.name}
                                </p>
                                <p className="text-[8px] text-emerald-100 uppercase tracking-widest">
                                    Student Identity Card
                                </p>
                            </div>
                        </div>

                        {/* Body */}
                        <div className="px-3 py-2 flex items-center gap-3 flex-1">
                            <div className="w-14 h-16 rounded-lg border border-slate-200 bg-slate-50 overflow-hidden shrink-0 flex items-center justify-center">
                                {student.photo_url && !imageError ? (
                                    <img
                                        src={student.photo_url}
                                        alt={fullName}
                                        className="w-full h-full object-cover"
                                        onError={() => setImageError(true)}
                                    />
                                ) : (
                                    <span className="text-sm font-bold text-emerald-700">
                                        {student.first_name?.charAt(0)}
                                        {student.last_name?.charAt(0)}
                                    </span>
                                )}
                            </div>

                            <div className="min-w-0 flex-1 space-y-0.5 text-[9px] text-slate-700">
                                <p className="text-[11px] font-bold text-slate-900 truncate">{fullName}</p>
                                <p>
                                    <span className="text-slate-400">Class:</span>{' '}
                                    <strong className="text-slate-800">
                                        {student.school_class?.name || 'N/A'}
                                        {student.section ? ` (${student.section.name})` : ''}
                                    </strong>
                                </p>
                                <p>
                                    <span className="text-slate-400">Roll:</span>{' '}
                                    <strong className="font-mono text-slate-800">
                                        {student.roll_number || 'N/A'}
                                    </strong>{' '}
                                    · <span className="text-slate-400">Adm:</span>{' '}
                                    <strong className="font-mono text-slate-800">
                                        {student.admission_number}
                                    </strong>
                                </p>
                                {student.blood_group && (
                                    <p>
                                        <span className="text-slate-400">Blood:</span>{' '}
                                        <strong className="text-rose-700">{student.blood_group}</strong>
                                    </p>
                                )}
                                <p className="truncate">
                                    <span className="text-slate-400">Session:</span>{' '}
                                    {student.academic_year?.name || 'Active'}
                                </p>
                            </div>
                        </div>

                        {/* Footer */}
                        <div className="px-3 py-1.5 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-[8px] text-slate-500">
                            <span>ID: {student.student_id || student.admission_number}</span>
                            <span className="font-semibold text-emerald-800">Principal Signature</span>
                        </div>
                    </div>

                    {/* BACK SIDE */}
                    <div
                        className="bg-white rounded-xl border border-slate-300 shadow-md overflow-hidden flex flex-col justify-between"
                        style={{ width: '85.6mm', height: '54mm' }}
                    >
                        <div className="bg-slate-800 text-white px-3 py-1.5 text-[9px] font-semibold uppercase tracking-wider text-center">
                            Important Information
                        </div>

                        <div className="px-3.5 py-2.5 space-y-1.5 text-[9px] text-slate-600 flex-1">
                            <p>
                                <strong className="text-slate-800">Emergency Contact:</strong>{' '}
                                <span className="font-mono">{emergencyPhone}</span>
                            </p>
                            {student.present_address && (
                                <p className="line-clamp-2">
                                    <strong className="text-slate-800">Address:</strong> {student.present_address}
                                </p>
                            )}
                            <p className="text-[8px] text-slate-500 pt-1 leading-relaxed">
                                This card is the property of {institute.name}. If found, please return it to the
                                school office or contact {institute.phone || 'the administration'}.
                            </p>
                        </div>

                        <div className="px-3 py-1.5 bg-emerald-50 border-t border-emerald-100 text-[8px] text-emerald-800 text-center font-medium">
                            {institute.address || institute.name}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
