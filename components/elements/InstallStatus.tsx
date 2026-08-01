import React from 'react';
import { statusColor, jobTypeLabel, warningColor } from '../util/statusColor';
import { EggCompatibility, compatibilityColor, compatibilityLabel } from '../util/eggCompatibility';
import { isJobActive } from '../util/jobStatus';
import { PreviewModEntry } from './ModExclusionList';
import Spinner from '@/components/elements/Spinner';

export interface InstallJobStatus {
    id: number;
    job_type: 'install' | 'update' | 'uninstall' | 'rollback' | 'preview' | 'mod_install' | 'mod_update' | 'mod_uninstall';
    target_job_id: number | null;
    status: 'pending' | 'downloading' | 'installing' | 'completed' | 'failed';
    modpack_name: string | null;
    file_name: string | null;
    minecraft_version: string | null;
    mod_loader: string | null;
    egg_compatibility: EggCompatibility | null;
    has_file_errors: boolean;
    preview_result: PreviewModEntry[] | null;
    log: string | null;
    installed?: boolean;
}

export default ({ job, onClose }: { job: InstallJobStatus; onClose?: () => void }) => {
    const active = isJobActive(job.status);

    return (
    <div style={{ background: '#1a1e2e', border: '1px solid #2a2e3f', borderRadius: '4px', padding: '1rem', marginBottom: '1rem' }}>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start' }}>
            <p style={{ margin: 0, color: '#fff', fontWeight: 600, display: 'flex', alignItems: 'center' }}>
                {jobTypeLabel[job.job_type] ?? 'Modpack'}: {job.modpack_name ?? 'Modpack install'}{' '}
                <span style={{ color: statusColor[job.status] ?? '#9aa1b1', textTransform: 'uppercase', fontSize: '0.75rem', marginLeft: '0.4rem' }}>
                    {job.status}
                </span>
                {active && <Spinner />}
                {job.has_file_errors && (
                    <span style={{ color: warningColor, fontSize: '0.75rem', marginLeft: '0.5rem' }}>
                        some files were skipped
                    </span>
                )}
            </p>
            {/* Dismissing an active job would permanently hide its outcome -
                the auto-dismiss-on-unmount effect in ModpacksSection already
                guards on the same condition, this covers the manual button. */}
            {onClose && !active && (
                <button
                    onClick={onClose}
                    aria-label={'Dismiss'}
                    style={{
                        background: 'none',
                        border: 'none',
                        color: '#9aa1b1',
                        cursor: 'pointer',
                        fontSize: '1rem',
                        lineHeight: 1,
                        padding: 0,
                        marginLeft: '0.75rem',
                    }}
                >
                    &times;
                </button>
            )}
        </div>
        {(job.minecraft_version || job.mod_loader) && (
            <p style={{ margin: '0.25rem 0', color: '#9aa1b1', fontSize: '0.85rem' }}>
                Minecraft {job.minecraft_version ?? '?'} / {job.mod_loader ?? '?'}
            </p>
        )}
        {job.egg_compatibility && (
            <p style={{ margin: '0.25rem 0', color: compatibilityColor[job.egg_compatibility.result], fontSize: '0.8rem' }}>
                {compatibilityLabel[job.egg_compatibility.result]}
            </p>
        )}
        {job.log && (
            <pre
                style={{
                    background: '#101322',
                    color: '#9aa1b1',
                    padding: '0.5rem',
                    borderRadius: '4px',
                    fontSize: '0.75rem',
                    maxHeight: '160px',
                    overflowY: 'auto',
                    whiteSpace: 'pre-wrap',
                    marginBottom: 0,
                }}
            >
                {job.log}
            </pre>
        )}
    </div>
    );
};
