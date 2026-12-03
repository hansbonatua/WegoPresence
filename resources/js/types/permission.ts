import type { ApprovalHistoryResource } from './leave';

export type PermissionStatus =
    | 'pending'
    | 'approved'
    | 'rejected'
    | 'cancelled'
    | 'revision';

export type PermissionType = 'personal' | 'official';

export type PermissionResource = {
    id: number;
    user_id: number;
    type: PermissionType;
    start_date: string;
    reason: string;
    status: PermissionStatus;
    current_stage: string | null;
    approval_notes: string | null;
    approval_histories?: ApprovalHistoryResource[];
    user?: {
        id: number;
        name: string;
    };
    approver?: {
        id: number;
        name: string;
    } | null;
    created_at: string;
    updated_at: string;
};

export type PermissionView = 'my_requests' | 'my_approvals';

export type PermissionFilters = {
    search: string;
    status: PermissionStatus | '';
    view: PermissionView;
};

export type PermissionCan = {
    manage: boolean;
};
