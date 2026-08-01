import React from 'react';
import { CurseForgeModpack } from './ModpackCard';

export interface CurseForgeFile {
    id: number;
    fileName: string;
    displayName: string;
    gameVersions: string[];
    releaseType: number;
}

const releaseLabel = (type: number) => (type === 1 ? 'Release' : type === 2 ? 'Beta' : 'Alpha');

interface Props {
    pack: CurseForgeModpack;
    files: CurseForgeFile[];
    loading: boolean;
    disabled: boolean;
    onInstall: (file: CurseForgeFile) => void;
    onBack: () => void;
}

export default ({ pack, files, loading, disabled, onInstall, onBack }: Props) => (
    <div>
        <button onClick={onBack} style={{ background: 'none', border: 'none', color: '#9aa1b1', cursor: 'pointer', padding: 0, marginBottom: '0.75rem' }}>
            &larr; Back to search
        </button>

        <h2 style={{ color: '#fff', marginTop: 0 }}>{pack.name}</h2>
        <p style={{ color: '#9aa1b1' }}>{pack.summary}</p>

        {loading ? (
            <p style={{ color: '#9aa1b1' }}>Loading versions...</p>
        ) : (
            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                <thead>
                    <tr style={{ textAlign: 'left', color: '#6c7383', fontSize: '0.8rem' }}>
                        <th style={{ padding: '0.5rem 0' }}>File</th>
                        <th>MC Version(s)</th>
                        <th>Type</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    {files.map((file) => (
                        <tr key={file.id} style={{ borderTop: '1px solid #2a2e3f' }}>
                            <td style={{ padding: '0.5rem 0', color: '#fff' }}>{file.displayName}</td>
                            <td style={{ color: '#9aa1b1' }}>{file.gameVersions?.slice(0, 3).join(', ')}</td>
                            <td style={{ color: '#9aa1b1' }}>{releaseLabel(file.releaseType)}</td>
                            <td style={{ textAlign: 'right' }}>
                                <button
                                    disabled={disabled}
                                    onClick={() => onInstall(file)}
                                    style={{
                                        background: disabled ? '#2a2e3f' : '#2563eb',
                                        color: '#fff',
                                        border: 'none',
                                        borderRadius: '4px',
                                        padding: '0.4rem 0.9rem',
                                        cursor: disabled ? 'not-allowed' : 'pointer',
                                    }}
                                >
                                    Install
                                </button>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        )}
    </div>
);
