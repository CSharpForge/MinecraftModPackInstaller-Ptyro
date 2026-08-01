import React from 'react';
import { statusColor, jobTypeLabel } from '../util/statusColor';
import { EggCompatibility, compatibilityColor, compatibilityLabel } from '../util/eggCompatibility';
import { PreviewModEntry } from './ModExclusionList';

export interface InstallJobStatus {
    id: number;
    job_type: 'install' | 'update' | 'uninstall' | 'rollback' | 'preview';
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

export default ({ job }: { job: InstallJobStatus }) => (
    <div style={{ background: '#1a1e2e', border: '1px solid #2a2e3f', borderRadius: '4px', padding: '1rem', marginBottom: '1rem' }}>
        <p style={{ margin: 0, color: '#fff', fontWeight: 600 }}>
            {jobTypeLabel[job.job_type] ?? 'Modpack'}: {job.modpack_name ?? 'Modpack install'}{' '}
            <span style={{ color: statusColor[job.status] ?? '#9aa1b1', textTransform: 'uppercase', fontSize: '0.75rem' }}>
                {job.status}
            </span>
            {job.has_file_errors && (
                <span style={{ color: '#eab308', fontSize: '0.75rem', marginLeft: '0.5rem' }}>
                    some files were skipped
                </span>
            )}
        </p>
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
