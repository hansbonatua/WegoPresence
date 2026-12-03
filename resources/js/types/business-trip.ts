import type { ApprovalHistoryResource } from './leave';

export type BusinessTripStatus =
    | 'pending'
    | 'approved'
    | 'rejected'
    | 'cancelled'
    | 'revision';

export type BusinessTripResource = {
    id: number;
    user_id: number;
    start_date: string;
    end_date: string;
    destination: string;
    purpose: string;
    notes: string | null;
    attachment: string | null;
    status: BusinessTripStatus;
    current_stage: string | null;
    approval_notes: string | null;
    approval_histories?: ApprovalHistoryResource[];
    user?: { id: number; name: string; nip: string };
    approver?: { id: number; name: string } | null;
    created_at: string;
    updated_at: string;
};

export type BusinessTripView = 'my_requests' | 'my_approvals';

export type BusinessTripFilters = {
    search: string;
    status: BusinessTripStatus | '';
    view: BusinessTripView;
};

export type BusinessTripCan = {
    manage: boolean;
};
