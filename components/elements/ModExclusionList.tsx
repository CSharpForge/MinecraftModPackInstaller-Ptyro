import React, { useState } from 'react';

export interface PreviewModEntry {
    projectId: number | null;
    fileId: number;
    fileName: string | null;
    displayName: string;
}

interface Props {
    entries: PreviewModEntry[];
    installing: boolean;
    onConfirm: (excludedFileIds: number[]) => void;
    onCancel: () => void;
}

export default ({ entries, installing, onConfirm, onCancel }: Props) => {
    const [excluded, setExcluded] = useState<Set<number>>(new Set());

    const toggle = (fileId: number) => {
        setExcluded((prev) => {
            const next = new Set(prev);
            next.has(fileId) ? next.delete(fileId) : next.add(fileId);
            return next;
        });
    };

    return (
        <div>
            <button
                onClick={onCancel}
                style={{ background: 'none', border: 'none', color: '#9aa1b1', cursor: 'pointer', padding: 0, marginBottom: '0.75rem' }}
            >
                &larr; Back
            </button>

            <h2 style={{ color: '#fff', marginTop: 0 }}>Choose mods to install</h2>
            <p style={{ color: '#9aa1b1', fontSize: '0.85rem' }}>
                Uncheck anything you don&apos;t want installed. {entries.length} mod(s) resolved from this modpack.
            </p>

            <div style={{ maxHeight: '320px', overflowY: 'auto', border: '1px solid #2a2e3f', borderRadius: '4px', marginBottom: '1rem' }}>
                {entries.map((entry) => (
                    <label
                        key={entry.fileId}
                        style={{
                            display: 'flex',
                            alignItems: 'center',
                            gap: '0.5rem',
                            padding: '0.5rem 0.75rem',
                            borderBottom: '1px solid #2a2e3f',
                            cursor: 'pointer',
                        }}
                    >
                        <input type="checkbox" checked={!excluded.has(entry.fileId)} onChange={() => toggle(entry.fileId)} />
                        <span style={{ color: '#fff' }}>{entry.displayName}</span>
                        {entry.fileName && <span style={{ color: '#6c7383', fontSize: '0.75rem' }}>({entry.fileName})</span>}
                    </label>
                ))}
            </div>

            <button
                disabled={installing}
                onClick={() => onConfirm(Array.from(excluded))}
                style={{
                    background: installing ? '#2a2e3f' : '#2563eb',
                    color: '#fff',
                    border: 'none',
                    borderRadius: '4px',
                    padding: '0.5rem 1rem',
                    cursor: installing ? 'not-allowed' : 'pointer',
                }}
            >
                {installing ? 'Installing...' : `Install ${entries.length - excluded.size} mod(s)`}
            </button>
        </div>
    );
};
