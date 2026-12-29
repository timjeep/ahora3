export const JOB_STATUS_LABELS = {
    created: 'Created',
    in_progress: 'In progress',
    completed: 'Completed',
    cancelled: 'Cancelled',
};

export function jobStatusLabel(status) {
    return JOB_STATUS_LABELS[status] ?? status ?? 'Not Set';
}
