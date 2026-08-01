export const statusColor: Record<string, string> = {
    pending: '#9aa1b1',
    downloading: '#3b82f6',
    installing: '#eab308',
    completed: '#22c55e',
    failed: '#ef4444',
};

/** Reserved for warning badges (skipped files, egg/loader mismatch) - kept
 * distinct from statusColor's amber "installing" so an active job that also
 * has a warning doesn't read as two different in-progress signals. */
export const warningColor = '#f97316';

export const jobTypeLabel: Record<string, string> = {
    install: 'Install',
    update: 'Update',
    uninstall: 'Uninstall',
    rollback: 'Rollback',
    preview: 'Preview',
    mod_install: 'Mod install',
    mod_update: 'Mod update',
    mod_uninstall: 'Mod uninstall',
};
