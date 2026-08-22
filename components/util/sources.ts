export type ModpackSource = 'curseforge' | 'modrinth' | 'ftb' | 'direct_url' | 'upload';

/**
 * Per-source config replacing what used to be independently-duplicated
 * toggle arrays/label maps/endpoint ternaries in both ModpacksSection.tsx and
 * ModsSection.tsx. Going from 2 sources to 4 (with 'direct_url' needing a
 * wholly different UI mode, not just another endpoint branch) made that
 * duplication unworkable, so this is the single place both sections read
 * from instead.
 */
export interface SourceConfig {
    label: string;
    /**
     * 'search' sources show the existing search/lookup UI; 'url' sources show
     * a single "paste a URL" form instead; 'upload' sources show a
     * drag-and-drop/file-picker zone instead of either.
     */
    kind: 'search' | 'url' | 'upload';
    /** Whether this source is offered on the Mods (individual mod) tab, not just the full-Modpacks tab. */
    supportsMods: boolean;
    /** The `error` value a disabled-source 409 response carries, if this source has an admin enable/disable toggle. */
    disabledReasonKey?: string;
    searchEndpoint?: (base: string) => string;
    searchModsEndpoint?: (base: string) => string;
    lookupEndpoint?: (base: string, idOrSlug: string) => string;
    versionsEndpoint?: (base: string, idOrSlug: string) => string;
    /** Placeholder for the "...or paste a project ID" fallback input - only meaningful for 'search' sources. */
    idLookupPlaceholder?: string;
    /** Placeholder for the "paste a URL" input - only meaningful for 'url' sources. */
    urlPlaceholder?: string;
    /**
     * True if a blank search box silently returns zero results rather than a
     * default/popular list (FTB's API has no "browse all" behavior, unlike
     * CurseForge/Modrinth) - the search UI should refuse to submit rather
     * than let this look like a broken search. Only meaningful for
     * `kind: 'search'` sources - never gate a `kind: 'url'` source's
     * auto-search behavior on this flag, since 'url' sources have no
     * searchEndpoint to call at all; gate on `kind === 'search'` instead.
     */
    requiresQuery?: boolean;
}

export const SOURCES: Record<ModpackSource, SourceConfig> = {
    curseforge: {
        label: 'CurseForge',
        kind: 'search',
        supportsMods: true,
        searchEndpoint: (base) => `${base}/search`,
        searchModsEndpoint: (base) => `${base}/search/mods`,
        lookupEndpoint: (base, id) => `${base}/mods/${id}`,
        versionsEndpoint: (base, id) => `${base}/mods/${id}/files`,
        idLookupPlaceholder: "...or paste a CurseForge project ID (see 'About Project' on the pack's curseforge.com page)",
    },
    modrinth: {
        label: 'Modrinth',
        kind: 'search',
        supportsMods: true,
        disabledReasonKey: 'modrinth_disabled',
        searchEndpoint: (base) => `${base}/modrinth/search`,
        searchModsEndpoint: (base) => `${base}/modrinth/search/mods`,
        lookupEndpoint: (base, id) => `${base}/modrinth/projects/${id}`,
        versionsEndpoint: (base, id) => `${base}/modrinth/projects/${id}/versions`,
        idLookupPlaceholder: "...or paste a Modrinth project ID/slug (see the pack's modrinth.com URL)",
    },
    ftb: {
        label: 'FTB',
        kind: 'search',
        // FTB is packs-only - no per-mod search/classId, so it never appears on the Mods tab.
        supportsMods: false,
        disabledReasonKey: 'ftb_disabled',
        searchEndpoint: (base) => `${base}/ftb/search`,
        lookupEndpoint: (base, id) => `${base}/ftb/projects/${id}`,
        versionsEndpoint: (base, id) => `${base}/ftb/projects/${id}/versions`,
        idLookupPlaceholder: "...or paste an FTB pack ID (see the pack's feed-the-beast.com URL)",
        requiresQuery: true,
    },
    direct_url: {
        label: 'Direct URL',
        kind: 'url',
        supportsMods: true,
        disabledReasonKey: 'direct_url_disabled',
        urlPlaceholder: 'Paste a direct URL to a modpack .zip or .mrpack file',
    },
    upload: {
        label: 'Upload',
        kind: 'upload',
        supportsMods: true,
        disabledReasonKey: 'upload_disabled',
    },
};

export const MODPACK_SOURCES = Object.keys(SOURCES) as ModpackSource[];
export const MOD_SOURCES = MODPACK_SOURCES.filter((source) => SOURCES[source].supportsMods);
