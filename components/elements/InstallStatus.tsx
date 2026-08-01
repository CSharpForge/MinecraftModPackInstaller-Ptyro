import React from 'react';

export interface InstallJobStatus {
    id: number;
    status: 'pending' | 'downloading' | 'installing' | 'completed' | 'failed';
    modpack_name: string | null;
    file_name: string | null;
    minecraft_version: string | null;
    mod_loader: string | null;
    log: string | null;
}

const statusColor: Record<string, string> = {
    pending: '#9aa1b1',
    downloading: '#eab308',
    installing: '#eab308',
    completed: '#22c55e',
    failed: '#ef4444',
};

export default ({ job }: { job: InstallJobStatus }) => (
    <div style={{ background: '#1a1e2e', border: '1px solid #2a2e3f', borderRadius: '4px', padding: '1rem', marginBottom: '1rem' }}>
        <p style={{ margin: 0, color: '#fff', fontWeight: 600 }}>
            {job.modpack_name ?? 'Modpack install'}{' '}
            <span style={{ color: statusColor[job.status] ?? '#9aa1b1', textTransform: 'uppercase', fontSize: '0.75rem' }}>
                {job.status}
            </span>
        </p>
        {(job.minecraft_version || job.mod_loader) && (
            <p style={{ margin: '0.25rem 0', color: '#9aa1b1', fontSize: '0.85rem' }}>
                Minecraft {job.minecraft_version ?? '?'} / {job.mod_loader ?? '?'}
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
