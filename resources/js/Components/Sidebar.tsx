import React from 'react';
import { Link, usePage } from '@inertiajs/react';
import { useInstitute } from '@/hooks/useInstitute';
import { useTerminology, Terminology } from '@/hooks/useTerminology';
import { openPwaInstallPrompt } from '@/Components/PwaInstallPrompt';
import {
    Download,
    LayoutDashboard,
    Users,
    GraduationCap,
    BookOpen,
    Calendar,
    ClipboardCheck,
    FileText,
    DollarSign,
    Library,
    Bell,
    BarChart3,
    Settings,
    ChevronRight,
    Wallet,
    Building2,
    TrendingUp,
    TrendingDown,
    UserPlus,
    Briefcase,
    User,
    Award,
    ShieldCheck,
    KeyRound,
    Layers,
    LayoutList,
    BookMarked,
    UserCircle2,
    PenLine,
    Trophy,
    Tag,
    Banknote,
    AlertCircle,
    HandCoins,
    Landmark,
    Receipt,
    PieChart,
    Scale,
    Megaphone,
    CalendarDays,
    Cpu,
    UserCheck,
    ClipboardList,
    CalendarClock,
    BookCopy,
    ArrowLeftRight,
    Calculator,
    X,
} from 'lucide-react';

interface User {
    id: number;
    name: string;
    email: string;
    is_super_admin?: boolean;
    roles?: Array<{ name: string }>;
}

interface MenuItem {
    name: string;
    href?: string;
    icon: React.ReactNode;
    roles?: string[];
    permissions?: string[];
    modes?: Array<'school' | 'coaching' | 'hybrid'>;
    children?: MenuItem[];
}

export interface MenuCategory {
    title?: string;
    roles?: string[];
    permissions?: string[];
    modes?: Array<'school' | 'coaching' | 'hybrid'>;
    items: MenuItem[];
}

const iconClass = 'w-4 h-4 shrink-0';

const getMenuCategories = (t: Terminology): MenuCategory[] => [
    {
        items: [
            { name: 'Dashboard', href: '/dashboard', icon: <LayoutDashboard className={iconClass} />, roles: ['!Teacher', '!Student', '!Parent'] },
            { name: 'Dashboard', href: '/teacher/dashboard', icon: <LayoutDashboard className={iconClass} />, roles: ['Teacher'] },
            { name: 'Dashboard', href: '/student/dashboard', icon: <LayoutDashboard className={iconClass} />, roles: ['Student'] },
            { name: 'Dashboard', href: '/parent/dashboard', icon: <LayoutDashboard className={iconClass} />, roles: ['Parent'] },
        ],
    },
    {
        title: 'Academic & Learning',
        items: [
            {
                name: t.isCoaching ? 'Courses & Batches' : (t.isHybrid ? 'Academic & Coaching' : 'Academic'),
                icon: <BookOpen className={iconClass} />,
                children: [
                    { name: t.sessionsLabel, href: '/academic-years', icon: <Calendar className={iconClass} />, permissions: ['view_classes', 'create_classes', 'edit_classes', 'delete_classes'] },
                    { name: t.isHybrid ? 'Classes (School)' : t.classesLabel, href: '/classes', icon: <Layers className={iconClass} />, permissions: ['view_classes', 'create_classes', 'edit_classes', 'delete_classes'], modes: ['school', 'hybrid'] },
                    { name: t.isHybrid ? 'Sections (School)' : t.sectionsLabel, href: '/sections', icon: <LayoutList className={iconClass} />, permissions: ['view_classes', 'create_classes', 'edit_classes', 'delete_classes'], modes: ['school', 'hybrid'] },
                    { name: t.isHybrid ? 'Courses (Coaching)' : 'Courses', href: '/courses', icon: <BookCopy className={iconClass} />, permissions: ['view_courses', 'create_courses', 'edit_courses', 'delete_courses'], modes: ['coaching', 'hybrid'] },
                    { name: t.isHybrid ? 'Batches (Coaching)' : 'Batches', href: '/batches', icon: <LayoutList className={iconClass} />, permissions: ['view_batches', 'create_batches', 'edit_batches', 'delete_batches'], modes: ['coaching', 'hybrid'] },
                    { name: 'Class Routine', href: '/coaching/routine', icon: <CalendarDays className={iconClass} />, permissions: ['view_coaching_routine', 'view_batches'], modes: ['coaching', 'hybrid'] },
                    { name: t.subjectsLabel, href: '/subjects', icon: <BookMarked className={iconClass} />, permissions: ['view_subjects', 'create_subjects', 'edit_subjects', 'delete_subjects'] },
                ],
            },
            {
                name: t.studentsLabel,
                icon: <GraduationCap className={iconClass} />,
                children: [
                    { name: `All ${t.studentsLabel}`, href: '/students', icon: <GraduationCap className={iconClass} />, permissions: ['view_students', 'create_students', 'edit_students', 'delete_students'] },
                    { name: `My ${t.studentsLabel}`, href: '/teacher/students', icon: <Users className={iconClass} />, roles: ['Teacher'] },
                    { name: t.promotionLabel, href: '/student-promotions', icon: <ArrowLeftRight className={iconClass} />, permissions: ['promote_students', 'edit_students'], modes: ['school', 'hybrid'] },
                    { name: 'Parents', href: '/student-parents', icon: <UserCircle2 className={iconClass} />, permissions: ['view_students', 'create_students', 'edit_students'] },
                ],
            },
            {
                name: 'Exams',
                icon: <FileText className={iconClass} />,
                children: [
                    { name: 'All Exams', href: '/exams', icon: <FileText className={iconClass} />, permissions: ['manage_exams', 'view_exams', 'create_exams', 'edit_exams'] },
                    { name: 'Model Tests & Quizzes', href: '/model-tests', icon: <Award className={iconClass} />, permissions: ['view_model_tests', 'manage_model_tests'], modes: ['coaching', 'hybrid'] },
                    { name: 'My Exams', href: '/teacher/exams', icon: <BookCopy className={iconClass} />, roles: ['Teacher'] },
                    { name: 'Schedules', href: '/exam-schedules', icon: <Calendar className={iconClass} />, permissions: ['manage_exams', 'view_exams'] },
                    { name: 'Marks', href: '/marks', icon: <PenLine className={iconClass} />, permissions: ['manage_exams', 'view_marks', 'enter_marks', 'edit_marks'] },
                    { name: 'Grade Scale', href: '/grade-settings', icon: <Award className={iconClass} />, permissions: ['manage_exams'] },
                    { name: 'Results', href: '/results', icon: <Trophy className={iconClass} />, permissions: ['manage_exams', 'view_results', 'publish_results'] },
                    { name: 'Rechecks', href: '/mark-rechecks', icon: <PenLine className={iconClass} />, permissions: ['manage_exams', 'edit_marks'] },
                ],
            },
        ],
    },
    {
        title: 'Employee Management',
        items: [
            {
                name: 'Teachers',
                icon: <GraduationCap className={iconClass} />,
                children: [
                    { name: 'All Teachers', href: '/teachers', icon: <GraduationCap className={iconClass} />, permissions: ['view_teachers', 'create_teachers', 'edit_teachers', 'delete_teachers'] },
                    { name: 'Teacher Subjects', href: '/teacher-subjects', icon: <BookMarked className={iconClass} />, permissions: ['view_teachers', 'create_teachers'] },
                ],
            },
            {
                name: 'Attendance',
                icon: <ClipboardCheck className={iconClass} />,
                children: [
                    { name: 'Batch Attendance', href: '/coaching/attendance', icon: <UserCheck className={iconClass} />, permissions: ['view_batch_attendance', 'mark_batch_attendance'], modes: ['coaching', 'hybrid'] },
                    { name: 'View Attendance', href: '/teacher/attendance', icon: <ClipboardList className={iconClass} />, roles: ['Teacher'] },
                    { name: 'My Attendance', href: '/teacher/attendance/my', icon: <UserCheck className={iconClass} />, roles: ['Teacher'] },
                    { name: 'Live Attendance', href: '/attendance-live', icon: <UserCheck className={iconClass} />, permissions: ['view_attendance'] },
                    { name: 'Daily Attendance', href: '/teacher-attendance', icon: <ClipboardCheck className={iconClass} />, permissions: ['view_attendance', 'mark_attendance'] },
                    { name: 'Monthly View', href: '/teacher-attendance/monthly', icon: <CalendarDays className={iconClass} />, permissions: ['view_attendance'] },
                    { name: 'Attendance Report', href: '/teacher-attendance/report', icon: <FileText className={iconClass} />, permissions: ['view_attendance'] },
                    { name: 'Attendance Sheet Report', href: '/teacher-attendance/sheet-report', icon: <ClipboardList className={iconClass} />, permissions: ['view_attendance'] },
                    { name: 'Attendance Summary', href: '/attendance-summary', icon: <FileText className={iconClass} />, permissions: ['view_attendance'] },
                    { name: 'Attendance Machines', href: '/attendance-devices', icon: <Cpu className={iconClass} />, permissions: ['manage_device_settings'] },
                    { name: 'Attendance Rules', href: '/device-settings', icon: <Cpu className={iconClass} />, permissions: ['manage_device_settings'] },
                ],
            },
            {
                name: 'Leave Management',
                icon: <CalendarClock className={iconClass} />,
                children: [
                    { name: 'Leave Applications', href: '/leave-applications', icon: <ClipboardList className={iconClass} />, permissions: ['view_leaves', 'apply_leaves', 'approve_leaves'] },
                    { name: 'Leave Types & Quotas', href: '/leave-types', icon: <Tag className={iconClass} />, permissions: ['manage_leave_types'] },
                    { name: 'Leave Reports', href: '/leave-reports', icon: <FileText className={iconClass} />, permissions: ['view_leave_reports'] },
                ],
            },
            {
                name: 'My Leaves',
                href: '/teacher/leaves',
                icon: <CalendarClock className={iconClass} />,
                roles: ['Teacher'],
            },
            {
                name: 'Staff & Salary',
                icon: <Briefcase className={iconClass} />,
                children: [
                    { name: 'Salary Payments', href: '/salary-payments', icon: <DollarSign className={iconClass} />, permissions: ['view_salary', 'manage_salary'] },
                    { name: 'Provident Fund', href: '/provident-fund', icon: <Wallet className={iconClass} />, permissions: ['manage_provident_fund', 'manage_salary'] },
                ],
            },
            {
                name: 'Other Staff',
                icon: <Users className={iconClass} />,
                children: [
                    { name: 'All Staff', href: '/other-staff', icon: <Users className={iconClass} />, permissions: ['view_other_staff', 'manage_other_staff'] },
                    { name: 'Attendance Logs', href: '/other-staff-attendance', icon: <ClipboardCheck className={iconClass} />, permissions: ['view_other_staff', 'mark_staff_attendance'] },
                    { name: 'Attendance Calculator', href: '/other-staff-attendance?tab=calculator', icon: <Calculator className={iconClass} />, permissions: ['view_other_staff', 'mark_staff_attendance'] },
                ],
            },
        ],
    },
    {
        title: 'Finance & Accounts',
        items: [
            {
                name: 'Fees',
                icon: <DollarSign className={iconClass} />,
                children: [
                    { name: 'Collect Fee (POS)', href: '/fee-collections/create', icon: <Receipt className={iconClass} />, permissions: ['collect_fees', 'manage_fees'] },
                    { name: 'Collections', href: '/fee-collections', icon: <Banknote className={iconClass} />, permissions: ['collect_fees', 'manage_fees', 'view_fees'] },
                    { name: 'Batch Fees (Coaching)', href: '/coaching/fees', icon: <Layers className={iconClass} />, permissions: ['collect_fees', 'manage_fees'], modes: ['coaching', 'hybrid'] },
                    { name: 'Teacher Payouts', href: '/teacher-payouts', icon: <Calculator className={iconClass} />, permissions: ['view_teacher_payouts', 'manage_teacher_payouts'], modes: ['coaching', 'hybrid'] },
                    { name: 'Fee Types', href: '/fee-types', icon: <Tag className={iconClass} />, permissions: ['manage_fees', 'create_fee_types'] },
                    { name: 'Overdue Fees', href: '/overdue-fees', icon: <AlertCircle className={iconClass} />, permissions: ['view_fee_overdues', 'view_fees', 'manage_fees'] },
                ],
            },
            {
                name: 'Accounting',
                icon: <Wallet className={iconClass} />,
                children: [
                    { name: 'Dashboard', href: '/accounting/dashboard', icon: <LayoutDashboard className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Accounts', href: '/accounting/accounts', icon: <Landmark className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Transactions', href: '/accounting/transactions', icon: <ArrowLeftRight className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Fixed Assets', href: '/accounting/fixed-assets', icon: <Building2 className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Investors', href: '/accounting/investors', icon: <UserPlus className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Funds', href: '/accounting/funds', icon: <Briefcase className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Welfare Loans', href: '/accounting/welfare-loans', icon: <HandCoins className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Income Categories', href: '/accounting/income-categories', icon: <TrendingUp className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Expense Categories', href: '/accounting/expense-categories', icon: <TrendingDown className={iconClass} />, permissions: ['manage_accounting'] },
                ],
            },
        ],
    },
    {
        title: 'Student Portal',
        roles: ['Student'],
        items: [
            { name: 'My Profile', href: '/student/profile', icon: <User className={iconClass} />, roles: ['Student'] },
            { name: 'Attendance', href: '/student/attendance', icon: <ClipboardCheck className={iconClass} />, roles: ['Student'] },
            {
                name: 'Exams & Results',
                icon: <Award className={iconClass} />,
                roles: ['Student'],
                children: [
                    { name: 'My Exams', href: '/student/exams', icon: <FileText className={iconClass} />, roles: ['Student'] },
                    { name: 'My Results', href: '/student/results', icon: <Trophy className={iconClass} />, roles: ['Student'] },
                    { name: 'Year Sheet', href: '/student/year-sheet', icon: <Award className={iconClass} />, roles: ['Student'] },
                ],
            },
            { name: 'Fees & Invoices', href: '/student/fees', icon: <DollarSign className={iconClass} />, roles: ['Student'] },
            { name: 'Library', href: '/student/library', icon: <Library className={iconClass} />, roles: ['Student'] },
            { name: 'Notices', href: '/student/notices', icon: <Megaphone className={iconClass} />, roles: ['Student'] },
            { name: 'Events', href: '/student/events', icon: <CalendarDays className={iconClass} />, roles: ['Student'] },
            { name: 'Messages', href: '/student/messages', icon: <Bell className={iconClass} />, roles: ['Student'] },
        ],
    },
    {
        title: 'Family Portal',
        roles: ['Parent'],
        items: [
            { name: 'Attendance', href: '/parent/attendance', icon: <ClipboardCheck className={iconClass} />, roles: ['Parent'] },
            { name: 'Results', href: '/parent/exams', icon: <Award className={iconClass} />, roles: ['Parent'] },
            { name: 'Year Sheet', href: '/parent/exams/year-sheet', icon: <FileText className={iconClass} />, roles: ['Parent'] },
            { name: 'Fees', href: '/parent/fees', icon: <DollarSign className={iconClass} />, roles: ['Parent'] },
            { name: 'Calendar', href: '/parent/calendar', icon: <CalendarDays className={iconClass} />, roles: ['Parent'] },
            { name: 'Notices', href: '/parent/notices', icon: <Megaphone className={iconClass} />, roles: ['Parent'] },
            { name: 'Messages', href: '/parent/messages', icon: <Bell className={iconClass} />, roles: ['Parent'] },
            { name: 'Profile', href: '/parent/profile', icon: <User className={iconClass} />, roles: ['Parent'] },
        ],
    },
    {
        title: 'Communication & Library',
        items: [
            {
                name: 'Library',
                icon: <Library className={iconClass} />,
                children: [
                    { name: 'Books', href: '/books', icon: <BookCopy className={iconClass} />, permissions: ['manage_library', 'view_books'] },
                    { name: 'Issue/Return', href: '/book-issues', icon: <ArrowLeftRight className={iconClass} />, permissions: ['manage_library', 'issue_books', 'return_books'] },
                ],
            },
            { name: 'Notices', href: '/notices', icon: <Megaphone className={iconClass} />, permissions: ['manage_notices', 'view_notices', 'create_notices'], roles: ['!Teacher', '!Student', '!Parent'] },
            { name: 'Notices', href: '/teacher/notices', icon: <Megaphone className={iconClass} />, roles: ['Teacher'] },
            { name: 'Messages', href: '/teacher/messages', icon: <Bell className={iconClass} />, roles: ['Teacher'] },
        ],
    },
    {
        title: 'Reports & Analytics',
        items: [
            {
                name: 'Financial Reports',
                icon: <BarChart3 className={iconClass} />,
                children: [
                    { name: 'Due Report', href: '/accounting/reports/due-report', icon: <CalendarClock className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Welfare Loan Ledger', href: '/accounting/reports/staff-welfare-loan-ledger', icon: <HandCoins className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Bank Report', href: '/accounting/reports/bank-report', icon: <Landmark className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Receipt Payment', href: '/accounting/reports/receipt-payment', icon: <Receipt className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Income Expenditure', href: '/accounting/reports/income-expenditure', icon: <PieChart className={iconClass} />, permissions: ['manage_accounting'] },
                    { name: 'Balance Sheet', href: '/accounting/reports/balance-sheet', icon: <Scale className={iconClass} />, permissions: ['manage_accounting'] },
                ],
            },
        ],
    },
    {
        title: 'System & Settings',
        items: [
            {
                name: 'Users',
                icon: <Users className={iconClass} />,
                children: [
                    { name: 'All Users', href: '/users', icon: <Users className={iconClass} />, permissions: ['view_users', 'create_users', 'edit_users', 'delete_users'] },
                    { name: 'Roles', href: '/roles', icon: <ShieldCheck className={iconClass} />, permissions: ['view_roles', 'create_roles', 'edit_roles', 'delete_roles'] },
                    { name: 'Permissions', href: '/permissions', icon: <KeyRound className={iconClass} />, permissions: ['manage_permissions'] },
                ],
            },
            { name: 'Settings', href: '/settings', icon: <Settings className={iconClass} />, permissions: ['manage_settings'] },
        ],
    },
];

interface SidebarProps {
    mobileOpen?: boolean;
    onCloseMobile?: () => void;
}

export default function Sidebar({ mobileOpen = false, onCloseMobile }: SidebarProps = {}) {
    const institute = useInstitute();
    const terminology = useTerminology();
    const { url, props } = usePage<{ auth: { user: User; permissions?: string[] } }>();
    const [openMenus, setOpenMenus] = React.useState<string[]>([]);

    const user = props.auth?.user;
    const isSuperAdmin = user?.is_super_admin === true;
    const userRoles = user?.roles?.map(role => role.name) || [];
    const userPermissions = props.auth?.permissions || [];

    const categories = React.useMemo(() => getMenuCategories(terminology), [terminology]);

    const hasAccess = React.useCallback((
        itemRoles?: string[],
        itemModes?: Array<'school' | 'coaching' | 'hybrid'>,
        itemPermissions?: string[]
    ) => {
        if (itemModes && itemModes.length > 0 && !itemModes.includes(terminology.instituteType)) {
            return false;
        }

        if (itemRoles && itemRoles.length > 0) {
            const exclusions = itemRoles.filter(r => r.startsWith('!')).map(r => r.slice(1));
            const inclusions = itemRoles.filter(r => !r.startsWith('!'));

            if (exclusions.some(r => userRoles.includes(r))) {
                return false;
            }
            if (inclusions.length > 0 && !inclusions.some(r => userRoles.includes(r))) {
                return false;
            }
        }

        if (itemPermissions && itemPermissions.length > 0) {
            if (isSuperAdmin) return true;
            return itemPermissions.some(perm => userPermissions.includes(perm));
        }

        return true;
    }, [terminology.instituteType, userRoles, userPermissions, isSuperAdmin]);

    const filteredCategories = React.useMemo(() => {
        return categories
            .filter(category => hasAccess(category.roles, category.modes, category.permissions))
            .map(category => {
                const filteredItems = category.items
                    .filter(item => hasAccess(item.roles, item.modes, item.permissions))
                    .map(item => {
                        if (item.children) {
                            return {
                                ...item,
                                children: item.children.filter(child => hasAccess(child.roles, child.modes, child.permissions)),
                            };
                        }
                        return item;
                    })
                    .filter(item => !item.children || item.children.length > 0);

                return {
                    ...category,
                    items: filteredItems,
                };
            })
            .filter(category => category.items.length > 0);
    }, [categories, hasAccess]);

    const allItems = React.useMemo(() => {
        return filteredCategories.flatMap(c => c.items);
    }, [filteredCategories]);

    const collectHrefs = (items: MenuItem[]): string[] => {
        return items.flatMap((item) => {
            const own = item.href ? [item.href.split('?')[0]] : [];
            return item.children ? [...own, ...collectHrefs(item.children)] : own;
        });
    };

    const menuPaths = React.useMemo(() => collectHrefs(allItems), [allItems]);

    const isActive = (href?: string) => {
        if (!href) return false;
        if (href === '/dashboard') return url === '/dashboard';

        const [currentPath, currentQuery] = url.split('?');
        const [targetPath, targetQuery] = href.split('?');

        const isExact = currentPath === targetPath;
        const isPrefix = currentPath.startsWith(`${targetPath}/`);
        if (!isExact && !isPrefix) return false;

        // Prefer the most specific sidebar item
        if (isPrefix) {
            const hasMoreSpecific = menuPaths.some((otherPath) => {
                if (otherPath === targetPath) return false;
                const matches = currentPath === otherPath || currentPath.startsWith(`${otherPath}/`);
                return matches && otherPath.length > targetPath.length;
            });
            if (hasMoreSpecific) return false;
        }

        if (targetQuery) {
            return currentQuery ? currentQuery.includes(targetQuery) : false;
        }

        if (currentQuery && currentQuery.includes('tab=calculator')) {
            return false;
        }

        return true;
    };

    React.useEffect(() => {
        allItems.forEach((item) => {
            if (item.children) {
                const hasActiveChild = item.children.some((child) => child.href && isActive(child.href));
                if (hasActiveChild && !openMenus.includes(item.name)) {
                    setOpenMenus((prev) => [...prev, item.name]);
                }
            }
        });
    }, [url, allItems]);

    const toggleMenu = (name: string) => {
        setOpenMenus((prev) =>
            prev.includes(name) ? prev.filter((m) => m !== name) : [...prev, name]
        );
    };

    return (
        <>
            {/* Mobile Backdrop Overlay */}
            {mobileOpen && (
                <div
                    className="fixed inset-0 bg-slate-900/50 backdrop-blur-xs z-40 md:hidden transition-opacity"
                    onClick={onCloseMobile}
                    aria-hidden="true"
                />
            )}

            <aside
                className={`w-64 md:w-56 bg-white border-r border-emerald-200/80 h-screen fixed left-0 top-0 flex flex-col z-50 md:z-30 shadow-xl md:shadow-sm transition-transform duration-300 ease-in-out ${
                    mobileOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'
                }`}
            >
                <div className="p-3 border-b border-emerald-100 shrink-0 bg-emerald-600 flex items-center justify-between">
                    <Link
                        href="/"
                        onClick={() => onCloseMobile?.()}
                        className="flex items-center gap-2.5 group transition-all duration-150 hover:opacity-95 min-w-0"
                        title="Go to Home / Website"
                    >
                        <div className="w-9 h-9 bg-white rounded-lg p-1 shadow-sm flex items-center justify-center shrink-0 overflow-hidden group-hover:scale-105 transition-transform">
                            <img 
                                src={institute.logo_url || '/logo.png'} 
                                alt={institute.name} 
                                className="w-full h-full object-contain" 
                            />
                        </div>
                        <div className="min-w-0">
                            <p className="text-xs font-bold text-white truncate leading-tight tracking-tight group-hover:text-emerald-50 transition-colors" title={institute.name}>
                                {institute.name}
                            </p>
                            <div className="flex items-center gap-1 mt-0.5">
                                <span className="inline-block px-1.5 py-0.5 rounded text-[9px] font-semibold bg-emerald-700/80 text-emerald-100 border border-emerald-500/40">
                                    {terminology.modeBadgeTitle}
                                </span>
                            </div>
                        </div>
                    </Link>
                    <button
                        type="button"
                        onClick={onCloseMobile}
                        className="md:hidden p-1.5 rounded-lg text-emerald-100 hover:text-white hover:bg-emerald-700/80 transition-colors ml-1 shrink-0 cursor-pointer"
                        aria-label="Close menu"
                    >
                        <X className="w-5 h-5" />
                    </button>
                </div>

                <nav className="flex-1 overflow-y-auto py-2 px-2 bg-white space-y-3">
                    {filteredCategories.map((category, catIdx) => (
                        <div key={category.title || `cat-${catIdx}`} className="space-y-0.5">
                            {category.title && (
                                <div className="px-2 pt-2 pb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400 select-none">
                                    {category.title}
                                </div>
                            )}
                            <ul className="space-y-0.5">
                                {category.items.map((item) => (
                                    <li key={item.href || item.name}>
                                        {item.children ? (
                                            <>
                                                <button
                                                    type="button"
                                                    onClick={() => toggleMenu(item.name)}
                                                    className="w-full flex items-center justify-between gap-2 py-1.5 px-2 rounded-lg text-left text-gray-700 hover:bg-emerald-50 hover:text-emerald-800 transition-colors"
                                                >
                                                    <div className="flex items-center gap-2 min-w-0">
                                                        {item.icon}
                                                        <span className="text-xs font-medium truncate">{item.name}</span>
                                                    </div>
                                                    <ChevronRight
                                                        className={`w-3.5 h-3.5 text-gray-400 shrink-0 transition-transform ${
                                                            openMenus.includes(item.name) ? 'rotate-90' : ''
                                                        }`}
                                                    />
                                                </button>
                                                {openMenus.includes(item.name) && (
                                                    <ul className="mt-0.5 ml-4 pl-2 border-l-2 border-emerald-200 space-y-0.5">
                                                        {item.children.map((child) => (
                                                            <li key={child.href || child.name}>
                                                                <Link
                                                                    href={child.href!}
                                                                    onClick={() => onCloseMobile?.()}
                                                                    className={`flex items-center gap-2 py-1.5 px-2 rounded-lg text-xs transition-colors ${
                                                                        isActive(child.href)
                                                                            ? 'bg-emerald-50 text-emerald-800 font-medium border-l-2 -ml-0.5 pl-2.5 border-emerald-600'
                                                                            : 'text-gray-600 hover:bg-emerald-50/70 hover:text-emerald-700'
                                                                    }`}
                                                                >
                                                                    {child.icon}
                                                                    <span className="truncate">{child.name}</span>
                                                                </Link>
                                                            </li>
                                                        ))}
                                                    </ul>
                                                )}
                                            </>
                                        ) : (
                                            <Link
                                                href={item.href!}
                                                onClick={() => onCloseMobile?.()}
                                                className={`flex items-center gap-2 py-1.5 px-2 rounded-lg text-xs transition-colors ${
                                                    isActive(item.href)
                                                        ? 'bg-emerald-50 text-emerald-800 font-medium border-l-2 border-emerald-600 -ml-0.5 pl-2.5'
                                                        : 'text-gray-600 hover:bg-emerald-50/70 hover:text-emerald-700'
                                                }`}
                                            >
                                                {item.icon}
                                                <span className="truncate">{item.name}</span>
                                            </Link>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </nav>

                {/* PWA Install Button in Sidebar Footer */}
                <div className="p-3 border-t border-gray-100 bg-gray-50/50 mt-auto shrink-0">
                    <button
                        type="button"
                        onClick={() => openPwaInstallPrompt()}
                        className="w-full flex items-center justify-center gap-2 py-2 px-3 rounded-xl bg-indigo-50 hover:bg-indigo-100/80 text-indigo-700 text-xs font-bold transition-all shadow-xs"
                    >
                        <Download className="w-3.5 h-3.5 text-indigo-600" />
                        <span>Install Porua App</span>
                    </button>
                </div>
            </aside>
        </>
    );
}
