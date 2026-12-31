import { bdToday, calendarParts, calendarDate, bdDateLabel, bdDateTimeLabel } from '@/utils/datetime';
import React, { useState, useEffect, useRef, useCallback, useMemo } from 'react';
import { Head, router, Link, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import ComboSelect from '@/Components/ComboSelect';
import { useCanEditOrDelete } from '@/hooks/useCanEditOrDelete';
import { useInstitute } from '@/hooks/useInstitute';
import {
    Plus,
    DollarSign,
    AlertCircle,
    Clock,
    CheckCircle2,
    Printer,
    Search,
    X,
    CalendarDays,
    RotateCcw,
    Pencil,
    Receipt,
    TrendingUp,
    Calendar,
    ChevronLeft,
    ChevronRight,
    ArrowRight,
    Sparkles,
    ShieldAlert,
    Lock,
    FileText,
    FileSpreadsheet,
} from 'lucide-react';
import { formatAmount } from '@/lib/formatCurrency';
import { formatReceiptNumber } from '@/lib/formatReceipt';

function formatDate(dateString: string): string {
    if (!dateString) return 'N/A';
    return bdDateLabel(dateString, 'en-US', { year: 'numeric', month: 'short', day: 'numeric' });
}

interface SchoolClass {
    id: number;
    name: string;
}

interface Section {
    id: number;
    name: string;
    class_id: number;
    school_class?: { name: string };
}

interface FeeType {
    id: number;
    name: string;
}

interface PaginatedData<T> {
    current_page: number;
    data: T[];
    first_page_url: string;
    from: number;
    last_page: number;
    last_page_url: string;
    links: Array<{ url: string | null; label: string; active: boolean }>;
    next_page_url: string | null;
    path: string;
    per_page: number;
    prev_page_url: string | null;
    to: number;
    total: number;
}

interface StatsProps {
    total_collected: number;
    today_collected?: number;
    today_receipts_count?: number;
    this_month_collected?: number;
    pending_fees: number;
    overdue_fees: number;
    pending_count?: number;
    overdue_count?: number;
}

interface AcademicYearDueOption {
    id: number;
    name: string;
    is_current: boolean;
    status: string;
    dues_count: number;
    dues_amount: number;
}

interface Props {
    collections: PaginatedData<any>;
    activeTab?: 'paid' | 'dues';
    classes: SchoolClass[];
    sections: Section[];
    feeTypes: FeeType[];
    academicYears?: AcademicYearDueOption[];
    stats: StatsProps;
    filters: {
        tab?: string;
        academic_year_id?: string;
        status?: string;
        search?: string;
        class_id?: number;
        section_id?: number;
        fee_type_id?: number;
        date_from?: string;
        date_to?: string;
        month?: number;
        year?: number;
    };
}

export default function Index({
    collections,
    activeTab = 'paid',
    classes,
    sections,
    feeTypes = [],
    academicYears = [],
    stats,
    filters,
}: Props) {
    const institute = useInstitute();
    const canMutate = useCanEditOrDelete();
    const { auth } = usePage<any>().props;
    const isSuperAdmin = auth?.user?.is_super_admin === true;
    const currentTab = filters.tab || activeTab || 'paid';
    const totalDuesCount = (stats.pending_count ?? 0) + (stats.overdue_count ?? 0);
    const totalDuesAmount = (stats.pending_fees ?? 0) + (stats.overdue_fees ?? 0);

    const defaultAcademicYearId = useMemo(() => {
        const withDues = academicYears.find((ay) => ay.dues_count > 0);
        if (withDues) return String(withDues.id);
        const current = academicYears.find((ay) => ay.is_current);
        if (current) return String(current.id);
        return academicYears[0] ? String(academicYears[0].id) : '';
    }, [academicYears]);

    const [showClearDuesModal, setShowClearDuesModal] = useState(false);
    const [selectedAcademicYearId, setSelectedAcademicYearId] = useState<string>(defaultAcademicYearId);
    const [clearDuesPassword, setClearDuesPassword] = useState('');
    const [clearDuesError, setClearDuesError] = useState('');
    const [clearingDues, setClearingDues] = useState(false);

    // Collection Voucher Modal state
    const [showVoucherModal, setShowVoucherModal] = useState(false);
    const [voucherMode, setVoucherMode] = useState<'today' | 'range'>('today');
    const [voucherDateFrom, setVoucherDateFrom] = useState<string>(bdToday());
    const [voucherDateTo, setVoucherDateTo] = useState<string>(bdToday());
    const [voucherClassId, setVoucherClassId] = useState<string>('all');
    const [voucherAcademicYearId, setVoucherAcademicYearId] = useState<string>('all');

    const openVoucherModal = () => {
        const today = bdToday();
        if (dateFrom || dateTo) {
            setVoucherMode('range');
            setVoucherDateFrom(dateFrom || today);
            setVoucherDateTo(dateTo || dateFrom || today);
        } else {
            setVoucherMode('today');
            setVoucherDateFrom(today);
            setVoucherDateTo(today);
        }
        setVoucherClassId(filterClass || 'all');
        setVoucherAcademicYearId(filterAcademicYear || 'all');
        setShowVoucherModal(true);
    };

    const buildVoucherQuery = (autoprint = false) => {
        const today = bdToday();
        const params = new URLSearchParams();
        params.set('mode', voucherMode);
        params.set('date_from', voucherMode === 'today' ? today : voucherDateFrom || today);
        params.set('date_to', voucherMode === 'today' ? today : voucherDateTo || voucherDateFrom || today);
        if (voucherClassId && voucherClassId !== 'all') params.set('class_id', voucherClassId);
        if (voucherAcademicYearId && voucherAcademicYearId !== 'all') params.set('academic_year_id', voucherAcademicYearId);
        if (autoprint) params.set('autoprint', '1');
        return params.toString();
    };

    useEffect(() => {
        if (!selectedAcademicYearId && defaultAcademicYearId) {
            setSelectedAcademicYearId(defaultAcademicYearId);
        }
    }, [defaultAcademicYearId, selectedAcademicYearId]);

    const selectedAcademicYear = useMemo(
        () => academicYears.find((ay) => String(ay.id) === selectedAcademicYearId) || null,
        [academicYears, selectedAcademicYearId]
    );

    const handleClearAllDues = (e: React.FormEvent) => {
        e.preventDefault();
        if (!selectedAcademicYear) {
            setClearDuesError('Please select an Academic Year.');
            return;
        }
        if (selectedAcademicYear.dues_count <= 0) {
            setClearDuesError(`No dues found for Academic Year ${selectedAcademicYear.name}.`);
            return;
        }
        if (!clearDuesPassword.trim()) {
            setClearDuesError('Please enter your password.');
            return;
        }
        setClearDuesError('');
        setClearingDues(true);
        router.post(
            '/fee-collections/clear-all-dues',
            {
                academic_year_id: Number(selectedAcademicYearId),
                password: clearDuesPassword,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowClearDuesModal(false);
                    setClearDuesPassword('');
                    setClearDuesError('');
                },
                onError: (errors) => {
                    setClearDuesError(
                        errors.password ||
                            errors.academic_year_id ||
                            'Failed to clear dues. Please try again.'
                    );
                },
                onFinish: () => {
                    setClearingDues(false);
                },
            }
        );
    };

    const [filterAcademicYear, setFilterAcademicYear] = useState<string>(filters.academic_year_id?.toString() || 'all');
    const [filterClass, setFilterClass] = useState<string>(filters.class_id?.toString() || 'all');
    const [filterSection, setFilterSection] = useState<string>(filters.section_id?.toString() || 'all');
    const [filterFeeType, setFilterFeeType] = useState<string>(filters.fee_type_id?.toString() || 'all');
    const [filterStatus, setFilterStatus] = useState<string>(filters.status || 'all');
    const [dateFrom, setDateFrom] = useState(filters.date_from || '');
    const [dateTo, setDateTo] = useState(filters.date_to || '');
    const [searchTerm, setSearchTerm] = useState(filters.search || '');
    const lastServerSearchRef = useRef(filters.search || '');

    useEffect(() => {
        setFilterAcademicYear(filters.academic_year_id?.toString() || 'all');
        setFilterClass(filters.class_id?.toString() || 'all');
        setFilterSection(filters.section_id?.toString() || 'all');
        setFilterFeeType(filters.fee_type_id?.toString() || 'all');
        setFilterStatus(filters.status || 'all');
        setDateFrom(filters.date_from || '');
        setDateTo(filters.date_to || '');

        const serverSearch = filters.search || '';
        if (serverSearch !== lastServerSearchRef.current) {
            lastServerSearchRef.current = serverSearch;
            setSearchTerm(serverSearch);
        }
    }, [filters]);

    const switchTab = (newTab: 'paid' | 'dues') => {
        router.get(
            '/fee-collections',
            {
                tab: newTab,
                academic_year_id: filterAcademicYear || undefined,
                class_id: filterClass !== 'all' ? filterClass : undefined,
                section_id: filterSection !== 'all' ? filterSection : undefined,
                fee_type_id: filterFeeType !== 'all' ? filterFeeType : undefined,
                search: searchTerm.trim() || undefined,
            },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['collections', 'stats', 'filters', 'activeTab'],
            }
        );
    };

    const applyFilters = useCallback(
        (
            overrides: Partial<{
                academic_year_id: string;
                class_id: string;
                section_id: string;
                fee_type_id: string;
                status: string;
                date_from: string;
                date_to: string;
                search: string;
            }> = {}
        ) => {
            const nextYear = overrides.academic_year_id ?? filterAcademicYear;
            const nextClass = overrides.class_id ?? filterClass;
            const nextSection = overrides.section_id ?? filterSection;
            const nextFeeType = overrides.fee_type_id ?? filterFeeType;
            const nextStatus = overrides.status ?? filterStatus;
            const nextDateFrom = overrides.date_from ?? dateFrom;
            const nextDateTo = overrides.date_to ?? dateTo;
            const nextSearch = (overrides.search ?? searchTerm).trim();

            const params: Record<string, any> = { tab: currentTab };

            if (nextYear) params.academic_year_id = nextYear;
            if (nextClass !== 'all') params.class_id = nextClass;
            if (nextSection !== 'all') params.section_id = nextSection;
            if (nextFeeType !== 'all') params.fee_type_id = nextFeeType;
            if (nextStatus !== 'all') params.status = nextStatus;
            if (nextDateFrom) params.date_from = nextDateFrom;
            if (nextDateTo) params.date_to = nextDateTo;
            if (nextSearch) params.search = nextSearch;

            router.get('/fee-collections', params, {
                preserveState: true,
                preserveScroll: true,
                only: ['collections', 'stats', 'filters', 'activeTab'],
            });
        },
        [currentTab, dateFrom, dateTo, filterAcademicYear, filterClass, filterFeeType, filterSection, filterStatus, searchTerm]
    );

    const isFirstRender = useRef(true);
    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;
            return;
        }

        if (searchTerm.trim() === (filters.search || '').trim()) {
            return;
        }

        const timer = setTimeout(() => {
            applyFilters({ search: searchTerm });
        }, 550);

        return () => clearTimeout(timer);
    }, [searchTerm, filters.search, applyFilters]);

    const handleFilterChange = () => {
        applyFilters();
    };

    const handleResetFilters = () => {
        setFilterClass('all');
        setFilterSection('all');
        setFilterFeeType('all');
        setFilterStatus('all');
        setDateFrom('');
        setDateTo('');
        setSearchTerm('');

        router.get(
            '/fee-collections',
            { tab: currentTab },
            { preserveState: true, preserveScroll: true }
        );
    };

    const handleDatePreset = (preset: 'today' | 'this_month') => {
        const todayStr = bdToday();

        if (preset === 'today') {
            setDateFrom(todayStr);
            setDateTo(todayStr);
            router.get(
                '/fee-collections',
                { tab: currentTab, date_from: todayStr, date_to: todayStr },
                { preserveState: true, preserveScroll: true }
            );
        } else if (preset === 'this_month') {
            const { year, month } = calendarParts(todayStr);
            const firstDay = calendarDate(year, month, 1);
            const lastDayStr = calendarDate(year, month + 1, 0);
            setDateFrom(firstDay);
            setDateTo(lastDayStr);
            router.get(
                '/fee-collections',
                { tab: currentTab, date_from: firstDay, date_to: lastDayStr },
                { preserveState: true, preserveScroll: true }
            );
        }
    };

    const filteredSections = useMemo(() => {
        if (filterClass === 'all') return sections;
        return sections.filter((s) => s.class_id.toString() === filterClass);
    }, [filterClass, sections]);

    const hasActiveFilters = Boolean(
        (filterClass !== 'all') ||
        (filterSection !== 'all') ||
        (filterFeeType !== 'all') ||
        (filterStatus !== 'all') ||
        dateFrom ||
        dateTo ||
        searchTerm
    );

    const getPaymentMethodBadge = (method: string) => {
        const normalized = method?.toLowerCase() || 'cash';
        if (normalized === 'cash') {
            return (
                <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                    Cash
                </span>
            );
        }
        if (normalized.includes('bank')) {
            return (
                <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 border border-blue-200">
                    Bank
                </span>
            );
        }
        if (normalized.includes('mobile') || normalized.includes('bkash') || normalized.includes('nagad')) {
            return (
                <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-pink-50 text-pink-700 border border-pink-200">
                    bKash / Nagad
                </span>
            );
        }
        return (
            <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200">
                {method}
            </span>
        );
    };

    return (
        <AuthenticatedLayout>
            <Head title={`Fee Management Ledger - ${institute.name}`} />

            <div className="space-y-3 pb-8">
                {/* 1. Executive Top Header */}
                <div className="bg-white rounded-lg border border-slate-200 px-4 py-3 shadow-xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                    <div>
                        <h1 className="text-base font-bold text-slate-900 leading-tight flex items-center gap-2">
                            <span>Fee Management Ledger</span>
                            <span className="text-xs font-semibold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200">
                                {currentTab === 'paid' ? 'Cash Collection Register' : 'Outstanding Dues Register'}
                            </span>
                        </h1>
                        <p className="text-[11px] text-slate-500 mt-0.5">
                            {currentTab === 'paid'
                                ? 'Real-time record of paid receipts entering the cash drawer & accounts'
                                : 'Pending & overdue student fee demands requiring collection'}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                        <button
                            type="button"
                            onClick={openVoucherModal}
                            className="px-3.5 py-1.5 text-xs font-bold rounded-md border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 inline-flex items-center gap-1.5 shadow-xs transition cursor-pointer"
                            title="Generate A4 Black & White Collection Voucher (Print / PDF / Excel)"
                        >
                            <FileText className="w-3.5 h-3.5 shrink-0 text-slate-700" />
                            Voucher
                        </button>
                        {isSuperAdmin && totalDuesCount > 0 && (
                            <button
                                type="button"
                                onClick={() => {
                                    setSelectedAcademicYearId(defaultAcademicYearId);
                                    setClearDuesPassword('');
                                    setClearDuesError('');
                                    setShowClearDuesModal(true);
                                }}
                                className="px-3.5 py-1.5 text-xs font-bold rounded-md bg-rose-600 hover:bg-rose-700 text-white inline-flex items-center gap-1.5 shadow-xs transition cursor-pointer"
                            >
                                <Lock className="w-3.5 h-3.5 shrink-0" />
                                Clear Dues (Discount)
                            </button>
                        )}
                        <Link
                            href="/fee-collections/create"
                            className="px-3.5 py-1.5 text-xs font-bold rounded-md bg-indigo-600 hover:bg-indigo-700 text-white inline-flex items-center gap-1.5 shadow-xs transition cursor-pointer"
                        >
                            <Receipt className="w-3.5 h-3.5 shrink-0" />
                            Collect Fee (POS Desk)
                        </Link>
                    </div>
                </div>

                {/* 2. Hero Segmented Tab Switcher (Paid Receipts vs Outstanding Dues) */}
                <div className="bg-white rounded-lg border border-slate-200 p-1.5 shadow-xs flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2">
                    <div className="grid grid-cols-2 gap-1.5 sm:w-auto w-full">
                        {/* Tab 1: Paid Receipts */}
                        <button
                            type="button"
                            onClick={() => switchTab('paid')}
                            className={`px-4 py-2 rounded-md text-xs font-bold flex items-center justify-center gap-2 transition cursor-pointer ${
                                currentTab === 'paid'
                                    ? 'bg-indigo-600 text-white shadow-xs'
                                    : 'bg-slate-100 hover:bg-slate-200 text-slate-700'
                            }`}
                        >
                            <CheckCircle2 className="w-3.5 h-3.5 shrink-0" />
                            <span>Paid Money Receipts</span>
                            <span
                                className={`text-[10px] font-mono px-1.5 py-0.2 rounded-full ${
                                    currentTab === 'paid'
                                        ? 'bg-indigo-700 text-white'
                                        : 'bg-slate-200 text-slate-600'
                                }`}
                            >
                                {stats.today_receipts_count ? `${stats.today_receipts_count} today` : 'Receipts'}
                            </span>
                        </button>

                        {/* Tab 2: Outstanding Dues */}
                        <button
                            type="button"
                            onClick={() => switchTab('dues')}
                            className={`px-4 py-2 rounded-md text-xs font-bold flex items-center justify-center gap-2 transition cursor-pointer ${
                                currentTab === 'dues'
                                    ? 'bg-rose-600 text-white shadow-xs'
                                    : 'bg-slate-100 hover:bg-slate-200 text-slate-700'
                            }`}
                        >
                            <Clock className="w-3.5 h-3.5 shrink-0" />
                            <span>Outstanding Dues (বকেয়া)</span>
                            <span
                                className={`text-[10px] font-mono px-1.5 py-0.2 rounded-full ${
                                    currentTab === 'dues'
                                        ? 'bg-rose-700 text-white'
                                        : 'bg-rose-100 text-rose-700'
                                }`}
                            >
                                {(stats.pending_count ?? 0) + (stats.overdue_count ?? 0)}
                            </span>
                        </button>
                    </div>

                    {/* Quick Date Presets (Visible on Paid Tab) */}
                    {currentTab === 'paid' && (
                        <div className="flex items-center gap-1 self-end sm:self-center">
                            <button
                                type="button"
                                onClick={() => handleDatePreset('today')}
                                className="px-2.5 py-1 text-[11px] rounded border border-slate-200 hover:bg-slate-50 text-slate-700 font-medium cursor-pointer"
                            >
                                Today's Cash
                            </button>
                            <button
                                type="button"
                                onClick={() => handleDatePreset('this_month')}
                                className="px-2.5 py-1 text-[11px] rounded border border-slate-200 hover:bg-slate-50 text-slate-700 font-medium cursor-pointer"
                            >
                                This Month
                            </button>
                            {hasActiveFilters && (
                                <button
                                    type="button"
                                    onClick={handleResetFilters}
                                    className="px-2.5 py-1 text-[11px] rounded text-rose-600 hover:bg-rose-50 font-medium inline-flex items-center gap-1 cursor-pointer"
                                >
                                    <RotateCcw className="w-2.5 h-2.5 shrink-0" /> Reset
                                </button>
                            )}
                        </div>
                    )}
                </div>

                {/* 3. Contextual Financial KPI Metrics Cards */}
                <div className="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    {currentTab === 'paid' ? (
                        <>
                            {/* Today Collection */}
                            <div className="bg-white rounded-lg p-3 border border-slate-200 shadow-xs flex items-center justify-between">
                                <div>
                                    <p className="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Today's Collection</p>
                                    <p className="text-lg font-bold text-slate-900 font-mono mt-0.5">
                                        ৳{formatAmount(stats.today_collected ?? 0)}
                                    </p>
                                    <span className="text-[10px] font-semibold text-emerald-600 inline-flex items-center gap-0.5">
                                        <TrendingUp className="w-2.5 h-2.5 shrink-0" />
                                        {stats.today_receipts_count ?? 0} receipts today
                                    </span>
                                </div>
                                <div className="w-7 h-7 rounded-md bg-emerald-50 text-emerald-600 border border-emerald-100 inline-flex items-center justify-center shrink-0">
                                    <Calendar className="w-3.5 h-3.5 shrink-0" />
                                </div>
                            </div>

                            {/* This Month Collection */}
                            <div className="bg-white rounded-lg p-3 border border-slate-200 shadow-xs flex items-center justify-between">
                                <div>
                                    <p className="text-[10px] font-bold text-slate-500 uppercase tracking-wider">This Month Collection</p>
                                    <p className="text-lg font-bold text-indigo-700 font-mono mt-0.5">
                                        ৳{formatAmount(stats.this_month_collected ?? stats.total_collected)}
                                    </p>
                                    <span className="text-[10px] text-slate-500 block">
                                        {bdDateTimeLabel(new Date(), 'en-GB', { month: 'long', year: 'numeric' })}
                                    </span>
                                </div>
                                <div className="w-7 h-7 rounded-md bg-indigo-50 text-indigo-600 border border-indigo-100 inline-flex items-center justify-center shrink-0">
                                    <DollarSign className="w-3.5 h-3.5 shrink-0" />
                                </div>
                            </div>

                            {/* Filtered Period Collection */}
                            <div className="bg-white rounded-lg p-3 border border-slate-200 shadow-xs flex items-center justify-between">
                                <div>
                                    <p className="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Filtered Total</p>
                                    <p className="text-lg font-bold text-slate-900 font-mono mt-0.5">
                                        ৳{formatAmount(stats.total_collected)}
                                    </p>
                                    <span className="text-[10px] text-slate-500 block">
                                        {collections.total} total receipts
                                    </span>
                                </div>
                                <div className="w-7 h-7 rounded-md bg-slate-100 text-slate-700 border border-slate-200 inline-flex items-center justify-center shrink-0">
                                    <Receipt className="w-3.5 h-3.5 shrink-0" />
                                </div>
                            </div>

                            {/* Shortcut to Dues */}
                            <button
                                type="button"
                                onClick={() => switchTab('dues')}
                                className="bg-white hover:bg-rose-50/50 rounded-lg p-3 border border-rose-200 shadow-xs flex items-center justify-between text-left transition cursor-pointer"
                            >
                                <div>
                                    <p className="text-[10px] font-bold text-rose-600 uppercase tracking-wider">Total Uncollected Dues</p>
                                    <p className="text-lg font-bold text-rose-600 font-mono mt-0.5">
                                        ৳{formatAmount(stats.pending_fees + stats.overdue_fees)}
                                    </p>
                                    <span className="text-[10px] font-semibold text-rose-600 inline-flex items-center gap-0.5">
                                        View {(stats.pending_count ?? 0) + (stats.overdue_count ?? 0)} dues <ArrowRight className="w-2.5 h-2.5" />
                                    </span>
                                </div>
                                <div className="w-7 h-7 rounded-md bg-rose-100 text-rose-600 border border-rose-200 inline-flex items-center justify-center shrink-0">
                                    <Clock className="w-3.5 h-3.5 shrink-0" />
                                </div>
                            </button>
                        </>
                    ) : (
                        <>
                            {/* Current Pending Dues */}
                            <div className="bg-white rounded-lg p-3 border border-slate-200 shadow-xs flex items-center justify-between">
                                <div>
                                    <p className="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Pending Dues (Current)</p>
                                    <p className="text-lg font-bold text-amber-600 font-mono mt-0.5">
                                        ৳{formatAmount(stats.pending_fees)}
                                    </p>
                                    <span className="text-[10px] font-medium text-amber-600 block">
                                        {stats.pending_count ?? 0} invoices
                                    </span>
                                </div>
                                <div className="w-7 h-7 rounded-md bg-amber-50 text-amber-600 border border-amber-100 inline-flex items-center justify-center shrink-0">
                                    <Clock className="w-3.5 h-3.5 shrink-0" />
                                </div>
                            </div>

                            {/* Overdue Dues */}
                            <div className="bg-white rounded-lg p-3 border border-slate-200 shadow-xs flex items-center justify-between">
                                <div>
                                    <p className="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Overdue Dues (Expired)</p>
                                    <p className="text-lg font-bold text-rose-600 font-mono mt-0.5">
                                        ৳{formatAmount(stats.overdue_fees)}
                                    </p>
                                    <span className="text-[10px] font-medium text-rose-600 block">
                                        {stats.overdue_count ?? 0} overdue
                                    </span>
                                </div>
                                <div className="w-7 h-7 rounded-md bg-rose-50 text-rose-600 border border-rose-100 inline-flex items-center justify-center shrink-0">
                                    <AlertCircle className="w-3.5 h-3.5 shrink-0" />
                                </div>
                            </div>

                            {/* Total Outstanding Dues */}
                            <div className="bg-white rounded-lg p-3 border border-slate-200 shadow-xs flex items-center justify-between">
                                <div>
                                    <p className="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Total Receivable</p>
                                    <p className="text-lg font-bold text-slate-900 font-mono mt-0.5">
                                        ৳{formatAmount(stats.pending_fees + stats.overdue_fees)}
                                    </p>
                                    <span className="text-[10px] text-slate-500 block">
                                        {(stats.pending_count ?? 0) + (stats.overdue_count ?? 0)} total dues
                                    </span>
                                </div>
                                <div className="w-7 h-7 rounded-md bg-indigo-50 text-indigo-600 border border-indigo-100 inline-flex items-center justify-center shrink-0">
                                    <DollarSign className="w-3.5 h-3.5 shrink-0" />
                                </div>
                            </div>

                            {/* Cash Collected Today */}
                            <button
                                type="button"
                                onClick={() => switchTab('paid')}
                                className="bg-white hover:bg-emerald-50/50 rounded-lg p-3 border border-emerald-200 shadow-xs flex items-center justify-between text-left transition cursor-pointer"
                            >
                                <div>
                                    <p className="text-[10px] font-bold text-emerald-600 uppercase tracking-wider">Collected Today</p>
                                    <p className="text-lg font-bold text-emerald-700 font-mono mt-0.5">
                                        ৳{formatAmount(stats.today_collected ?? 0)}
                                    </p>
                                    <span className="text-[10px] font-semibold text-emerald-600 inline-flex items-center gap-0.5">
                                        View paid receipts <ArrowRight className="w-2.5 h-2.5" />
                                    </span>
                                </div>
                                <div className="w-7 h-7 rounded-md bg-emerald-100 text-emerald-600 border border-emerald-200 inline-flex items-center justify-center shrink-0">
                                    <CheckCircle2 className="w-3.5 h-3.5 shrink-0" />
                                </div>
                            </button>
                        </>
                    )}
                </div>

                {/* 4. Compact Filter Bar */}
                <div className="bg-white rounded-lg border border-slate-200 shadow-xs p-3 space-y-2">
                    <div className="grid grid-cols-2 lg:grid-cols-5 gap-2">
                        {/* Search Input */}
                        <div className="col-span-2 lg:col-span-2 relative flex items-center">
                            <div className="absolute left-2.5 pointer-events-none text-slate-400 flex items-center z-10">
                                <Search className="w-3.5 h-3.5 shrink-0" />
                            </div>
                            <input
                                type="text"
                                style={{ paddingLeft: '2.25rem' }}
                                placeholder={
                                    currentTab === 'paid'
                                        ? 'Search by Student name, ID, or Receipt number...'
                                        : 'Search student name, roll, or admission ID...'
                                }
                                value={searchTerm}
                                onChange={(e) => setSearchTerm(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        applyFilters({ search: searchTerm });
                                    }
                                }}
                                className="w-full pr-7 py-1.5 text-xs rounded-md border border-slate-300 bg-white text-slate-900 focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500 placeholder:text-slate-400"
                            />
                            {searchTerm && (
                                <button
                                    type="button"
                                    onClick={() => setSearchTerm('')}
                                    className="absolute right-2 text-slate-400 hover:text-slate-600 z-10"
                                >
                                    <X className="w-3 h-3 shrink-0" />
                                </button>
                            )}
                        </div>

                        {/* Academic Year Dropdown */}
                        <div>
                            <ComboSelect
                                value={filterAcademicYear || 'all'}
                                onChange={(val) => {
                                    const nextYear = val ?? 'all';
                                    setFilterAcademicYear(nextYear);
                                    applyFilters({ academic_year_id: nextYear });
                                }}
                                items={[
                                    { value: 'all', label: 'All Sessions' },
                                    ...academicYears.map((ay) => ({
                                        value: String(ay.id),
                                        label: `${ay.name}${ay.is_current ? ' (Current)' : ''}`,
                                    })),
                                ]}
                                clearable={false}
                                size="sm"
                            />
                        </div>

                        {/* Class Dropdown */}
                        <div>
                            <ComboSelect
                                value={filterClass !== undefined && filterClass !== null ? String(filterClass) : 'all'}
                                onChange={(val) => {
                                    const nextClass = val ?? 'all';
                                    const nextSection = nextClass === 'all' ? 'all' : filterSection;
                                    setFilterClass(nextClass);
                                    if (nextClass === 'all') setFilterSection('all');
                                    applyFilters({ class_id: nextClass, section_id: nextSection });
                                }}
                                items={[
                                    { value: 'all', label: 'All Classes' },
                                    ...classes.map((cls) => ({
                                        value: String(cls.id),
                                        label: cls.name,
                                    })),
                                ]}
                                clearable={false}
                                size="sm"
                            />
                        </div>

                        {/* Section Dropdown */}
                        <div>
                            <ComboSelect
                                value={filterSection !== undefined && filterSection !== null ? String(filterSection) : 'all'}
                                onChange={(val) => {
                                    const nextSection = val ?? 'all';
                                    setFilterSection(nextSection);
                                    applyFilters({ section_id: nextSection });
                                }}
                                items={[
                                    { value: 'all', label: 'All Sections' },
                                    ...filteredSections.map((sec) => ({
                                        value: String(sec.id),
                                        label: sec.name,
                                    })),
                                ]}
                                disabled={filterClass === 'all'}
                                clearable={false}
                                size="sm"
                            />
                        </div>

                        {/* Fee Type Dropdown */}
                        <div>
                            <ComboSelect
                                value={filterFeeType !== undefined && filterFeeType !== null ? String(filterFeeType) : 'all'}
                                onChange={(val) => {
                                    const nextFeeType = val ?? 'all';
                                    setFilterFeeType(nextFeeType);
                                    applyFilters({ fee_type_id: nextFeeType });
                                }}
                                items={[
                                    { value: 'all', label: 'All Fee Types' },
                                    ...feeTypes.map((ft) => ({
                                        value: String(ft.id),
                                        label: ft.name,
                                    })),
                                ]}
                                clearable={false}
                                size="sm"
                            />
                        </div>
                    </div>

                    {/* Secondary Filter Row: Date Pickers on Paid Tab OR Status on Dues Tab */}
                    {currentTab === 'paid' ? (
                        <div className="flex flex-wrap items-center gap-2 pt-1.5 border-t border-slate-100 text-xs">
                            <span className="text-slate-500 text-[11px] font-medium flex items-center gap-1">
                                <CalendarDays className="w-3.5 h-3.5 shrink-0 text-slate-400" /> Payment Date Range:
                            </span>
                            <input
                                type="date"
                                value={dateFrom}
                                onChange={(e) => {
                                    const nextFrom = e.target.value;
                                    setDateFrom(nextFrom);
                                    applyFilters({ date_from: nextFrom });
                                }}
                                className="text-xs py-1 px-2 rounded border border-slate-300 bg-white text-slate-800"
                            />
                            <span className="text-slate-400 text-xs">to</span>
                            <input
                                type="date"
                                value={dateTo}
                                onChange={(e) => {
                                    const nextTo = e.target.value;
                                    setDateTo(nextTo);
                                    applyFilters({ date_to: nextTo });
                                }}
                                className="text-xs py-1 px-2 rounded border border-slate-300 bg-white text-slate-800"
                            />
                        </div>
                    ) : (
                        <div className="flex flex-wrap items-center gap-2 pt-1.5 border-t border-slate-100 text-xs">
                            <span className="text-slate-500 text-[11px] font-medium">Due Status:</span>
                            {[
                                { value: 'all', label: 'All Unpaid' },
                                { value: 'pending', label: 'Pending Dues' },
                                { value: 'overdue', label: 'Overdue Dues' },
                            ].map((st) => (
                                <button
                                    key={st.value}
                                    type="button"
                                    onClick={() => {
                                        setFilterStatus(st.value);
                                        applyFilters({ status: st.value });
                                    }}
                                    className={`px-2 py-0.5 rounded text-[11px] font-semibold transition cursor-pointer ${
                                        filterStatus === st.value
                                            ? 'bg-rose-600 text-white'
                                            : 'bg-slate-100 hover:bg-slate-200 text-slate-700'
                                    }`}
                                >
                                    {st.label}
                                </button>
                            ))}
                        </div>
                    )}
                </div>

                {/* 5. Mobile Card Feeds & Desktop Table */}
                <div className="bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden">
                    {currentTab === 'paid' ? (
                        <>
                            {/* Mobile Card Feed (< md): Paid Receipts */}
                            <div className="block md:hidden divide-y divide-slate-100">
                                {collections.data.length === 0 ? (
                                    <div className="py-8 text-center text-slate-500">
                                        <Receipt className="w-8 h-8 text-slate-300 mx-auto mb-1" />
                                        <p className="text-xs font-semibold text-slate-700">No paid receipts found</p>
                                        <p className="text-[11px] text-slate-400">Try adjusting date range or search filters</p>
                                    </div>
                                ) : (
                                    collections.data.map((item) => (
                                        <div key={item.receipt_number || item.id} className="p-3.5 space-y-2.5 active:bg-slate-50/50 transition-colors">
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <div className="flex items-center gap-1.5">
                                                        <Link
                                                            href={`/fee-collections/${item.id}/receipt`}
                                                            className="font-mono font-bold text-sm text-indigo-600 hover:text-indigo-800"
                                                        >
                                                            #{formatReceiptNumber(item.receipt_number)}
                                                        </Link>
                                                        {item.items_count > 1 && (
                                                            <span className="text-[10px] font-medium px-1.5 py-0.2 rounded bg-indigo-50 text-indigo-700 border border-indigo-100">
                                                                {item.items_count} items
                                                            </span>
                                                        )}
                                                    </div>
                                                    <p className="text-xs font-bold text-slate-900 mt-1">{item.student_name}</p>
                                                    <p className="text-[10px] text-slate-400 font-mono">
                                                        Class: {item.class_name} {item.section_name ? `(${item.section_name})` : ''} · ID: {item.admission_number}
                                                    </p>
                                                </div>
                                                <div className="text-right shrink-0">
                                                    <span className="font-mono font-bold text-sm text-slate-950 block">
                                                        ৳{formatAmount(item.paid_amount)}
                                                    </span>
                                                    {item.discount > 0 && (
                                                        <span className="text-[10px] text-amber-600 block">
                                                            -৳{formatAmount(item.discount)} disc
                                                        </span>
                                                    )}
                                                    <span className="mt-1 inline-block">{getPaymentMethodBadge(item.payment_method)}</span>
                                                </div>
                                            </div>

                                            <div className="flex items-center justify-between gap-2 text-[11px] text-slate-500 pt-1.5 border-t border-slate-100">
                                                <div className="flex items-center gap-1.5 min-w-0">
                                                    <span className="truncate max-w-[160px] text-slate-700 font-medium">
                                                        {item.fee_items_summary}
                                                    </span>
                                                    {item.academic_year_name && (
                                                        <span className="text-[9.5px] font-semibold px-1.5 py-0.2 rounded bg-slate-100 text-slate-700 border border-slate-200 shrink-0">
                                                            {item.academic_year_name}
                                                        </span>
                                                    )}
                                                </div>
                                                <span className="font-mono text-[10px] shrink-0 text-slate-400">
                                                    {item.payment_date}{item.created_time ? ` · ${item.created_time}` : ''}
                                                </span>
                                            </div>

                                            <div className="flex items-center justify-between pt-1 text-[11px]">
                                                <span className="text-slate-400 text-[10px]">
                                                    Cashier: <span className="text-slate-600 font-medium">{item.collector_name}</span>
                                                </span>
                                                <div className="flex items-center gap-1.5">
                                                    <Link
                                                        href={`/fee-collections/${item.id}/receipt`}
                                                        className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-md bg-indigo-50 text-indigo-700 hover:bg-indigo-100 transition-colors"
                                                    >
                                                        <Printer className="w-3 h-3" /> Receipt
                                                    </Link>
                                                    {canMutate && (
                                                        <Link
                                                            href={`/fee-collections/${item.id}/edit`}
                                                            className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-md bg-slate-100 text-slate-700 hover:bg-slate-200 transition-colors"
                                                        >
                                                            <Pencil className="w-3 h-3" /> Edit
                                                        </Link>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    ))
                                )}
                            </div>

                            {/* Desktop Table (>= md): Paid Receipts */}
                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-left text-xs border-collapse">
                                    <thead>
                                        <tr className="border-b border-slate-200 bg-slate-50 text-slate-600 font-semibold text-[11px] uppercase tracking-wider">
                                            <th className="py-2.5 px-3">Receipt #</th>
                                            <th className="py-2.5 px-3">Payment Date</th>
                                            <th className="py-2.5 px-3">Student Details</th>
                                            <th className="py-2.5 px-3">Fees Collected</th>
                                            <th className="py-2.5 px-3">Method</th>
                                            <th className="py-2.5 px-3 text-right">Collected (৳)</th>
                                            <th className="py-2.5 px-3">Cashier</th>
                                            <th className="py-2.5 px-3 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 text-slate-700">
                                        {collections.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={8} className="py-8 text-center text-slate-500">
                                                    <div className="w-9 h-9 rounded-full bg-slate-100 text-slate-400 mx-auto inline-flex items-center justify-center mb-1 shrink-0">
                                                        <Receipt className="w-4 h-4 shrink-0" />
                                                    </div>
                                                    <p className="text-xs font-semibold text-slate-700">No paid receipts found</p>
                                                    <p className="text-[11px] text-slate-400">Try adjusting date range or search filters</p>
                                                </td>
                                            </tr>
                                        ) : (
                                            collections.data.map((item) => (
                                                <tr key={item.receipt_number || item.id} className="hover:bg-slate-50/70 transition">
                                                    {/* Receipt Number */}
                                                    <td className="py-2 px-3">
                                                        <Link
                                                            href={`/fee-collections/${item.id}/receipt`}
                                                            className="font-mono font-bold text-indigo-600 hover:text-indigo-800 hover:underline"
                                                        >
                                                            #{formatReceiptNumber(item.receipt_number)}
                                                        </Link>
                                                        {item.items_count > 1 && (
                                                            <span className="ml-1 text-[10px] font-medium px-1.5 py-0.2 rounded bg-indigo-50 text-indigo-700 border border-indigo-100">
                                                                {item.items_count} items
                                                            </span>
                                                        )}
                                                    </td>

                                                    {/* Payment Date */}
                                                    <td className="py-2 px-3 text-slate-600 whitespace-nowrap text-[11px]">
                                                        <div className="font-medium text-slate-900">{item.payment_date}</div>
                                                        {item.created_at && (
                                                            <div className="text-[10px] text-slate-400 font-mono" title={`Recorded at: ${item.created_at}`}>
                                                                {item.created_at}
                                                            </div>
                                                        )}
                                                    </td>

                                                    {/* Student Details */}
                                                    <td className="py-2 px-3">
                                                        <div className="font-semibold text-slate-900 leading-snug">
                                                            {item.student_name}
                                                        </div>
                                                        <div className="text-[10px] text-slate-500 flex items-center gap-1 mt-0.5">
                                                            <span>Class: {item.class_name} {item.section_name ? `(${item.section_name})` : ''}</span>
                                                            <span>•</span>
                                                            <span className="font-mono">ID: {item.admission_number}</span>
                                                        </div>
                                                    </td>

                                                    {/* Fee Items Collected */}
                                                    <td className="py-2 px-3">
                                                        <div className="font-medium text-slate-900 leading-tight flex flex-wrap items-center gap-1.5">
                                                            <span>{item.fee_items_summary}</span>
                                                            {item.academic_year_name && (
                                                                <span className="text-[10px] font-semibold px-1.5 py-0.2 rounded bg-slate-100 text-slate-700 border border-slate-200">
                                                                    {item.academic_year_name}
                                                                </span>
                                                            )}
                                                        </div>
                                                    </td>

                                                    {/* Method */}
                                                    <td className="py-2 px-3">
                                                        {getPaymentMethodBadge(item.payment_method)}
                                                    </td>

                                                    {/* Paid Amount */}
                                                    <td className="py-2 px-3 text-right">
                                                        <span className="font-mono font-bold text-slate-950 text-xs">
                                                            ৳{formatAmount(item.paid_amount)}
                                                        </span>
                                                        {item.discount > 0 && (
                                                            <div className="text-[10px] text-amber-600">
                                                                Disc: -৳{formatAmount(item.discount)}
                                                            </div>
                                                        )}
                                                    </td>

                                                    {/* Cashier */}
                                                    <td className="py-2 px-3 text-slate-600 text-[11px]">
                                                        {item.collector_name}
                                                    </td>

                                                    {/* Actions */}
                                                    <td className="py-2 px-3 text-right">
                                                        <div className="inline-flex items-center gap-1">
                                                            <Link
                                                                href={`/fee-collections/${item.id}/receipt`}
                                                                className="p-1 rounded text-indigo-600 hover:bg-indigo-50 transition cursor-pointer"
                                                                title="Print Money Receipt"
                                                            >
                                                                <Printer className="w-3.5 h-3.5 shrink-0" />
                                                            </Link>
                                                            {canMutate && (
                                                                <Link
                                                                    href={`/fee-collections/${item.id}/edit`}
                                                                    className="p-1 rounded text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition cursor-pointer"
                                                                    title="Edit Receipt"
                                                                >
                                                                    <Pencil className="w-3.5 h-3.5 shrink-0" />
                                                                </Link>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    ) : (
                        <>
                            {/* Mobile Card Feed (< md): Outstanding Dues */}
                            <div className="block md:hidden divide-y divide-slate-100">
                                {collections.data.length === 0 ? (
                                    <div className="py-8 text-center text-slate-500">
                                        <CheckCircle2 className="w-8 h-8 text-emerald-500 mx-auto mb-1" />
                                        <p className="text-xs font-semibold text-slate-700">No outstanding dues found</p>
                                        <p className="text-[11px] text-slate-400">All fees for this criteria are up to date!</p>
                                    </div>
                                ) : (
                                    collections.data.map((item) => {
                                        const isOverdue = item.status === 'overdue';
                                        return (
                                            <div key={item.id} className="p-3.5 space-y-2.5 active:bg-slate-50/50 transition-colors">
                                                <div className="flex items-start justify-between gap-2">
                                                    <div>
                                                        <p className="text-xs font-bold text-slate-900 leading-snug">{item.student_name}</p>
                                                        <p className="text-[10px] text-slate-400 font-mono mt-0.5">
                                                            Class: {item.class_name} {item.section_name ? `(${item.section_name})` : ''} · ID: {item.admission_number}
                                                        </p>
                                                    </div>
                                                    <div className="text-right shrink-0">
                                                        <span className={`font-mono font-bold text-sm block ${isOverdue ? 'text-rose-600' : 'text-amber-600'}`}>
                                                            ৳{formatAmount(item.total_amount)}
                                                        </span>
                                                        <span className={`text-[10px] font-bold px-2 py-0.2 rounded-full uppercase tracking-wider border inline-block mt-0.5 ${
                                                            isOverdue
                                                                ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                                : 'bg-amber-50 text-amber-700 border-amber-200'
                                                        }`}>
                                                            {item.status}
                                                        </span>
                                                    </div>
                                                </div>

                                                <div className="flex items-center justify-between gap-2 text-[11px] bg-slate-50 p-2 rounded-lg border border-slate-100">
                                                    <div className="flex items-center gap-1.5 min-w-0">
                                                        <span className="font-semibold text-slate-800 truncate">{item.fee_type_name}</span>
                                                        {item.academic_year_name && (
                                                            <span className="text-[9.5px] font-semibold px-1.5 py-0.2 rounded bg-white text-slate-700 border border-slate-200 shrink-0">
                                                                {item.academic_year_name}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <span className="text-slate-500 font-mono text-[10px] shrink-0">
                                                        {item.period} {item.due_date ? `(Due: ${item.due_date})` : ''}
                                                    </span>
                                                </div>

                                                <div className="flex items-center justify-between pt-1 border-t border-slate-100">
                                                    <div className="text-[10px] text-slate-400">
                                                        Fee: ৳{formatAmount(item.amount)} {item.late_fee > 0 ? `+ ৳${formatAmount(item.late_fee)} fine` : ''}
                                                    </div>
                                                    <Link
                                                        href={`/fee-collections/create?student_id=${item.student_id}`}
                                                        className="px-3 py-1.5 text-xs font-bold rounded-md bg-emerald-600 hover:bg-emerald-700 text-white inline-flex items-center gap-1.5 transition-colors shadow-xs"
                                                    >
                                                        <Plus className="w-3.5 h-3.5" /> Collect Now
                                                    </Link>
                                                </div>
                                            </div>
                                        );
                                    })
                                )}
                            </div>

                            {/* Desktop Table (>= md): Outstanding Dues */}
                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-left text-xs border-collapse">
                                    <thead>
                                        <tr className="border-b border-slate-200 bg-slate-50 text-slate-600 font-semibold text-[11px] uppercase tracking-wider">
                                            <th className="py-2.5 px-3">#</th>
                                            <th className="py-2.5 px-3">Student Details</th>
                                            <th className="py-2.5 px-3">Fee Type</th>
                                            <th className="py-2.5 px-3">Due Period</th>
                                            <th className="py-2.5 px-3 text-right">Original Fee</th>
                                            <th className="py-2.5 px-3 text-right">Late Fine</th>
                                            <th className="py-2.5 px-3 text-right">Total Due (৳)</th>
                                            <th className="py-2.5 px-3 text-center">Status</th>
                                            <th className="py-2.5 px-3 text-right">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 text-slate-700">
                                        {collections.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={9} className="py-8 text-center text-slate-500">
                                                    <div className="w-9 h-9 rounded-full bg-emerald-50 text-emerald-600 mx-auto inline-flex items-center justify-center mb-1 shrink-0">
                                                        <CheckCircle2 className="w-4 h-4 shrink-0" />
                                                    </div>
                                                    <p className="text-xs font-semibold text-slate-700">No outstanding dues found</p>
                                                    <p className="text-[11px] text-slate-400">All fees for this criteria are up to date!</p>
                                                </td>
                                            </tr>
                                        ) : (
                                            collections.data.map((item, idx) => {
                                                const isOverdue = item.status === 'overdue';

                                                return (
                                                    <tr key={item.id} className="hover:bg-slate-50/70 transition">
                                                        <td className="py-2 px-3 text-slate-500 text-[11px]">
                                                            {collections.from ? collections.from + idx : idx + 1}
                                                        </td>

                                                        {/* Student Details */}
                                                        <td className="py-2 px-3">
                                                            <div className="font-semibold text-slate-900 leading-snug">
                                                                {item.student_name}
                                                            </div>
                                                            <div className="text-[10px] text-slate-500 flex items-center gap-1 mt-0.5">
                                                                <span>Class: {item.class_name} {item.section_name ? `(${item.section_name})` : ''}</span>
                                                                <span>•</span>
                                                                <span>Roll: {item.roll_number || 'N/A'}</span>
                                                                <span>•</span>
                                                                <span className="font-mono">ID: {item.admission_number}</span>
                                                            </div>
                                                        </td>

                                                        {/* Fee Type */}
                                                        <td className="py-2 px-3 font-medium text-slate-900">
                                                            <div className="flex flex-wrap items-center gap-1.5">
                                                                <span>{item.fee_type_name}</span>
                                                                {item.academic_year_name && (
                                                                    <span className="text-[10px] font-semibold px-1.5 py-0.2 rounded bg-slate-100 text-slate-700 border border-slate-200">
                                                                        {item.academic_year_name}
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </td>

                                                        {/* Due Period */}
                                                        <td className="py-2 px-3 text-slate-600 text-[11px]">
                                                            {item.period}
                                                            {item.due_date && (
                                                                <div className="text-[10px] text-slate-400">
                                                                    Due: {item.due_date}
                                                                </div>
                                                            )}
                                                        </td>

                                                        {/* Amount */}
                                                        <td className="py-2 px-3 text-right font-mono">
                                                            ৳{formatAmount(item.amount)}
                                                        </td>

                                                        {/* Late Fee */}
                                                        <td className="py-2 px-3 text-right font-mono text-rose-600">
                                                            {item.late_fee > 0 ? `+৳${formatAmount(item.late_fee)}` : '-'}
                                                        </td>

                                                        {/* Total Due */}
                                                        <td className="py-2 px-3 text-right">
                                                            <span className={`font-mono font-bold text-xs ${
                                                                isOverdue ? 'text-rose-600' : 'text-amber-600'
                                                            }`}>
                                                                ৳{formatAmount(item.total_amount)}
                                                            </span>
                                                        </td>

                                                        {/* Status Badge */}
                                                        <td className="py-2 px-3 text-center">
                                                            <span
                                                                className={`text-[10px] font-bold px-2 py-0.5 rounded-full uppercase tracking-wider border ${
                                                                    isOverdue
                                                                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                                        : 'bg-amber-50 text-amber-700 border-amber-200'
                                                                }`}
                                                            >
                                                                {item.status}
                                                            </span>
                                                        </td>

                                                        {/* 1-Click Collect Fee Action */}
                                                        <td className="py-2 px-3 text-right">
                                                            <Link
                                                                href={`/fee-collections/create?student_id=${item.student_id}`}
                                                                className="px-2.5 py-1 text-[11px] font-bold rounded bg-emerald-600 hover:bg-emerald-700 text-white inline-flex items-center gap-1 transition cursor-pointer shadow-xs"
                                                                title="Collect this student's fee in POS counter"
                                                            >
                                                                <Plus className="w-3 h-3 shrink-0" />
                                                                Collect
                                                            </Link>
                                                        </td>
                                                    </tr>
                                                );
                                            })
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}

                    {/* 6. Clean Pagination Footer */}
                    {collections.links && collections.links.length > 3 && (
                        <div className="p-3 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-2 bg-slate-50/50">
                            <span className="text-[11px] text-slate-500">
                                Showing <span className="font-semibold text-slate-800">{collections.from ?? 0}</span> to{' '}
                                <span className="font-semibold text-slate-800">{collections.to ?? 0}</span> of{' '}
                                <span className="font-semibold text-slate-800">{collections.total}</span>{' '}
                                {currentTab === 'paid' ? 'receipts' : 'dues'}
                            </span>

                            <div className="flex items-center gap-1">
                                {collections.links.map((link, i) => {
                                    if (!link.url) {
                                        return (
                                            <span
                                                key={i}
                                                className="px-2 py-1 text-xs rounded border border-slate-200 text-slate-400 bg-white cursor-not-allowed select-none"
                                                dangerouslySetInnerHTML={{ __html: link.label }}
                                            />
                                        );
                                    }

                                    return (
                                        <Link
                                            key={i}
                                            href={link.url}
                                            preserveScroll
                                            preserveState
                                            className={`px-2 py-1 text-xs rounded border transition cursor-pointer ${
                                                link.active
                                                    ? 'bg-indigo-600 text-white border-indigo-600 font-bold'
                                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                                            }`}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    );
                                })}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {showVoucherModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
                    <div className="bg-white rounded-xl border border-slate-200 shadow-xl w-full max-w-md overflow-hidden">
                        <div className="px-5 py-4 border-b border-slate-200 flex items-center justify-between bg-slate-50">
                            <div className="flex items-center gap-2.5">
                                <div className="w-8 h-8 rounded-lg bg-slate-900 text-white flex items-center justify-center shrink-0">
                                    <FileText className="w-4 h-4" />
                                </div>
                                <div>
                                    <h3 className="text-sm font-bold text-slate-900">Collection Voucher</h3>
                                    <p className="text-[11px] text-slate-500">
                                        Word-style Black &amp; White A4 Portrait Voucher
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowVoucherModal(false)}
                                className="p-1 rounded-md text-slate-400 hover:text-slate-600 hover:bg-slate-200/70 cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="p-5 space-y-4">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                                    Select Period
                                </label>
                                <div className="grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            const today = bdToday();
                                            setVoucherMode('today');
                                            setVoucherDateFrom(today);
                                            setVoucherDateTo(today);
                                        }}
                                        className={`px-3 py-2 text-xs font-bold rounded-md border transition cursor-pointer ${
                                            voucherMode === 'today'
                                                ? 'bg-slate-900 text-white border-slate-900'
                                                : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                                        }`}
                                    >
                                        Today
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setVoucherMode('range')}
                                        className={`px-3 py-2 text-xs font-bold rounded-md border transition cursor-pointer ${
                                            voucherMode === 'range'
                                                ? 'bg-slate-900 text-white border-slate-900'
                                                : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                                        }`}
                                    >
                                        Date Range
                                    </button>
                                </div>
                            </div>

                            {voucherMode === 'range' && (
                                <div className="grid grid-cols-2 gap-3">
                                    <div>
                                        <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                                            From Date
                                        </label>
                                        <input
                                            type="date"
                                            value={voucherDateFrom}
                                            onChange={(e) => setVoucherDateFrom(e.target.value)}
                                            className="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-md focus:outline-none focus:ring-2 focus:ring-slate-500"
                                        />
                                    </div>
                                    <div>
                                        <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                                            To Date
                                        </label>
                                        <input
                                            type="date"
                                            value={voucherDateTo}
                                            onChange={(e) => setVoucherDateTo(e.target.value)}
                                            className="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-md focus:outline-none focus:ring-2 focus:ring-slate-500"
                                        />
                                    </div>
                                </div>
                            )}

                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                                        Class
                                    </label>
                                    <select
                                        value={voucherClassId}
                                        onChange={(e) => setVoucherClassId(e.target.value)}
                                        className="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-md bg-white focus:outline-none focus:ring-2 focus:ring-slate-500"
                                    >
                                        <option value="all">All Classes</option>
                                        {classes.map((c) => (
                                            <option key={c.id} value={String(c.id)}>
                                                {c.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                                        Session
                                    </label>
                                    <select
                                        value={voucherAcademicYearId}
                                        onChange={(e) => setVoucherAcademicYearId(e.target.value)}
                                        className="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-md bg-white focus:outline-none focus:ring-2 focus:ring-slate-500"
                                    >
                                        <option value="all">All Sessions</option>
                                        {academicYears.map((ay) => (
                                            <option key={ay.id} value={String(ay.id)}>
                                                {ay.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            </div>

                            <div className="pt-3 border-t border-slate-200 grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    onClick={() => {
                                        window.open(`/fee-collections/voucher?${buildVoucherQuery(true)}`, '_blank');
                                    }}
                                    className="px-3 py-2 text-xs font-bold rounded-md bg-slate-900 hover:bg-black text-white inline-flex items-center justify-center gap-1.5 cursor-pointer transition"
                                >
                                    <Printer className="w-3.5 h-3.5" />
                                    Print
                                </button>
                                <button
                                    type="button"
                                    onClick={() => {
                                        window.open(`/fee-collections/voucher?${buildVoucherQuery(true)}`, '_blank');
                                    }}
                                    title="Opens A4 Portrait voucher print dialog — choose 'Save as PDF'"
                                    className="px-3 py-2 text-xs font-bold rounded-md border border-slate-800 bg-white hover:bg-slate-100 text-slate-900 inline-flex items-center justify-center gap-1.5 cursor-pointer transition"
                                >
                                    <FileText className="w-3.5 h-3.5" />
                                    Save PDF
                                </button>
                                <a
                                    href={`/fee-collections/voucher/export?${buildVoucherQuery(false)}`}
                                    className="px-3 py-2 text-xs font-bold rounded-md border border-emerald-700 bg-emerald-50 hover:bg-emerald-100 text-emerald-900 inline-flex items-center justify-center gap-1.5 transition"
                                >
                                    <FileSpreadsheet className="w-3.5 h-3.5" />
                                    Excel (CSV)
                                </a>
                                <button
                                    type="button"
                                    onClick={() => {
                                        window.open(`/fee-collections/voucher?${buildVoucherQuery(false)}`, '_blank');
                                    }}
                                    className="px-3 py-2 text-xs font-semibold rounded-md border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 inline-flex items-center justify-center gap-1.5 cursor-pointer transition"
                                >
                                    Preview A4
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            )}

            {showClearDuesModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
                    <div className="bg-white rounded-xl border border-slate-200 shadow-xl w-full max-w-md overflow-hidden">
                        <div className="px-5 py-4 border-b border-slate-200 flex items-center justify-between bg-rose-50/70">
                            <div className="flex items-center gap-2">
                                <div className="w-8 h-8 rounded-lg bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                                    <ShieldAlert className="w-4 h-4" />
                                </div>
                                <div>
                                    <h3 className="text-sm font-bold text-slate-900">Clear Dues by Academic Year</h3>
                                    <p className="text-[11px] text-slate-500">Super Admin Authorization Required</p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => !clearingDues && setShowClearDuesModal(false)}
                                className="p-1 rounded-md text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <form onSubmit={handleClearAllDues} className="p-5 space-y-4">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">
                                    Select Academic Year
                                </label>
                                <ComboSelect
                                    value={selectedAcademicYearId !== undefined && selectedAcademicYearId !== null ? String(selectedAcademicYearId) : ''}
                                    onChange={(val) => {
                                        setSelectedAcademicYearId(val ?? '');
                                        if (clearDuesError) setClearDuesError('');
                                    }}
                                    items={academicYears.map((ay) => ({
                                        value: String(ay.id),
                                        label: `${ay.name}${ay.is_current ? ' (Current)' : ''} — ${ay.dues_count} dues (৳${formatAmount(ay.dues_amount)})`,
                                    }))}
                                    disabled={clearingDues}
                                    clearable={false}
                                />
                            </div>

                            {selectedAcademicYear && selectedAcademicYear.dues_count > 0 ? (
                                <div className="rounded-lg bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900 space-y-1">
                                    <p className="font-semibold">
                                        {selectedAcademicYear.name} Pending & Overdue Dues:{' '}
                                        <span className="font-mono">{selectedAcademicYear.dues_count}</span> items (৳
                                        {formatAmount(selectedAcademicYear.dues_amount)})
                                    </p>
                                    <p className="text-[11px] text-amber-800">
                                        Only dues for Academic Year <strong>{selectedAcademicYear.name}</strong> will be covered 100% by discount and marked as paid.{' '}
                                        <strong>No amount (৳0) will be added to any account.</strong>
                                    </p>
                                </div>
                            ) : (
                                <div className="rounded-lg bg-slate-50 border border-slate-200 p-3 text-xs text-slate-600">
                                    No pending or overdue dues found for{' '}
                                    <strong>{selectedAcademicYear?.name || 'the selected academic year'}</strong>.
                                </div>
                            )}

                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">
                                    Your login password
                                </label>
                                <input
                                    type="password"
                                    
                                    value={clearDuesPassword}
                                    onChange={(e) => {
                                        setClearDuesPassword(e.target.value);
                                        if (clearDuesError) setClearDuesError('');
                                    }}
                                    autoComplete="current-password"
                                    autoFocus
                                    disabled={clearingDues}
                                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-md focus:outline-none focus:ring-2 focus:ring-rose-500 focus:border-rose-500 font-mono"
                                />
                                {clearDuesError && (
                                    <p className="mt-1.5 text-xs text-rose-600 font-medium">{clearDuesError}</p>
                                )}
                            </div>

                            <div className="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                                <button
                                    type="button"
                                    disabled={clearingDues}
                                    onClick={() => setShowClearDuesModal(false)}
                                    className="px-3.5 py-2 text-xs font-semibold rounded-md border border-slate-200 text-slate-700 hover:bg-slate-50 cursor-pointer disabled:opacity-50"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={clearingDues || !selectedAcademicYear || selectedAcademicYear.dues_count <= 0}
                                    className="px-4 py-2 text-xs font-bold rounded-md bg-rose-600 hover:bg-rose-700 text-white inline-flex items-center gap-1.5 shadow-xs cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    <Lock className="w-3.5 h-3.5" />
                                    {clearingDues
                                        ? 'Clearing Dues...'
                                        : `Clear ${selectedAcademicYear?.name || ''} Dues`}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AuthenticatedLayout>
    );
}
