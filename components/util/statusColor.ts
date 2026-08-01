export const statusColor: Record<string, string> = {
    pending: '#9aa1b1',
    downloading: '#eab308',
    installing: '#eab308',
    completed: '#22c55e',
    failed: '#ef4444',
};

export const jobTypeLabel: Record<string, string> = {
    install: 'Install',
    update: 'Update',
    uninstall: 'Uninstall',
    rollback: 'Rollback',
    preview: 'Preview',
};
