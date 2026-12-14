export type LeaveStatus =
    | 'pending'
    | 'approved'
    | 'rejected'
    | 'cancelled'
    | 'revision';

export type ApprovalHistoryResource = {
    id: number;
    stage: string;
    action: string;
    notes: string | null;
    created_at: string;
    actor: { id: number; name: string } | null;
};

export type LeaveResource = {
    id: number;
    user_id: number;
    start_date: string;
    end_date: string;
    reason: string;
    status: LeaveStatus;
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

export type LeaveQuota = {
    carry_over: number;
    quota: number;
    grand_total: number;
};

export type LeaveView = 'my_requests' | 'my_approvals';

export type LeaveFilters = {
    search: string;
    status: LeaveStatus | '';
    view: LeaveView;
};

export type LeaveCan = {
    manage: boolean;
};
