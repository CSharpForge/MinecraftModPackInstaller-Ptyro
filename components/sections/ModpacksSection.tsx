import React, { useEffect, useRef, useState } from 'react';
import { ServerContext } from '@/state/server';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import useFlash from '@/plugins/useFlash';
import http, { httpErrorToHuman } from '@/api/http';

import ModpackCard, { CurseForgeModpack } from '../elements/ModpackCard';
import ModpackDetail, { CurseForgeFile } from '../elements/ModpackDetail';
import InstallStatus, { InstallJobStatus } from '../elements/InstallStatus';

const ACTIVE_STATUSES = ['pending', 'downloading', 'installing'];

export default () => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { addError, clearFlashes } = useFlash();

    const base = `/api/client/extensions/modpackinstaller`;

    const [apiKeyMissing, setApiKeyMissing] = useState(false);
    const [query, setQuery] = useState('');
    const [searching, setSearching] = useState(false);
    const [searchUnavailable, setSearchUnavailable] = useState(false);
    const [projectIdInput, setProjectIdInput] = useState('');
    const [lookingUp, setLookingUp] = useState(false);
    const [results, setResults] = useState<CurseForgeModpack[]>([]);
    const [selectedPack, setSelectedPack] = useState<CurseForgeModpack | null>(null);
    const [files, setFiles] = useState<CurseForgeFile[]>([]);
    const [filesLoading, setFilesLoading] = useState(false);
    const [job, setJob] = useState<InstallJobStatus | null>(null);

    const pollRef = useRef<number | null>(null);

    const search = (e?: React.FormEvent) => {
        e?.preventDefault();
        clearFlashes('modpacks');
        setSearching(true);
        setSelectedPack(null);

        http.get(`${base}/search`, { params: { query } })
            .then(({ data }) => {
                setApiKeyMissing(false);
                setSearchUnavailable(false);
                setResults(data.data ?? []);
            })
            .catch((error) => {
                if (error?.response?.status === 409) {
                    setApiKeyMissing(true);
                } else if (error?.response?.status === 502) {
                    // Some CurseForge keys are scoped without /mods/search access,
                    // even though direct project-ID lookups still work.
                    setSearchUnavailable(true);
                } else {
                    addError({ key: 'modpacks', message: httpErrorToHuman(error) });
                }
            })
            .then(() => setSearching(false));
    };

    const selectPack = (pack: CurseForgeModpack) => {
        setSelectedPack(pack);
        setFilesLoading(true);
        clearFlashes('modpacks');

        http.get(`${base}/mods/${pack.id}/files`)
            .then(({ data }) => setFiles(data.data ?? []))
            .catch((error) => addError({ key: 'modpacks', message: httpErrorToHuman(error) }))
            .then(() => setFilesLoading(false));
    };

    const lookupById = (e?: React.FormEvent) => {
        e?.preventDefault();
        const modId = parseInt(projectIdInput.trim(), 10);
        if (!modId) {
            addError({ key: 'modpacks', message: 'Enter a numeric CurseForge project ID.' });
            return;
        }

        clearFlashes('modpacks');
        setLookingUp(true);

        http.get(`${base}/mods/${modId}`)
            .then(({ data }) => {
                setApiKeyMissing(false);
                selectPack(data.data);
            })
            .catch((error) => {
                if (error?.response?.status === 409) {
                    setApiKeyMissing(true);
                } else {
                    addError({ key: 'modpacks', message: 'Could not find a CurseForge project with that ID.' });
                }
            })
            .then(() => setLookingUp(false));
    };

    const install = (file: CurseForgeFile) => {
        if (!selectedPack) return;
        clearFlashes('modpacks');

        http.post(`${base}/servers/${uuid}/install`, {
            mod_id: selectedPack.id,
            file_id: file.id,
            modpack_name: selectedPack.name,
            file_name: file.fileName,
        })
            .then(() => {
                setSelectedPack(null);
                pollJob();
            })
            .catch((error) => {
                if (error?.response?.status === 409) {
                    addError({ key: 'modpacks', message: 'An install is already in progress for this server.' });
                } else {
                    addError({ key: 'modpacks', message: httpErrorToHuman(error) });
                }
            });
    };

    const pollJob = () => {
        http.get(`${base}/servers/${uuid}/install/latest`)
            .then(({ data }) => {
                setJob(data);

                if (data && ACTIVE_STATUSES.includes(data.status)) {
                    pollRef.current = window.setTimeout(pollJob, 3000);
                }
            })
            .catch(() => undefined);
    };

    useEffect(() => {
        pollJob();
        return () => {
            if (pollRef.current) window.clearTimeout(pollRef.current);
        };
    }, []);

    return (
        <ServerContentBlock title={'Modpacks'}>
            {job && <InstallStatus job={job} />}

            <Can
                action={'settings.reinstall'}
                renderOnError={<p style={{ color: '#9aa1b1' }}>You do not have permission to install modpacks on this server.</p>}
            >
                {apiKeyMissing ? (
                    <p style={{ color: '#9aa1b1' }}>
                        Modpack installer is not configured yet. Ask an administrator to set a CurseForge API key in the panel&apos;s
                        admin &rarr; Extensions &rarr; Modpack Installer settings.
                    </p>
                ) : selectedPack ? (
                    <ModpackDetail
                        pack={selectedPack}
                        files={files}
                        loading={filesLoading}
                        disabled={!!job && ACTIVE_STATUSES.includes(job.status)}
                        onInstall={install}
                        onBack={() => setSelectedPack(null)}
                    />
                ) : (
                    <>
                        <form onSubmit={search} style={{ display: 'flex', gap: '0.5rem', marginBottom: '0.5rem' }}>
                            <input
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder="Search CurseForge modpacks..."
                                style={{ flex: 1, padding: '0.5rem 0.75rem', borderRadius: '4px', border: '1px solid #2a2e3f', background: '#101322', color: '#fff' }}
                            />
                            <button
                                type="submit"
                                style={{ background: '#2563eb', color: '#fff', border: 'none', borderRadius: '4px', padding: '0.5rem 1rem', cursor: 'pointer' }}
                            >
                                Search
                            </button>
                        </form>

                        {searchUnavailable && (
                            <p style={{ color: '#eab308', fontSize: '0.85rem', marginTop: 0 }}>
                                Search isn&apos;t available for the configured CurseForge API key. Use the project ID lookup below instead.
                            </p>
                        )}

                        <form onSubmit={lookupById} style={{ display: 'flex', gap: '0.5rem', marginBottom: '1rem' }}>
                            <input
                                value={projectIdInput}
                                onChange={(e) => setProjectIdInput(e.target.value)}
                                placeholder="...or paste a CurseForge project ID (see 'About Project' on the pack's curseforge.com page)"
                                style={{ flex: 1, padding: '0.5rem 0.75rem', borderRadius: '4px', border: '1px solid #2a2e3f', background: '#101322', color: '#fff' }}
                            />
                            <button
                                type="submit"
                                disabled={lookingUp}
                                style={{ background: '#374151', color: '#fff', border: 'none', borderRadius: '4px', padding: '0.5rem 1rem', cursor: 'pointer' }}
                            >
                                {lookingUp ? 'Looking up...' : 'Look up'}
                            </button>
                        </form>

                        {searching ? (
                            <Spinner centered />
                        ) : (
                            results.map((pack) => <ModpackCard key={pack.id} pack={pack} onSelect={selectPack} />)
                        )}
                    </>
                )}
            </Can>
        </ServerContentBlock>
    );
};
