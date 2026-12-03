import type { ApprovalHistoryResource } from './leave';

export type SickLeaveStatus =
    | 'pending'
    | 'approved'
    | 'rejected'
    | 'cancelled'
    | 'revision';

export type SickLeaveResource = {
    id: number;
    user_id: number;
    start_date: string;
    end_date: string;
    reason: string;
    status: SickLeaveStatus;
    current_stage: string | null;
    approval_notes: string | null;
    approval_histories?: ApprovalHistoryResource[];
    user?: {
        id: number;
        name: string;
        nip: string;
    };
    approver?: {
        id: number;
        name: string;
    } | null;
    created_at: string;
    updated_at: string;
};

export type SickLeaveView = 'my_requests' | 'my_approvals';

export type SickLeaveFilters = {
    search: string;
    status: SickLeaveStatus | '';
    view: SickLeaveView;
};

export type SickLeaveCan = {
    manage: boolean;
};
