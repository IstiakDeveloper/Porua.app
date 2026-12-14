import { usePage } from '@inertiajs/react';
import type { SharedData } from '@/types';

export function usePermission() {
    const { auth } = usePage<SharedData>().props;
    const isSuperAdmin = auth.user?.is_super_admin === true;
    const permissions = auth.permissions ?? [];

    const can = (permission: string): boolean => {
        if (isSuperAdmin) return true;
        return permissions.includes(permission);
    };

    const canAny = (required: string[]): boolean => {
        if (isSuperAdmin) return true;
        return required.some((perm) => permissions.includes(perm));
    };

    const canAll = (required: string[]): boolean => {
        if (isSuperAdmin) return true;
        return required.every((perm) => permissions.includes(perm));
    };

    return { can, canAny, canAll, isSuperAdmin, permissions };
}
