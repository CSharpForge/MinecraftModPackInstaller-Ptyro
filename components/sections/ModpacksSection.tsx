import React, { useEffect, useRef, useState } from 'react';
import { ServerContext } from '@/state/server';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import useFlash from '@/plugins/useFlash';
import http, { httpErrorToHuman } from '@/api/http';

import ModpackCard, { Modpack, ModpackSource } from '../elements/ModpackCard';
import ModpackDetail, { ModpackFile } from '../elements/ModpackDetail';
import InstallStatus, { InstallJobStatus } from '../elements/InstallStatus';
import ModExclusionList from '../elements/ModExclusionList';
import InstallHistory, { HistoryJob } from '../elements/InstallHistory';
import UploadDropzone from '../elements/UploadDropzone';
import useJobPoll from '../hooks/useJobPoll';
import useMinecraftCheck from '../hooks/useMinecraftCheck';
import { SOURCES, MODPACK_SOURCES } from '../util/sources';
import { ACTIVE_STATUSES } from '../util/jobStatus';
import { warningColor } from '../util/statusColor';

export default () => {
    const uuid = ServerContext.useStoreState((state) => state.server.data!.uuid);
    const { addError, clearFlashes } = useFlash();

    const base = `/api/client/extensions/mcmodpack`;

    const { loading: mcLoading, isMinecraft } = useMinecraftCheck(base, uuid);

    const [source, setSource] = useState<ModpackSource>('curseforge');
    const [apiKeyMissing, setApiKeyMissing] = useState(false);
    const [sourceUnavailable, setSourceUnavailable] = useState(false);
    const [query, setQuery] = useState('');
    const [searching, setSearching] = useState(false);
    const [hasSearched, setHasSearched] = useState(false);
    const [searchUnavailable, setSearchUnavailable] = useState(false);
    const [projectIdInput, setProjectIdInput] = useState('');
    const [lookingUp, setLookingUp] = useState(false);
    const [results, setResults] = useState<Modpack[]>([]);
    const [selectedPack, setSelectedPack] = useState<Modpack | null>(null);
    const [files, setFiles] = useState<ModpackFile[]>([]);
    const [filesLoading, setFilesLoading] = useState(false);

    const [directUrlInput, setDirectUrlInput] = useState('');
    const [directUrlNameInput, setDirectUrlNameInput] = useState('');

    const [previewSubmitting, setPreviewSubmitting] = useState(false);
    const [previewTarget, setPreviewTarget] = useState<{ pack: Modpack; file: ModpackFile } | null>(null);
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);
    const [installingFinal, setInstallingFinal] = useState(false);

    const [historyJobs, setHistoryJobs] = useState<HistoryJob[]>([]);
    const [historyLoading, setHistoryLoading] = useState(false);
    const [uninstallBusy, setUninstallBusy] = useState(false);

    const [job, refreshJob] = useJobPoll<InstallJobStatus>(`${base}/servers/${uuid}/install/latest`);
    const [previewJob] = useJobPoll<InstallJobStatus>(previewUrl);

    const isJobActive = !!job && ACTIVE_STATUSES.includes(job.status);

    const dismissedJobKey = `mcmodpack:dismissedJob:${uuid}`;
    const [dismissedJobId, setDismissedJobId] = useState<number | null>(() => {
        try {
            const raw = sessionStorage.getItem(dismissedJobKey);
            return raw ? Number(raw) : null;
        } catch {
            return null;
        }
    });
    const jobRef = useRef(job);
    jobRef.current = job;

    const dismissJob = (jobId: number) => {
        setDismissedJobId(jobId);
        try {
            sessionStorage.setItem(dismissedJobKey, String(jobId));
        } catch {
            // ignore storage errors (e.g. private browsing)
        }
    };

    useEffect(() => {
        return () => {
            const lastJob = jobRef.current;
            if (lastJob && !ACTIVE_STATUSES.includes(lastJob.status)) {
                dismissJob(lastJob.id);
            }
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const visibleJob = job && job.id !== dismissedJobId ? job : null;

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

    // A stale error from a previous visit to this tab shouldn't silently
    // reappear on remount - the flash store lives outside this component.
    useEffect(() => {
        clearFlashes('modpacks');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (job && !ACTIVE_STATUSES.includes(job.status)) {
            loadHistory();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [job?.id, job?.status]);

    // Accepts an explicit source override so changeSource() can trigger a
    // default/popular search for the *new* source deterministically, without
    // relying on the timing of the setSource() state update.
    const search = (e?: React.FormEvent, sourceOverride?: ModpackSource) => {
        e?.preventDefault();
        const activeSource = sourceOverride ?? source;
        clearFlashes('modpacks');

        if (SOURCES[activeSource].requiresQuery && !query.trim()) {
            addError({ key: 'modpacks', message: `${SOURCES[activeSource].label} doesn't support browsing without a search term - type something to search for.` });
            return;
        }

        setSearching(true);
        setSelectedPack(null);

        http.get(SOURCES[activeSource].searchEndpoint!(base), { params: { query } })
            .then(({ data }) => {
                setApiKeyMissing(false);
                setSearchUnavailable(false);
                setSourceUnavailable(false);
                setResults((data.data ?? []).map((pack: Omit<Modpack, 'source' | 'id'> & { id: string | number }) => ({
                    ...pack,
                    id: String(pack.id),
                    source: activeSource,
                })));
            })
            .catch((error) => {
                const reason = error?.response?.data?.error;
                if (error?.response?.status === 409 && reason === 'no_api_key') {
                    setApiKeyMissing(true);
                } else if (error?.response?.status === 409 && reason === SOURCES[activeSource].disabledReasonKey) {
                    setSourceUnavailable(true);
                } else if (error?.response?.status === 502 && activeSource === 'curseforge') {
                    // Some CurseForge keys are scoped without /mods/search access,
                    // even though direct project-ID lookups still work.
                    setSearchUnavailable(true);
                } else {
                    addError({ key: 'modpacks', message: httpErrorToHuman(error) });
                }
            })
            .then(() => {
                setSearching(false);
                setHasSearched(true);
            });
    };

    // CurseForge/Modrinth's own search already returns a popularity-sorted
    // list for a blank query - show that by default instead of an empty
    // results list, rather than waiting for the user to manually search.
    // FTB is excluded (requiresQuery) since it has no such "browse all"
    // behavior to piggyback on.
    useEffect(() => {
        if (SOURCES['curseforge'].kind === 'search' && !SOURCES['curseforge'].requiresQuery) {
            search(undefined, 'curseforge');
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const changeSource = (next: ModpackSource) => {
        setSource(next);
        setResults([]);
        setSelectedPack(null);
        setApiKeyMissing(false);
        setSourceUnavailable(false);
        setSearchUnavailable(false);
        setHasSearched(false);
        setDirectUrlInput('');
        setDirectUrlNameInput('');
        clearFlashes('modpacks');

        // 'url' sources (Direct URL) have no searchEndpoint at all - only
        // auto-search sources that actually support search.
        if (SOURCES[next].kind === 'search' && !SOURCES[next].requiresQuery) {
            search(undefined, next);
        }
    };

    const selectPack = (pack: Modpack) => {
        setSelectedPack(pack);
        setFilesLoading(true);
        clearFlashes('modpacks');

        http.get(SOURCES[pack.source].versionsEndpoint!(base, pack.id))
            .then(({ data }) => setFiles((data.data ?? []).map((file: Omit<ModpackFile, 'id'> & { id: string | number }) => ({
                ...file,
                id: String(file.id),
            }))))
            .catch((error) => addError({ key: 'modpacks', message: httpErrorToHuman(error) }))
            .then(() => setFilesLoading(false));
    };

    // CurseForge doesn't include changelogs in its file list - fetched
    // lazily, only for whichever version the user actually expands.
    const fetchChangelog = (file: ModpackFile): Promise<string> => {
        if (!selectedPack) return Promise.reject();
        return http.get(`${base}/mods/${selectedPack.id}/files/${file.id}/changelog`).then(({ data }) => data.data ?? '');
    };

    const lookupById = (e?: React.FormEvent) => {
        e?.preventDefault();
        const idOrSlug = projectIdInput.trim();
        if (!idOrSlug) {
            addError({ key: 'modpacks', message: `Enter a ${SOURCES[source].label} project ID.` });
            return;
        }

        clearFlashes('modpacks');
        setLookingUp(true);

        http.get(SOURCES[source].lookupEndpoint!(base, idOrSlug))
            .then(({ data }) => {
                setApiKeyMissing(false);
                selectPack({ ...data.data, id: String(data.data.id), source });
            })
            .catch((error) => {
                const reason = error?.response?.data?.error;
                if (error?.response?.status === 409 && reason === 'no_api_key') {
                    setApiKeyMissing(true);
                } else if (error?.response?.status === 409 && reason === SOURCES[source].disabledReasonKey) {
                    setSourceUnavailable(true);
                } else {
                    addError({ key: 'modpacks', message: `Could not find a ${SOURCES[source].label} project with that ID.` });
                }
            })
            .then(() => setLookingUp(false));
    };

    // Instead of installing straight away, first resolve+show the pack's real
    // mod list so the user can exclude specific mods - see ModExclusionList
    // and PreviewModpackJob for why this needs a (throwaway) preview job.
    const startPreview = (file: ModpackFile) => {
        if (!selectedPack) return;
        clearFlashes('modpacks');

        const pack = selectedPack;
        setPreviewTarget({ pack, file });
        setSelectedPack(null);

        http.post(`${base}/servers/${uuid}/install/preview`, {
            source: pack.source,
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

    // Direct URL has no search/lookup/version-list step - there's only ever
    // one file, so pasting a URL goes straight to the same preview hand-off
    // every other source reaches after picking a version.
    const startDirectUrlPreview = (e?: React.FormEvent) => {
        e?.preventDefault();
        const url = directUrlInput.trim();
        if (!url) {
            addError({ key: 'modpacks', message: 'Paste a direct URL to a modpack zip.' });
            return;
        }

        clearFlashes('modpacks');
        const name = directUrlNameInput.trim() || url;
        const pack: Modpack = { id: url, source: 'direct_url', name, summary: '', downloadCount: 0 };
        const file: ModpackFile = { id: 'direct', fileName: '', displayName: name, gameVersions: [], releaseType: 1 };

        setPreviewSubmitting(true);
        setPreviewTarget({ pack, file });

        http.post(`${base}/servers/${uuid}/install/preview`, {
            source: 'direct_url',
            mod_id: url,
            file_id: 'direct',
            modpack_name: name,
            file_name: null,
        })
            .then(({ data }) => setPreviewUrl(`${base}/servers/${uuid}/install/${data.id}`))
            .catch((error) => {
                const reason = error?.response?.data?.error;
                if (error?.response?.status === 409 && reason === 'direct_url_disabled') {
                    setSourceUnavailable(true);
                } else {
                    addError({ key: 'modpacks', message: httpErrorToHuman(error) });
                }
                setPreviewTarget(null);
            })
            .then(() => setPreviewSubmitting(false));
    };

    // Upload has no search/lookup/version-list step either, same as Direct
    // URL - the file itself was already picked, so a successful upload goes
    // straight to the same preview hand-off. source_project_id becomes the
    // opaque upload id UploadController handed back; source_file_id doubles
    // as the original filename (see UploadSource's docblock) since there's
    // no platform file id for an uploaded file.
    const startUploadPreview = (uploadId: string, fileName: string) => {
        clearFlashes('modpacks');
        const pack: Modpack = { id: uploadId, source: 'upload', name: fileName, summary: '', downloadCount: 0 };
        const file: ModpackFile = { id: fileName, fileName, displayName: fileName, gameVersions: [], releaseType: 1 };

        setPreviewTarget({ pack, file });

        http.post(`${base}/servers/${uuid}/install/preview`, {
            source: 'upload',
            mod_id: uploadId,
            file_id: fileName,
            modpack_name: fileName,
            file_name: null,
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

    // Route the preview-resolve failure through the same flash mechanism
    // every other error in this file uses, instead of a bespoke inline message.
    useEffect(() => {
        if (previewJob && previewJob.status === 'failed') {
            addError({ key: 'modpacks', message: "Could not resolve this modpack's mod list." });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [previewJob?.id, previewJob?.status]);

    const confirmInstall = (excludedFileIds: string[]) => {
        if (!previewTarget) return;
        clearFlashes('modpacks');
        setInstallingFinal(true);

        http.post(`${base}/servers/${uuid}/install`, {
            source: previewTarget.pack.source,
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

        setUninstallBusy(true);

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
            })
            .then(() => setUninstallBusy(false));
    };

    if (!mcLoading && !isMinecraft) {
        return (
            <ServerContentBlock title={'Modpacks'} showFlashKey={'modpacks'}>
                <p style={{ color: '#9aa1b1', borderLeft: `3px solid ${warningColor}`, paddingLeft: '0.75rem' }}>
                    Modpacks are only available for Minecraft servers.
                </p>
            </ServerContentBlock>
        );
    }

    return (
        <ServerContentBlock title={'Modpacks'} showFlashKey={'modpacks'}>
            {visibleJob && <InstallStatus job={visibleJob} onClose={() => dismissJob(visibleJob.id)} />}

            <Can
                action={'settings.reinstall'}
                renderOnError={<p style={{ color: '#9aa1b1' }}>You do not have permission to install modpacks on this server.</p>}
            >
                {!selectedPack && !previewTarget && (
                    <div style={{ display: 'flex', flexWrap: 'wrap', gap: '0.5rem', marginBottom: '0.75rem' }}>
                        {MODPACK_SOURCES.map((option) => (
                            <button
                                key={option}
                                onClick={() => changeSource(option)}
                                disabled={searching || lookingUp || filesLoading || previewSubmitting}
                                style={{
                                    background: source === option ? '#2563eb' : '#1a1e2e',
                                    color: '#fff',
                                    border: '1px solid #2a2e3f',
                                    borderRadius: '4px',
                                    padding: '0.4rem 0.9rem',
                                    cursor: searching || lookingUp || filesLoading || previewSubmitting ? 'not-allowed' : 'pointer',
                                }}
                            >
                                {SOURCES[option].label}
                            </button>
                        ))}
                    </div>
                )}

                {apiKeyMissing ? (
                    <p style={{ color: '#9aa1b1', borderLeft: `3px solid ${warningColor}`, paddingLeft: '0.75rem' }}>
                        Modpack installer is not configured yet. Ask an administrator to set a CurseForge API key in the panel&apos;s
                        admin &rarr; Extensions &rarr; Modpack Installer settings.
                    </p>
                ) : sourceUnavailable ? (
                    <p style={{ color: '#9aa1b1', borderLeft: `3px solid ${warningColor}`, paddingLeft: '0.75rem' }}>
                        {SOURCES[source].label} is currently disabled. Ask an administrator to enable it in the panel&apos;s admin &rarr;
                        Extensions &rarr; Modpack Installer settings.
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
                            <button
                                onClick={cancelPreview}
                                style={{ background: '#374151', color: '#fff', border: 'none', borderRadius: '4px', padding: '0.5rem 1rem', cursor: 'pointer' }}
                            >
                                Back
                            </button>
                        </div>
                    ) : (
                        <div>
                            <Spinner centered />
                            <button
                                onClick={cancelPreview}
                                style={{ background: 'none', border: 'none', color: '#9aa1b1', cursor: 'pointer', padding: 0, marginTop: '0.5rem' }}
                            >
                                Cancel
                            </button>
                        </div>
                    )
                ) : selectedPack ? (
                    <ModpackDetail
                        pack={selectedPack}
                        files={files}
                        loading={filesLoading}
                        disabled={isJobActive}
                        onInstall={startPreview}
                        onBack={() => setSelectedPack(null)}
                        onFetchChangelog={selectedPack.source === 'curseforge' ? fetchChangelog : undefined}
                        alreadyInstalled={!!job?.installed}
                    />
                ) : SOURCES[source].kind === 'url' ? (
                    <form onSubmit={startDirectUrlPreview} style={{ display: 'flex', flexDirection: 'column', gap: '0.5rem', marginBottom: '1rem', maxWidth: '32rem' }}>
                        <input
                            value={directUrlInput}
                            onChange={(e) => setDirectUrlInput(e.target.value)}
                            placeholder={SOURCES.direct_url.urlPlaceholder}
                            aria-label={SOURCES.direct_url.urlPlaceholder}
                            style={{ padding: '0.5rem 0.75rem', borderRadius: '4px', border: '1px solid #2a2e3f', background: '#101322', color: '#fff' }}
                        />
                        <input
                            value={directUrlNameInput}
                            onChange={(e) => setDirectUrlNameInput(e.target.value)}
                            placeholder="Optional display name"
                            aria-label="Optional display name"
                            style={{ padding: '0.5rem 0.75rem', borderRadius: '4px', border: '1px solid #2a2e3f', background: '#101322', color: '#fff' }}
                        />
                        <button
                            type="submit"
                            disabled={previewSubmitting}
                            style={{
                                background: previewSubmitting ? '#2a2e3f' : '#2563eb',
                                color: '#fff',
                                border: 'none',
                                borderRadius: '4px',
                                padding: '0.5rem 1rem',
                                cursor: previewSubmitting ? 'not-allowed' : 'pointer',
                                alignSelf: 'flex-start',
                            }}
                        >
                            {previewSubmitting ? 'Starting preview...' : 'Preview install'}
                        </button>
                    </form>
                ) : SOURCES[source].kind === 'upload' ? (
                    <UploadDropzone
                        base={base}
                        uuid={uuid}
                        accept=".zip,.mrpack"
                        label="a modpack zip or .mrpack file"
                        disabled={previewSubmitting}
                        onUploaded={startUploadPreview}
                        onError={(message) => addError({ key: 'modpacks', message })}
                        onDisabled={() => setSourceUnavailable(true)}
                    />
                ) : (
                    <>
                        <form onSubmit={search} style={{ display: 'flex', gap: '0.5rem', marginBottom: '0.5rem' }}>
                            <input
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder={`Search ${SOURCES[source].label} modpacks...`}
                                aria-label={`Search ${SOURCES[source].label} modpacks`}
                                style={{ flex: 1, padding: '0.5rem 0.75rem', borderRadius: '4px', border: '1px solid #2a2e3f', background: '#101322', color: '#fff' }}
                            />
                            <button
                                type="submit"
                                disabled={searching}
                                style={{
                                    background: searching ? '#2a2e3f' : '#2563eb',
                                    color: '#fff',
                                    border: 'none',
                                    borderRadius: '4px',
                                    padding: '0.5rem 1rem',
                                    cursor: searching ? 'not-allowed' : 'pointer',
                                }}
                            >
                                {searching ? 'Searching...' : 'Search'}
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
                                placeholder={SOURCES[source].idLookupPlaceholder}
                                aria-label={SOURCES[source].idLookupPlaceholder}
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
                        ) : results.length === 0 && hasSearched ? (
                            <p style={{ color: '#9aa1b1' }}>No {SOURCES[source].label} modpacks found{query.trim() ? ` for "${query.trim()}"` : ''}.</p>
                        ) : (
                            results.map((pack) => <ModpackCard key={`${pack.source}-${pack.id}`} pack={pack} onSelect={selectPack} />)
                        )}
                    </>
                )}

                {job?.installed && !isJobActive && !previewTarget && (
                    <div style={{ marginTop: '1rem' }}>
                        <button
                            onClick={uninstall}
                            disabled={uninstallBusy}
                            style={{
                                background: uninstallBusy ? '#4b1c1c' : '#7f1d1d',
                                color: '#fff',
                                border: 'none',
                                borderRadius: '4px',
                                padding: '0.5rem 1rem',
                                cursor: uninstallBusy ? 'not-allowed' : 'pointer',
                            }}
                        >
                            {uninstallBusy ? 'Uninstalling...' : 'Uninstall modpack'}
                        </button>
                    </div>
                )}

                <InstallHistory jobs={historyJobs} loading={historyLoading} />
            </Can>
        </ServerContentBlock>
    );
};
