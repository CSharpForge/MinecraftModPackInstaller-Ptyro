import React, { useState } from 'react';
import { EggCompatibility, compatibilityColor, compatibilityLabel } from '../util/eggCompatibility';

export interface PreviewModEntry {
    projectId: string | null;
    fileId: string;
    fileName: string | null;
    displayName: string;
}

interface Props {
    entries: PreviewModEntry[];
    installing: boolean;
    compatibility: EggCompatibility | null;
    onConfirm: (excludedFileIds: string[]) => void;
    onCancel: () => void;
}

export default ({ entries, installing, compatibility, onConfirm, onCancel }: Props) => {
    const [excluded, setExcluded] = useState<Set<string>>(new Set());
    const [acknowledged, setAcknowledged] = useState(false);

    const isMismatch = compatibility?.result === 'mismatch';
    const canInstall = !installing && (!isMismatch || acknowledged);

    const toggle = (fileId: string) => {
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

            {compatibility && (
                <div
                    style={{
                        border: `1px solid ${compatibilityColor[compatibility.result]}`,
                        borderRadius: '4px',
                        padding: '0.75rem',
                        marginBottom: '1rem',
                    }}
                >
                    <p style={{ margin: 0, color: compatibilityColor[compatibility.result], fontWeight: 600 }}>
                        {compatibility.result === 'match' ? '✓ ' : compatibility.result === 'mismatch' ? '⚠ ' : ''}
                        {compatibilityLabel[compatibility.result]}
                    </p>
                    {compatibility.reasons.map((reason, i) => (
                        <p key={i} style={{ margin: '0.25rem 0 0', color: '#9aa1b1', fontSize: '0.8rem' }}>
                            {reason}
                        </p>
                    ))}
                    {isMismatch && (
                        <label style={{ display: 'flex', alignItems: 'center', gap: '0.5rem', marginTop: '0.5rem', color: '#fff', cursor: 'pointer' }}>
                            <input type="checkbox" checked={acknowledged} onChange={(e) => setAcknowledged(e.target.checked)} />
                            Install anyway
                        </label>
                    )}
                </div>
            )}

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
                        {entry.fileName && <span style={{ color: '#9aa1b1', fontSize: '0.75rem' }}>({entry.fileName})</span>}
                    </label>
                ))}
            </div>

            <button
                disabled={!canInstall}
                onClick={() => onConfirm(Array.from(excluded))}
                title={isMismatch && !acknowledged ? "Check 'Install anyway' above to continue despite the compatibility warning." : undefined}
                style={{
                    background: canInstall ? '#2563eb' : '#2a2e3f',
                    color: '#fff',
                    border: 'none',
                    borderRadius: '4px',
                    padding: '0.5rem 1rem',
                    cursor: canInstall ? 'pointer' : 'not-allowed',
                }}
            >
                {installing ? 'Installing...' : `Install ${entries.length - excluded.size} mod(s)`}
            </button>
        </div>
    );
};
