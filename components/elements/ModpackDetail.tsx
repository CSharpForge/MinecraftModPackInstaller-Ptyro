import React, { useState } from 'react';
import { Modpack } from './ModpackCard';

export interface ModpackFile {
    id: string;
    fileName: string;
    displayName: string;
    gameVersions: string[];
    releaseType: number;
    /** Present inline for Modrinth (free with the version list); null/absent for CurseForge until fetched via onFetchChangelog. */
    changelog?: string | null;
}

const releaseLabel = (type: number) => (type === 1 ? 'Release' : type === 2 ? 'Beta' : type === 3 ? 'Alpha' : 'Unknown');

// CurseForge changelogs are author-authored HTML - never render third-party
// HTML directly (XSS risk), so strip tags down to plain text instead. Loses
// rich formatting, but this dashboard doesn't render markup anywhere else.
const stripHtml = (html: string) => html.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();

interface Props {
    pack: Modpack;
    files: ModpackFile[];
    loading: boolean;
    disabled: boolean;
    onInstall: (file: ModpackFile) => void;
    onBack: () => void;
    /** CurseForge changelogs aren't included in the version list - fetched lazily the first time a row is expanded. Omit for sources with no changelog support. */
    onFetchChangelog?: (file: ModpackFile) => Promise<string>;
    /** True if this pack/mod is already installed for this server - the same click becomes an update job server-side, so the button should say so. */
    alreadyInstalled?: boolean;
}

export default ({ pack, files, loading, disabled, onInstall, onBack, onFetchChangelog, alreadyInstalled }: Props) => {
    const [expandedId, setExpandedId] = useState<string | null>(null);
    const [changelogs, setChangelogs] = useState<Record<string, string>>({});
    const [changelogLoading, setChangelogLoading] = useState<string | null>(null);

    const toggleChangelog = (file: ModpackFile) => {
        if (expandedId === file.id) {
            setExpandedId(null);
            return;
        }

        setExpandedId(file.id);

        if (file.changelog != null || changelogs[file.id] !== undefined || !onFetchChangelog) {
            return;
        }

        setChangelogLoading(file.id);
        onFetchChangelog(file)
            .then((text) => setChangelogs((prev) => ({ ...prev, [file.id]: text })))
            .catch(() => setChangelogs((prev) => ({ ...prev, [file.id]: 'Could not load changelog.' })))
            .then(() => setChangelogLoading(null));
    };

    return (
        <div>
            <button onClick={onBack} style={{ background: 'none', border: 'none', color: '#9aa1b1', cursor: 'pointer', padding: 0, marginBottom: '0.75rem' }}>
                &larr; Back to search
            </button>

            <h2 style={{ color: '#fff', marginTop: 0 }}>{pack.name}</h2>
            <p style={{ color: '#9aa1b1' }}>{pack.summary}</p>

            {loading ? (
                <p style={{ color: '#9aa1b1' }}>Loading versions...</p>
            ) : (
                <div style={{ overflowX: 'auto' }}>
                <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                    <thead>
                        <tr style={{ textAlign: 'left', color: '#9aa1b1', fontSize: '0.8rem' }}>
                            <th style={{ padding: '0.5rem 0' }}>File</th>
                            <th>MC Version(s)</th>
                            <th>Type</th>
                            <th aria-label="Changelog" />
                            <th aria-label="Install" />
                        </tr>
                    </thead>
                    <tbody>
                        {files.map((file) => {
                            const changelogText = file.changelog ?? changelogs[file.id];
                            const isExpanded = expandedId === file.id;

                            return (
                                <React.Fragment key={file.id}>
                                    <tr style={{ borderTop: '1px solid #2a2e3f' }}>
                                        <td style={{ padding: '0.5rem 0', color: '#fff' }}>{file.displayName}</td>
                                        <td style={{ color: '#9aa1b1' }}>{file.gameVersions?.slice(0, 3).join(', ')}</td>
                                        <td style={{ color: '#9aa1b1' }}>{releaseLabel(file.releaseType)}</td>
                                        <td>
                                            <button
                                                onClick={() => toggleChangelog(file)}
                                                aria-expanded={isExpanded}
                                                style={{ background: 'none', border: 'none', color: '#2563eb', cursor: 'pointer', fontSize: '0.8rem', padding: 0 }}
                                            >
                                                {isExpanded ? 'Hide changelog' : 'Changelog'}
                                            </button>
                                        </td>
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
                                                {alreadyInstalled ? 'Update' : 'Install'}
                                            </button>
                                        </td>
                                    </tr>
                                    {isExpanded && (
                                        <tr>
                                            <td colSpan={5} style={{ padding: '0.5rem 0 0.75rem', color: '#9aa1b1', fontSize: '0.8rem' }}>
                                                {changelogLoading === file.id ? (
                                                    'Loading changelog...'
                                                ) : (
                                                    <div style={{ maxHeight: '200px', overflowY: 'auto', whiteSpace: 'pre-wrap' }}>
                                                        {changelogText ? stripHtml(changelogText) : 'No changelog available.'}
                                                    </div>
                                                )}
                                            </td>
                                        </tr>
                                    )}
                                </React.Fragment>
                            );
                        })}
                    </tbody>
                </table>
                </div>
            )}
        </div>
    );
};
