import React, { useEffect, useState } from 'react';
import { ServerContext } from '@/state/server';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import useFlash from '@/plugins/useFlash';
import http, { httpErrorToHuman } from '@/api/http';

import ModpackCard, { CurseForgeModpack } from '../elements/ModpackCard';
import ModpackDetail, { CurseForgeFile } from '../elements/ModpackDetail';
import InstallStatus, { InstallJobStatus } from '../elements/InstallStatus';
import ModExclusionList from '../elements/ModExclusionList';
import InstallHistory, { HistoryJob } from '../elements/InstallHistory';
import useJobPoll from '../hooks/useJobPoll';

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

    const [previewTarget, setPreviewTarget] = useState<{ pack: CurseForgeModpack; file: CurseForgeFile } | null>(null);
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);
    const [installingFinal, setInstallingFinal] = useState(false);

    const [historyJobs, setHistoryJobs] = useState<HistoryJob[]>([]);
    const [historyLoading, setHistoryLoading] = useState(false);
    const [rollbackBusy, setRollbackBusy] = useState(false);

    const [job, refreshJob] = useJobPoll<InstallJobStatus>(`${base}/servers/${uuid}/install/latest`);
    const [previewJob] = useJobPoll<InstallJobStatus>(previewUrl);

    const isJobActive = !!job && ACTIVE_STATUSES.includes(job.status);

    const loadHistory = () => {
        setHistoryLoading(true);
        http.get(`${base}/servers/${uuid}/install/history`)
            .then(({ data }) => setHistoryJobs(data.data ?? []))
            .catch(() => undefined)
            .then(() => setHistoryLoading(false));
    };

    useEffect(() => {
        loadHistory();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (job && !ACTIVE_STATUSES.includes(job.status)) {
            loadHistory();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [job?.id, job?.status]);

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

    // Instead of installing straight away, first resolve+show the pack's real
    // mod list so the user can exclude specific mods - see ModExclusionList
    // and PreviewModpackJob for why this needs a (throwaway) preview job.
    const startPreview = (file: CurseForgeFile) => {
        if (!selectedPack) return;
        clearFlashes('modpacks');

        const pack = selectedPack;
        setPreviewTarget({ pack, file });
        setSelectedPack(null);

        http.post(`${base}/servers/${uuid}/install/preview`, {
            mod_id: pack.id,
            file_id: file.id,
            modpack_name: pack.name,
            file_name: file.fileName,
        })
            .then(({ data }) => setPreviewUrl(`${base}/servers/${uuid}/install/${data.id}`))
            .catch((error) => {
                addError({ key: 'modpacks', message: httpErrorToHuman(error) });
                setPreviewTarget(null);
            });
    };

    const cancelPreview = () => {
        setPreviewTarget(null);
        setPreviewUrl(null);
    };

    const confirmInstall = (excludedFileIds: number[]) => {
        if (!previewTarget) return;
        clearFlashes('modpacks');
        setInstallingFinal(true);

        http.post(`${base}/servers/${uuid}/install`, {
            mod_id: previewTarget.pack.id,
            file_id: previewTarget.file.id,
            modpack_name: previewTarget.pack.name,
            file_name: previewTarget.file.fileName,
            excluded_file_ids: excludedFileIds,
        })
            .then(() => {
                setPreviewTarget(null);
                setPreviewUrl(null);
                refreshJob();
            })
            .catch((error) => {
                if (error?.response?.status === 409) {
                    addError({ key: 'modpacks', message: 'An install is already in progress for this server.' });
                } else {
                    addError({ key: 'modpacks', message: httpErrorToHuman(error) });
                }
            })
            .then(() => setInstallingFinal(false));
    };

    const uninstall = () => {
        clearFlashes('modpacks');
        // No confirmation dialog component is confirmed available in this
        // standalone repo (it doesn't include Pterodactyl core) - fall back
        // to window.confirm rather than assume one.
        if (!window.confirm('Uninstall this modpack? Files it added will be removed and anything it overwrote will be restored.')) {
            return;
        }

        http.post(`${base}/servers/${uuid}/install/uninstall`)
            .then(() => refreshJob())
            .catch((error) => {
                if (error?.response?.status === 409) {
                    const reason = error?.response?.data?.error;
                    addError({
                        key: 'modpacks',
                        message: reason === 'nothing_installed' ? 'Nothing is currently installed.' : 'An operation is already in progress for this server.',
                    });
                } else {
                    addError({ key: 'modpacks', message: httpErrorToHuman(error) });
                }
            });
    };

    const rollback = (targetJobId: number) => {
        clearFlashes('modpacks');
        setRollbackBusy(true);

        http.post(`${base}/servers/${uuid}/install/rollback`, { target_job_id: targetJobId })
            .then(() => refreshJob())
            .catch((error) => {
                if (error?.response?.status === 422) {
                    addError({ key: 'modpacks', message: 'That install is no longer a valid rollback target.' });
                } else if (error?.response?.status === 409) {
                    addError({ key: 'modpacks', message: 'An operation is already in progress for this server.' });
                } else {
                    addError({ key: 'modpacks', message: httpErrorToHuman(error) });
                }
            })
            .then(() => setRollbackBusy(false));
    };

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
                ) : previewTarget ? (
                    previewJob && previewJob.status === 'completed' && previewJob.preview_result ? (
                        <ModExclusionList
                            entries={previewJob.preview_result}
                            installing={installingFinal}
                            compatibility={previewJob.egg_compatibility}
                            onConfirm={confirmInstall}
                            onCancel={cancelPreview}
                        />
                    ) : previewJob && previewJob.status === 'failed' ? (
                        <div>
                            <p style={{ color: '#ef4444' }}>Could not resolve this modpack&apos;s mod list.</p>
                            <button
                                onClick={cancelPreview}
                                style={{ background: '#374151', color: '#fff', border: 'none', borderRadius: '4px', padding: '0.5rem 1rem', cursor: 'pointer' }}
                            >
                                Back
                            </button>
                        </div>
                    ) : (
                        <Spinner centered />
                    )
                ) : selectedPack ? (
                    <ModpackDetail
                        pack={selectedPack}
                        files={files}
                        loading={filesLoading}
                        disabled={isJobActive}
                        onInstall={startPreview}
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

                {job?.installed && !isJobActive && !previewTarget && (
                    <div style={{ marginTop: '1rem' }}>
                        <button
                            onClick={uninstall}
                            style={{ background: '#7f1d1d', color: '#fff', border: 'none', borderRadius: '4px', padding: '0.5rem 1rem', cursor: 'pointer' }}
                        >
                            Uninstall modpack
                        </button>
                    </div>
                )}

                <InstallHistory jobs={historyJobs} loading={historyLoading} busy={isJobActive || rollbackBusy} onRollback={rollback} />
            </Can>
        </ServerContentBlock>
    );
};
