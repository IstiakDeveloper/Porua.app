import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export function useFinancialPostingDate() {
    const { postingToday, auth } = usePage<SharedData>().props;

    return {
        today: postingToday,
        inputProps: { max: postingToday, readOnly: auth.user?.is_super_admin !== true },
    };
}
