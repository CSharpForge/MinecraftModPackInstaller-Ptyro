import React from 'react';
import { statusColor, warningColor } from '../util/statusColor';
import { ModpackSource } from './ModpackCard';

export interface ModSlot {
    source: ModpackSource;
    source_project_id: string;
    installed: boolean;
    job: {
        id: number;
        status: 'pending' | 'downloading' | 'installing' | 'completed' | 'failed';
        modpack_name: string | null;
        file_name: string | null;
        has_file_errors: boolean;
    } | null;
}

interface Props {
    slots: ModSlot[];
    loading: boolean;
    busy: boolean;
    onUninstall: (slot: ModSlot) => void;
}

export default ({ slots, loading, busy, onUninstall }: Props) => {
    const installed = slots.filter((slot) => slot.installed);

    return (
        <div style={{ marginBottom: '1.5rem' }}>
            <h3 style={{ color: '#fff', marginBottom: '0.5rem' }}>Installed mods</h3>

            {loading ? (
                <p style={{ color: '#9aa1b1' }}>Loading...</p>
            ) : installed.length === 0 ? (
                <p style={{ color: '#9aa1b1' }}>No mods installed yet.</p>
            ) : (
                <div style={{ overflowX: 'auto' }}>
                <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                    <thead>
                        <tr style={{ textAlign: 'left', color: '#9aa1b1', fontSize: '0.8rem' }}>
                            <th style={{ padding: '0.5rem 0' }}>Mod</th>
                            <th>Source</th>
                            <th>Status</th>
                            <th />
                        </tr>
                    </thead>
                    <tbody>
                        {installed.map((slot) => (
                            <tr key={`${slot.source}-${slot.source_project_id}`} style={{ borderTop: '1px solid #2a2e3f' }}>
                                <td style={{ padding: '0.5rem 0', color: '#fff' }}>
                                    {slot.job?.modpack_name ?? slot.job?.file_name ?? slot.source_project_id}
                                </td>
                                <td style={{ color: '#9aa1b1', textTransform: 'capitalize' }}>{slot.source}</td>
                                <td>
                                    <span
                                        style={{
                                            color: statusColor[slot.job?.status ?? ''] ?? '#9aa1b1',
                                            textTransform: 'uppercase',
                                            fontSize: '0.75rem',
                                        }}
                                    >
                                        {slot.job?.status ?? 'unknown'}
                                    </span>
                                    {slot.job?.has_file_errors && (
                                        <span style={{ color: warningColor, fontSize: '0.7rem', marginLeft: '0.4rem' }}>errors</span>
                                    )}
                                </td>
                                <td style={{ textAlign: 'right' }}>
                                    <button
                                        disabled={busy}
                                        onClick={() => onUninstall(slot)}
                                        style={{
                                            background: busy ? '#2a2e3f' : '#7f1d1d',
                                            color: '#fff',
                                            border: 'none',
                                            borderRadius: '4px',
                                            padding: '0.3rem 0.7rem',
                                            fontSize: '0.75rem',
                                            cursor: busy ? 'not-allowed' : 'pointer',
                                        }}
                                    >
                                        Uninstall
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                </div>
            )}
        </div>
    );
};
