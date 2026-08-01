/**
 * Shared across useJobPoll and any component that needs to know whether a
 * job is still running - previously redefined identically in useJobPoll.ts
 * and ModpacksSection.tsx, which made it easy for the two to drift.
 */
export const ACTIVE_STATUSES = ['pending', 'downloading', 'installing'];

export const isJobActive = (status: string | undefined | null): boolean =>
    !!status && ACTIVE_STATUSES.includes(status);
