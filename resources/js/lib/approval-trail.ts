import type { ApprovalHistoryResource } from '@/types';

/**
 * Shape shared by every approvable request resource.
 */
type ApprovalTrailRequest = {
    status: string;
    current_stage: string | null;
    approver?: { id: number; name: string } | null;
    approval_histories?: ApprovalHistoryResource[];
};

const stageLabels: Record<string, string> = {
    manager: 'Manager',
    hrd: 'HRD',
    director: 'Director',
    super_admin: 'Super Admin',
    user: 'User',
};

function formatStage(stage: string | null): string | null {
    if (!stage) {
        return null;
    }

    return stageLabels[stage] ?? stage.charAt(0).toUpperCase() + stage.slice(1);
}

function latestAction(
    histories: ApprovalHistoryResource[],
    action: string,
): ApprovalHistoryResource | undefined {
    return histories.reduce<ApprovalHistoryResource | undefined>(
        (latest, history) => (history.action === action ? history : latest),
        undefined,
    );
}

/**
 * Short approval trail for an approval request listing, e.g.
 * "Disetujui: Anshari · Menunggu: HRD".
 *
 * Returns null when there is nothing meaningful to show, including legacy
 * requests created before approval histories were recorded.
 */
export function getApprovalTrail(leave: ApprovalTrailRequest): string | null {
    const histories = leave.approval_histories ?? [];

    if (leave.status === 'cancelled') {
        return null;
    }

    if (leave.status === 'approved') {
        const approvedNames = histories
            .filter((history) => history.action === 'approved')
            .map((history) => history.actor?.name)
            .filter((name): name is string => Boolean(name));

        if (approvedNames.length > 0) {
            return `Disetujui: ${approvedNames.join(', ')}`;
        }

        return leave.approver?.name
            ? `Disetujui: ${leave.approver.name}`
            : null;
    }

    if (leave.status === 'revision') {
        const rejected = latestAction(histories, 'rejected');
        const name = rejected?.actor?.name ?? leave.approver?.name;

        if (!name) {
            return null;
        }

        const stage = formatStage(rejected?.stage ?? leave.current_stage);

        return stage
            ? `Dikembalikan oleh: ${name} (${stage})`
            : `Dikembalikan oleh: ${name}`;
    }

    if (leave.status !== 'pending' || histories.length === 0) {
        return null;
    }

    const approvedNames = histories
        .filter((history) => history.action === 'approved')
        .map((history) => history.actor?.name)
        .filter((name): name is string => Boolean(name));

    const waiting = formatStage(leave.current_stage);

    if (approvedNames.length === 0) {
        return waiting ? `Menunggu: ${waiting}` : null;
    }

    const approvedLabel = `Disetujui: ${approvedNames.join(', ')}`;

    return waiting ? `${approvedLabel} · Menunggu: ${waiting}` : approvedLabel;
}
