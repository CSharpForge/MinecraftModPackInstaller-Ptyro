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
import { SOURCES, MOD_SOURCES } from '../util/sources';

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

    const base = `/api/client/extensions/modpackinstaller`;

    const [source, setSource] = useState<ModpackSource>('curseforge');
    const [apiKeyMissing, setApiKeyMissing] = useState(false);
    const [sourceUnavailable, setSourceUnavailable] = useState(false);
    const [query, setQuery] = useState('');
    const [searching, setSearching] = useState(false);
    const [results, setResults] = useState<Modpack[]>([]);
    const [selectedMod, setSelectedMod] = useState<Modpack | null>(null);
    const [files, setFiles] = useState<ModpackFile[]>([]);
    const [filesLoading, setFilesLoading] = useState(false);
    const [installing, setInstalling] = useState(false);

    const [directUrlInput, setDirectUrlInput] = useState('');
    const [directUrlNameInput, setDirectUrlNameInput] = useState('');

    const [slots, setSlots] = useState<ModSlot[]>([]);
    const [slotsLoading, setSlotsLoading] = useState(false);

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

    const changeSource = (next: ModpackSource) => {
        setSource(next);
        setResults([]);
        setSelectedMod(null);
        setSourceUnavailable(false);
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
            .then(() => setSearching(false));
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
            .then(() => {
                setSelectedMod(null);
                loadSlots();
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
            .then(() => {
                setDirectUrlInput('');
                setDirectUrlNameInput('');
                loadSlots();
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

    const uninstallMod = (slot: ModSlot) => {
        clearFlashes('mods');
        if (!window.confirm('Uninstall this mod? Anything it overwrote will be restored.')) {
            return;
        }

        http.post(`${base}/servers/${uuid}/mods/uninstall`, {
            source: slot.source,
            source_project_id: slot.source_project_id,
        })
            .then(() => loadSlots())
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
            });
    };

    return (
        <ServerContentBlock title={'Mods'} showFlashKey={'mods'}>
            <Can
                action={'settings.reinstall'}
                renderOnError={<p style={{ color: '#9aa1b1' }}>You do not have permission to install mods on this server.</p>}
            >
                <InstalledModsList slots={slots} loading={slotsLoading} busy={installing} onUninstall={uninstallMod} />

                {!selectedMod && (
                    <div style={{ display: 'flex', gap: '0.5rem', marginBottom: '0.75rem' }}>
                        {MOD_SOURCES.map((option) => (
                            <button
                                key={option}
                                onClick={() => changeSource(option)}
                                style={{
                                    background: source === option ? '#2563eb' : '#1a1e2e',
                                    color: '#fff',
                                    border: '1px solid #2a2e3f',
                                    borderRadius: '4px',
                                    padding: '0.4rem 0.9rem',
                                    cursor: 'pointer',
                                }}
                            >
                                {SOURCES[option].label}
                            </button>
                        ))}
                    </div>
                )}

                {apiKeyMissing ? (
                    <p style={{ color: '#9aa1b1' }}>
                        Modpack installer is not configured yet. Ask an administrator to set a CurseForge API key in the panel&apos;s
                        admin &rarr; Extensions &rarr; Modpack Installer settings.
                    </p>
                ) : sourceUnavailable ? (
                    <p style={{ color: '#9aa1b1' }}>
                        {SOURCES[source].label} is currently disabled. Ask an administrator to enable it in the panel&apos;s admin &rarr;
                        Extensions &rarr; Modpack Installer settings.
                    </p>
                ) : selectedMod ? (
                    <ModpackDetail
                        pack={selectedMod}
                        files={files}
                        loading={filesLoading}
                        disabled={installing}
                        onInstall={installFile}
                        onBack={() => setSelectedMod(null)}
                    />
                ) : SOURCES[source].kind === 'url' ? (
                    <form onSubmit={installDirectUrl} style={{ display: 'flex', flexDirection: 'column', gap: '0.5rem', marginBottom: '1rem', maxWidth: '32rem' }}>
                        <input
                            value={directUrlInput}
                            onChange={(e) => setDirectUrlInput(e.target.value)}
                            placeholder="Paste a direct URL to a mod .jar file"
                            style={{ padding: '0.5rem 0.75rem', borderRadius: '4px', border: '1px solid #2a2e3f', background: '#101322', color: '#fff' }}
                        />
                        <input
                            value={directUrlNameInput}
                            onChange={(e) => setDirectUrlNameInput(e.target.value)}
                            placeholder="Optional display name"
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
                ) : (
                    <>
                        <form onSubmit={search} style={{ display: 'flex', gap: '0.5rem', marginBottom: '1rem' }}>
                            <input
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder={`Search ${SOURCES[source].label} mods...`}
                                style={{ flex: 1, padding: '0.5rem 0.75rem', borderRadius: '4px', border: '1px solid #2a2e3f', background: '#101322', color: '#fff' }}
                            />
                            <button
                                type="submit"
                                style={{ background: '#2563eb', color: '#fff', border: 'none', borderRadius: '4px', padding: '0.5rem 1rem', cursor: 'pointer' }}
                            >
                                Search
                            </button>
                        </form>

                        {searching ? (
                            <Spinner centered />
                        ) : (
                            results.map((mod) => <ModpackCard key={`${mod.source}-${mod.id}`} pack={mod} onSelect={selectMod} />)
                        )}
                    </>
                )}
            </Can>
        </ServerContentBlock>
    );
};
