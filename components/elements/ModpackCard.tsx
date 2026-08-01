import React, { useState } from 'react';
import { ModpackSource } from '../util/sources';

export type { ModpackSource };

export interface Modpack {
    id: string;
    source: ModpackSource;
    name: string;
    summary: string;
    downloadCount: number;
    logo?: { url: string } | null;
}

interface Props {
    pack: Modpack;
    onSelect: (pack: Modpack) => void;
}

const baseCardStyle: React.CSSProperties = {
    display: 'flex',
    gap: '0.75rem',
    padding: '0.75rem',
    background: '#1a1e2e',
    border: '1px solid #2a2e3f',
    borderRadius: '4px',
    cursor: 'pointer',
    marginBottom: '0.5rem',
};

export default ({ pack, onSelect }: Props) => {
    const [focused, setFocused] = useState(false);

    return (
        <div
            role="button"
            tabIndex={0}
            onClick={() => onSelect(pack)}
            onKeyDown={(e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    onSelect(pack);
                }
            }}
            onMouseEnter={() => setFocused(true)}
            onMouseLeave={() => setFocused(false)}
            onFocus={() => setFocused(true)}
            onBlur={() => setFocused(false)}
            style={{ ...baseCardStyle, border: focused ? '1px solid #2563eb' : baseCardStyle.border }}
        >
            {pack.logo?.url ? (
                <img src={pack.logo.url} alt={pack.name} style={{ width: 64, height: 64, borderRadius: 4, objectFit: 'cover' }} />
            ) : (
                <div style={{ width: 64, height: 64, borderRadius: 4, background: '#2a2e3f', flexShrink: 0 }} />
            )}
            <div style={{ overflow: 'hidden' }}>
                <p style={{ margin: 0, fontWeight: 600, color: '#fff' }}>{pack.name}</p>
                <p style={{ margin: '0.25rem 0', color: '#9aa1b1', fontSize: '0.85rem', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                    {pack.summary}
                </p>
                <p style={{ margin: 0, color: '#9aa1b1', fontSize: '0.75rem' }}>{pack.downloadCount.toLocaleString()} downloads</p>
            </div>
        </div>
    );
};
