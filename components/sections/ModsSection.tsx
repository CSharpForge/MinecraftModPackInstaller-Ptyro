import React, { useEffect, useState } from 'react';
import { ServerContext } from '@/state/server';
import ServerContentBlock from '@/components/elements/ServerContentBlock';
import Spinner from '@/components/elements/Spinner';
import Can from '@/components/elements/Can';
import useFlash from '@/plugins/useFlash';
import http, { httpErrorToHuman } from '@/api/http';

import ModpackCard, { Modpack, ModpackSource } from '../elements/ModpackCard';
import ModpackDetail, { ModpackFile } from '../elements/ModpackDetail';
import InstalledModsList, { ModSlot } from '../elements/InstalledModsList';
import ModDependencyConfirm, { ResolvedDependency } from '../elements/ModDependencyConfirm';
import UploadDropzone from '../elements/UploadDropzone';
import useMinecraftCheck from '../hooks/useMinecraftCheck';
import { SOURCES, MOD_SOURCES } from '../util/sources';
import { warningColor } from '../util/statusColor';

/** Sources whose file/version metadata includes per-mod dependency info. */
const DEPENDENCY_RESOLVING_SOURCES: ModpackSource[] = ['curseforge', 'modrinth'];

/**
 * Individual mod install/manage, separate from the full-modpack flow in
 * ModpacksSection. No preview/exclusion step here (there's nothing to
 * exclude for a single mod) - clicking "Install" on a file installs it
 * directly. Unlike ModpacksSection, this doesn't live-poll an in-progress
 * job's status - the installed-mods list just refreshes once the
 * install/uninstall request resolves, which is a deliberate simplification
 * given a server can have many independent mod slots at once.
 *
 * FTB is packs-only (see util/sources.ts) so it's never offered here, only
 * on the Modpacks tab.
 */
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
    const [results, setResults] = useState<Modpack[]>([]);
    const [selectedMod, setSelectedMod] = useState<Modpack | null>(null);
    const [files, setFiles] = useState<ModpackFile[]>([]);
    const [filesLoading, setFilesLoading] = useState(false);
    const [installing, setInstalling] = useState(false);

    const [directUrlInput, setDirectUrlInput] = useState('');
    const [directUrlNameInput, setDirectUrlNameInput] = useState('');

    const [pendingFile, setPendingFile] = useState<ModpackFile | null>(null);
    const [dependencies, setDependencies] = useState<ResolvedDependency[] | null>(null);
    const [resolvingDeps, setResolvingDeps] = useState(false);

    const [slots, setSlots] = useState<ModSlot[]>([]);
    const [slotsLoading, setSlotsLoading] = useState(false);
    const [uninstallBusy, setUninstallBusy] = useState(false);

    const loadSlots = () => {
        setSlotsLoading(true);
        http.get(`${base}/servers/${uuid}/mods/history`)
            .then(({ data }) => setSlots(data.data ?? []))
            .catch(() => undefined)
            .then(() => setSlotsLoading(false));
    };

    useEffect(() => {
        loadSlots();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // A stale error from a previous visit to this tab shouldn't silently
    // reappear on remount - the flash store lives outside this component.
    useEffect(() => {
        clearFlashes('mods');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const changeSource = (next: ModpackSource) => {
        setSource(next);
        setResults([]);
        setSelectedMod(null);
        setApiKeyMissing(false);
        setSourceUnavailable(false);
        setHasSearched(false);
        setDirectUrlInput('');
        setDirectUrlNameInput('');
        clearFlashes('mods');
    };

    const search = (e?: React.FormEvent) => {
        e?.preventDefault();
        clearFlashes('mods');
        setSearching(true);
        setSelectedMod(null);

        http.get(SOURCES[source].searchModsEndpoint!(base), { params: { query } })
            .then(({ data }) => {
                setApiKeyMissing(false);
                setSourceUnavailable(false);
                setResults((data.data ?? []).map((mod: Omit<Modpack, 'source' | 'id'> & { id: string | number }) => ({
                    ...mod,
                    id: String(mod.id),
                    source,
                })));
            })
            .catch((error) => {
                const reason = error?.response?.data?.error;
                if (error?.response?.status === 409 && reason === 'no_api_key') {
                    setApiKeyMissing(true);
                } else if (error?.response?.status === 409 && reason === SOURCES[source].disabledReasonKey) {
                    setSourceUnavailable(true);
                } else {
                    addError({ key: 'mods', message: httpErrorToHuman(error) });
                }
            })
            .then(() => {
                setSearching(false);
                setHasSearched(true);
            });
    };

    const selectMod = (mod: Modpack) => {
        setSelectedMod(mod);
        setFilesLoading(true);
        clearFlashes('mods');

        http.get(SOURCES[mod.source].versionsEndpoint!(base, mod.id))
            .then(({ data }) => setFiles((data.data ?? []).map((file: Omit<ModpackFile, 'id'> & { id: string | number }) => ({
                ...file,
                id: String(file.id),
            }))))
            .catch((error) => addError({ key: 'mods', message: httpErrorToHuman(error) }))
            .then(() => setFilesLoading(false));
    };

    // CurseForge doesn't include changelogs in its file list - fetched
    // lazily, only for whichever version the user actually expands.
    const fetchChangelog = (file: ModpackFile): Promise<string> => {
        if (!selectedMod) return Promise.reject();
        return http.get(`${base}/mods/${selectedMod.id}/files/${file.id}/changelog`).then(({ data }) => data.data ?? '');
    };

    const installFile = (file: ModpackFile) => {
        if (!selectedMod) return;
        clearFlashes('mods');
        setInstalling(true);

        http.post(`${base}/servers/${uuid}/mods`, {
            source: selectedMod.source,
            mod_id: selectedMod.id,
            file_id: file.id,
            mod_name: selectedMod.name,
            file_name: file.fileName,
        })
            .then(({ data }) => {
                setSelectedMod(null);
                setPendingFile(null);
                setDependencies(null);
                // Show the new row right away (it'll read "pending"), then
                // refresh again once the job actually settles - otherwise
                // this queued async job's status never updates in the UI
                // again until an unrelated action happens to reload it.
                loadSlots();
                pollUntilDone(data.id).then(loadSlots);
            })
            .catch((error) => {
                if (error?.response?.status === 409) {
                    addError({ key: 'mods', message: 'An operation is already in progress for this server.' });
                } else {
                    addError({ key: 'mods', message: httpErrorToHuman(error) });
                }
            })
            .then(() => setInstalling(false));
    };

    // For CurseForge/Modrinth, resolve the mod's own declared dependencies
    // before installing, so the user can opt into the ones it needs -
    // resolution failing must never block installing the mod itself.
    const resolveAndConfirm = (file: ModpackFile) => {
        if (!selectedMod) return;
        const mod = selectedMod;

        if (!DEPENDENCY_RESOLVING_SOURCES.includes(mod.source)) {
            installFile(file);
            return;
        }

        clearFlashes('mods');
        setPendingFile(file);
        setResolvingDeps(true);

        http.post(`${base}/servers/${uuid}/mods/dependencies`, {
            source: mod.source,
            mod_id: mod.id,
            file_id: file.id,
            game_versions: file.gameVersions,
        })
            .then(({ data }) => {
                const notYetInstalled = (data.data as ResolvedDependency[]).filter(
                    (dep) => !slots.some((s) => s.source === mod.source && s.source_project_id === dep.source_project_id && s.installed),
                );

                if (notYetInstalled.length === 0) {
                    installFile(file);
                } else {
                    setDependencies(notYetInstalled);
                }
            })
            .catch(() => installFile(file))
            .then(() => setResolvingDeps(false));
    };

    const pollUntilDone = (jobId: number): Promise<void> =>
        new Promise((resolve) => {
            const tick = () => {
                http.get(`${base}/servers/${uuid}/mods/${jobId}`)
                    .then(({ data }) => {
                        if (data.status === 'completed' || data.status === 'failed') {
                            resolve();
                        } else {
                            setTimeout(tick, 1500);
                        }
                    })
                    .catch(() => resolve()); // don't hang the batch on a transient poll error
            };
            tick();
        });

    const installOne = (
        modSource: ModpackSource,
        projectId: string,
        fileId: string,
        name: string | null,
        fileName: string | null,
    ): Promise<void> =>
        http.post(`${base}/servers/${uuid}/mods`, { source: modSource, mod_id: projectId, file_id: fileId, mod_name: name, file_name: fileName })
            .then(({ data }) => pollUntilDone(data.id));

    // Installs the originally-selected mod, then each chosen dependency
    // sequentially (ModController::hasActiveOperation() 409s a second
    // concurrent mod job per server, so this can't fire them in parallel) -
    // each one becomes its own ordinary, independently-tracked mod slot,
    // exactly like installing it manually would.
    const confirmWithDependencies = async (selected: ResolvedDependency[]) => {
        if (!selectedMod || !pendingFile) return;
        const mod = selectedMod;
        const file = pendingFile;
        clearFlashes('mods');
        setInstalling(true);

        try {
            await installOne(mod.source, mod.id, file.id, mod.name, file.fileName);

            for (const dep of selected) {
                if (!dep.source_file_id) continue; // unresolvable - nothing sane to install
                await installOne(mod.source, dep.source_project_id, dep.source_file_id, dep.display_name, dep.file_name);
            }
        } catch (error) {
            addError({ key: 'mods', message: httpErrorToHuman(error) });
        } finally {
            setDependencies(null);
            setPendingFile(null);
            setSelectedMod(null);
            setInstalling(false);
            loadSlots();
        }
    };

    // Direct URL has no search/lookup/version-list step - paste a jar URL and
    // install it directly, same as installFile() but without a ModpackFile.
    const installDirectUrl = (e?: React.FormEvent) => {
        e?.preventDefault();
        const url = directUrlInput.trim();
        if (!url) {
            addError({ key: 'mods', message: 'Paste a direct URL to a mod jar.' });
            return;
        }

        clearFlashes('mods');
        setInstalling(true);

        http.post(`${base}/servers/${uuid}/mods`, {
            source: 'direct_url',
            mod_id: url,
            file_id: 'direct',
            mod_name: directUrlNameInput.trim() || null,
            file_name: null,
        })
            .then(({ data }) => {
                setDirectUrlInput('');
                setDirectUrlNameInput('');
                loadSlots();
                pollUntilDone(data.id).then(loadSlots);
            })
            .catch((error) => {
                const reason = error?.response?.data?.error;
                if (error?.response?.status === 409 && reason === 'direct_url_disabled') {
                    setSourceUnavailable(true);
                } else if (error?.response?.status === 409) {
                    addError({ key: 'mods', message: 'An operation is already in progress for this server.' });
                } else {
                    addError({ key: 'mods', message: httpErrorToHuman(error) });
                }
            })
            .then(() => setInstalling(false));
    };

    // Upload has no search/lookup/version-list step either, same as Direct
    // URL above - a successfully-uploaded jar installs straight away, same
    // as installFile() but without a ModpackFile. See UploadSource's
    // docblock for why file_id doubles as the uploaded file's original name.
    const installUpload = (uploadId: string, fileName: string) => {
        clearFlashes('mods');
        setInstalling(true);

        http.post(`${base}/servers/${uuid}/mods`, {
            source: 'upload',
            mod_id: uploadId,
            file_id: fileName,
            mod_name: fileName,
            file_name: null,
        })
            .then(({ data }) => {
                loadSlots();
                pollUntilDone(data.id).then(loadSlots);
            })
            .catch((error) => {
                if (error?.response?.status === 409) {
                    addError({ key: 'mods', message: 'An operation is already in progress for this server.' });
                } else {
                    addError({ key: 'mods', message: httpErrorToHuman(error) });
                }
            })
            .then(() => setInstalling(false));
    };

    const uninstallMod = (slot: ModSlot) => {
        clearFlashes('mods');
        if (!window.confirm('Uninstall this mod? Files it added will be removed and anything it overwrote will be restored.')) {
            return;
        }

        setUninstallBusy(true);

        http.post(`${base}/servers/${uuid}/mods/uninstall`, {
            source: slot.source,
            source_project_id: slot.source_project_id,
        })
            .then(({ data }) => {
                loadSlots();
                pollUntilDone(data.id).then(loadSlots);
            })
            .catch((error) => {
                if (error?.response?.status === 409) {
                    const reason = error?.response?.data?.error;
                    addError({
                        key: 'mods',
                        message: reason === 'nothing_installed' ? 'Nothing is currently installed.' : 'An operation is already in progress for this server.',
                    });
                } else {
                    addError({ key: 'mods', message: httpErrorToHuman(error) });
                }
            })
            .then(() => setUninstallBusy(false));
    };

    if (!mcLoading && !isMinecraft) {
        return (
            <ServerContentBlock title={'Mods'} showFlashKey={'mods'}>
                <p style={{ color: '#9aa1b1', borderLeft: `3px solid ${warningColor}`, paddingLeft: '0.75rem' }}>
                    Mods are only available for Minecraft servers.
                </p>
            </ServerContentBlock>
        );
    }

    return (
        <ServerContentBlock title={'Mods'} showFlashKey={'mods'}>
            <Can
                action={'settings.reinstall'}
                renderOnError={<p style={{ color: '#9aa1b1' }}>You do not have permission to install mods on this server.</p>}
            >
                <InstalledModsList slots={slots} loading={slotsLoading} busy={installing || uninstallBusy} onUninstall={uninstallMod} />

                {!selectedMod && (
                    <div style={{ display: 'flex', flexWrap: 'wrap', gap: '0.5rem', marginBottom: '0.75rem' }}>
                        {MOD_SOURCES.map((option) => (
                            <button
                                key={option}
                                onClick={() => changeSource(option)}
                                disabled={searching || filesLoading}
                                style={{
                                    background: source === option ? '#2563eb' : '#1a1e2e',
                                    color: '#fff',
                                    border: '1px solid #2a2e3f',
                                    borderRadius: '4px',
                                    padding: '0.4rem 0.9rem',
                                    cursor: searching || filesLoading ? 'not-allowed' : 'pointer',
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
                ) : dependencies ? (
                    <ModDependencyConfirm
                        dependencies={dependencies}
                        installing={installing}
                        onConfirm={confirmWithDependencies}
                        onCancel={() => pendingFile && installFile(pendingFile)}
                    />
                ) : selectedMod ? (
                    <ModpackDetail
                        pack={selectedMod}
                        files={files}
                        loading={filesLoading}
                        disabled={installing || resolvingDeps}
                        onInstall={resolveAndConfirm}
                        onBack={() => setSelectedMod(null)}
                        onFetchChangelog={selectedMod.source === 'curseforge' ? fetchChangelog : undefined}
                        alreadyInstalled={slots.some((s) => s.source === selectedMod.source && s.source_project_id === selectedMod.id && s.installed)}
                    />
                ) : SOURCES[source].kind === 'url' ? (
                    <form onSubmit={installDirectUrl} style={{ display: 'flex', flexDirection: 'column', gap: '0.5rem', marginBottom: '1rem', maxWidth: '32rem' }}>
                        <input
                            value={directUrlInput}
                            onChange={(e) => setDirectUrlInput(e.target.value)}
                            placeholder="Paste a direct URL to a mod .jar file"
                            aria-label="Paste a direct URL to a mod .jar file"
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
                            disabled={installing}
                            style={{
                                background: installing ? '#2a2e3f' : '#2563eb',
                                color: '#fff',
                                border: 'none',
                                borderRadius: '4px',
                                padding: '0.5rem 1rem',
                                cursor: installing ? 'not-allowed' : 'pointer',
                                alignSelf: 'flex-start',
                            }}
                        >
                            {installing ? 'Installing...' : 'Install'}
                        </button>
                    </form>
                ) : SOURCES[source].kind === 'upload' ? (
                    <UploadDropzone
                        base={base}
                        uuid={uuid}
                        accept=".jar"
                        label="a mod jar"
                        disabled={installing}
                        onUploaded={installUpload}
                        onError={(message) => addError({ key: 'mods', message })}
                        onDisabled={() => setSourceUnavailable(true)}
                    />
                ) : (
                    <>
                        <form onSubmit={search} style={{ display: 'flex', gap: '0.5rem', marginBottom: '1rem' }}>
                            <input
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder={`Search ${SOURCES[source].label} mods...`}
                                aria-label={`Search ${SOURCES[source].label} mods`}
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

                        {searching ? (
                            <Spinner centered />
                        ) : results.length === 0 && hasSearched ? (
                            <p style={{ color: '#9aa1b1' }}>No {SOURCES[source].label} mods found{query.trim() ? ` for "${query.trim()}"` : ''}.</p>
                        ) : (
                            results.map((mod) => <ModpackCard key={`${mod.source}-${mod.id}`} pack={mod} onSelect={selectMod} />)
                        )}
                    </>
                )}
            </Can>
        </ServerContentBlock>
    );
};
