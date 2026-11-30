import { Exam } from '@/types/exam';

export type ExamStatus = 'upcoming' | 'ongoing' | 'completed' | 'cancelled';

export interface ExamTypePreset {
    label: string;
    type: Exam['exam_type'];
    kind: 'semester' | 'annual' | 'class_test';
    term: number | null;
    nameSuffix: string;
    hint: string;
}

export const EXAM_TYPE_PRESETS: ExamTypePreset[] = [
    {
        label: 'Semester 1',
        type: 'first_term',
        kind: 'semester',
        term: 1,
        nameSuffix: 'Semester 1 Examination',
        hint: 'First half-yearly term',
    },
    {
        label: 'Semester 2',
        type: 'mid_term',
        kind: 'semester',
        term: 2,
        nameSuffix: 'Semester 2 Examination',
        hint: 'Second term evaluation',
    },
    {
        label: 'Annual',
        type: 'final',
        kind: 'annual',
        term: null,
        nameSuffix: 'Annual Examination',
        hint: 'Final promotion exam',
    },
    {
        label: 'Class Test',
        type: 'test',
        kind: 'class_test',
        term: null,
        nameSuffix: 'Class Test',
        hint: 'Quick test, no exam fee',
    },
    {
        label: 'Practical',
        type: 'practical',
        kind: 'semester',
        term: null,
        nameSuffix: 'Practical Examination',
        hint: 'Lab / practical assessment',
    },
];

export const EXAM_TYPE_LABELS: Record<string, string> = {
    first_term: 'Semester 1',
    mid_term: 'Semester 2',
    final: 'Annual',
    test: 'Class Test',
    practical: 'Practical',
};

export function toDateInputValue(value?: string | null): string {
    if (!value) return '';
    const match = String(value).match(/^\d{4}-\d{2}-\d{2}/);
    if (match) return match[0];
    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) return '';
    return parsed.toISOString().slice(0, 10);
}

export function toTimeInputValue(value?: string | null, fallback = '10:00'): string {
    if (!value) return fallback;
    const str = String(value).trim();

    // Handle 12-hour format like "09:00 AM" or "01:30 PM"
    const ampmMatch = str.match(/^(\d{1,2}):(\d{2})\s*(AM|PM)$/i);
    if (ampmMatch) {
        let hours = parseInt(ampmMatch[1], 10);
        const minutes = ampmMatch[2];
        const meridiem = ampmMatch[3].toUpperCase();
        if (meridiem === 'PM' && hours < 12) hours += 12;
        if (meridiem === 'AM' && hours === 12) hours = 0;
        return `${String(hours).padStart(2, '0')}:${minutes}`;
    }

    // Handle 24-hour format like "09:00:00" or "09:00"
    const hhmmMatch = str.match(/^(\d{1,2}):(\d{2})/);
    if (hhmmMatch) {
        return `${hhmmMatch[1].padStart(2, '0')}:${hhmmMatch[2]}`;
    }

    return fallback;
}

export function getTodayDateString(): string {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

export function resolveExamStatus(
    startDate?: string | null,
    endDate?: string | null,
    isCancelled = false
): ExamStatus {
    if (isCancelled) return 'cancelled';

    const start = toDateInputValue(startDate);
    const end = toDateInputValue(endDate);
    if (!start || !end) return 'upcoming';

    const today = getTodayDateString();
    if (today < start) return 'upcoming';
    if (today <= end) return 'ongoing';
    return 'completed';
}

function diffDays(fromDate: string, toDate: string): number {
    const a = new Date(`${fromDate}T00:00:00`);
    const b = new Date(`${toDate}T00:00:00`);
    return Math.round((b.getTime() - a.getTime()) / (1000 * 60 * 60 * 24));
}

export function getExamDurationDays(startDate?: string | null, endDate?: string | null): number | null {
    const start = toDateInputValue(startDate);
    const end = toDateInputValue(endDate);
    if (!start || !end) return null;
    const days = diffDays(start, end) + 1;
    return days > 0 ? days : null;
}

export function getExamTimelineHint(
    startDate?: string | null,
    endDate?: string | null,
    status?: string
): string {
    if (status === 'cancelled') return 'Exam cancelled';
    const start = toDateInputValue(startDate);
    const end = toDateInputValue(endDate);
    if (!start || !end) return 'Dates not set';

    const today = getTodayDateString();

    if (today < start) {
        const days = diffDays(today, start);
        if (days === 1) return 'Starts tomorrow';
        return `Starts in ${days} days`;
    }

    if (today <= end) {
        const total = diffDays(start, end) + 1;
        const current = diffDays(start, today) + 1;
        if (total === 1) return 'Happening today';
        return `Day ${current} of ${total}`;
    }

    const endedAgo = diffDays(end, today);
    if (endedAgo === 1) return 'Ended yesterday';
    return `Ended ${endedAgo} days ago`;
}

export function getExamKindLabel(exam: Pick<Exam, 'exam_kind' | 'term_number' | 'exam_type'>): string {
    if (exam.exam_kind === 'annual') return 'Annual';
    if (exam.exam_kind === 'class_test') return 'Class Test';
    if (exam.exam_kind === 'semester' && exam.term_number) return `Semester ${exam.term_number}`;
    return EXAM_TYPE_LABELS[exam.exam_type] || exam.exam_type.replace(/_/g, ' ');
}

export const STATUS_STYLE_MAP: Record<
    ExamStatus,
    { label: string; badgeClass: string; dotClass: string }
> = {
    upcoming: {
        label: 'Upcoming',
        badgeClass: 'bg-blue-50 text-blue-700 border-blue-200/80',
        dotClass: 'bg-blue-500',
    },
    ongoing: {
        label: 'Ongoing',
        badgeClass: 'bg-amber-50 text-amber-700 border-amber-200/80',
        dotClass: 'bg-amber-500',
    },
    completed: {
        label: 'Completed',
        badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200/80',
        dotClass: 'bg-emerald-500',
    },
    cancelled: {
        label: 'Cancelled',
        badgeClass: 'bg-rose-50 text-rose-700 border-rose-200/80',
        dotClass: 'bg-rose-500',
    },
};
