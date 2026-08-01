import { useCallback, useEffect, useRef, useState } from 'react';
import http from '@/api/http';
import { ACTIVE_STATUSES } from '../util/jobStatus';

/**
 * Polls a job-status endpoint (any of the /install/latest, /install/{id}
 * shapes - they all return the same {status, ...} payload) every
 * `intervalMs` while the job is in an active status, stopping once it
 * settles into completed/failed. Restarts automatically whenever `url`
 * changes (e.g. switching from tracking a preview job to the real install).
 * Pass `null` to leave it idle.
 *
 * Returns [job, refresh] - call refresh() right after POSTing a new
 * install/update/uninstall/rollback against the same url (e.g. .../latest)
 * so the new job shows up immediately instead of waiting for the next
 * scheduled tick (which won't even be scheduled if the previous job had
 * already settled into a terminal status).
 */
export default function useJobPoll<T extends { status: string }>(url: string | null, intervalMs = 3000): [T | null, () => void] {
    const [job, setJob] = useState<T | null>(null);
    const pollRef = useRef<number | null>(null);
    const urlRef = useRef(url);
    urlRef.current = url;
    const mountedRef = useRef(true);
    const requestIdRef = useRef(0);

    const stop = () => {
        if (pollRef.current) {
            window.clearTimeout(pollRef.current);
            pollRef.current = null;
        }
    };

    // A response only gets applied if nothing newer has started since it was
    // issued - guards against both a stale out-of-order response (e.g. a
    // manual refresh() firing while a scheduled tick's request is still in
    // flight) and a response arriving after the component has unmounted
    // (which would otherwise call setState on an unmounted component and,
    // if the job was still active, schedule a setTimeout nothing is left to
    // ever cancel - a zombie polling loop).
    const poll = useCallback(() => {
        stop();
        const currentUrl = urlRef.current;
        if (!currentUrl) return;
        const requestId = ++requestIdRef.current;

        http.get(currentUrl)
            .then(({ data }) => {
                if (!mountedRef.current || requestId !== requestIdRef.current) return;
                setJob(data);

                if (data && ACTIVE_STATUSES.includes(data.status)) {
                    pollRef.current = window.setTimeout(poll, intervalMs);
                }
            })
            .catch(() => {
                if (!mountedRef.current || requestId !== requestIdRef.current) return;
                // A transient error (network blip, brief 5xx) shouldn't kill
                // polling for good - retry on the same cadence instead of
                // leaving the UI frozen on stale status forever.
                pollRef.current = window.setTimeout(poll, intervalMs);
            });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [intervalMs]);

    useEffect(() => {
        mountedRef.current = true;
        setJob(null);
        poll();
        return () => {
            mountedRef.current = false;
            stop();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url]);

    return [job, poll];
}
