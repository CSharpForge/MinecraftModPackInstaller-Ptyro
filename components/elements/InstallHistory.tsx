import React from 'react';
import { statusColor, jobTypeLabel, warningColor } from '../util/statusColor';

export interface HistoryJob {
    id: number;
    job_type: 'install' | 'update' | 'uninstall' | 'preview' | 'mod_install' | 'mod_update' | 'mod_uninstall';
    status: 'pending' | 'downloading' | 'installing' | 'completed' | 'failed';
    modpack_name: string | null;
    file_name: string | null;
    minecraft_version: string | null;
    mod_loader: string | null;
    has_file_errors: boolean;
    created_at: string;
}

interface Props {
    jobs: HistoryJob[];
    loading: boolean;
}

export default ({ jobs, loading }: Props) => (
    <div style={{ marginTop: '1.5rem' }}>
        <h3 style={{ color: '#fff', marginBottom: '0.5rem' }}>Install history</h3>

        {loading ? (
            <p style={{ color: '#9aa1b1' }}>Loading history...</p>
        ) : jobs.length === 0 ? (
            <p style={{ color: '#9aa1b1' }}>No install activity yet.</p>
        ) : (
            <div style={{ overflowX: 'auto' }}>
            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                <thead>
                    <tr style={{ textAlign: 'left', color: '#9aa1b1', fontSize: '0.8rem' }}>
                        <th style={{ padding: '0.5rem 0' }}>Type</th>
                        <th>Modpack</th>
                        <th>MC / Loader</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    {jobs.map((job) => (
                        <tr key={job.id} style={{ borderTop: '1px solid #2a2e3f' }}>
                            <td style={{ padding: '0.5rem 0', color: '#fff' }}>{jobTypeLabel[job.job_type] ?? job.job_type}</td>
                            <td style={{ color: '#9aa1b1' }}>{job.modpack_name ?? '-'}</td>
                            <td style={{ color: '#9aa1b1' }}>
                                {job.minecraft_version ?? '?'} / {job.mod_loader ?? '?'}
                            </td>
                            <td>
                                <span style={{ color: statusColor[job.status] ?? '#9aa1b1', textTransform: 'uppercase', fontSize: '0.75rem' }}>
                                    {job.status}
                                </span>
                                {job.has_file_errors && <span style={{ color: warningColor, fontSize: '0.7rem', marginLeft: '0.4rem' }}>errors</span>}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            </div>
        )}
    </div>
);
