export type NotificationResource = {
    id: string;
    data: {
        module: string;
        module_label: string;
        request_id: number;
        requester_name: string;
        url: string;
    };
    read_at: string | null;
    created_at: string;
};
