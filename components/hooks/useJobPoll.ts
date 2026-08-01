import { useCallback, useEffect, useRef, useState } from 'react';
import http from '@/api/http';

const ACTIVE_STATUSES = ['pending', 'downloading', 'installing'];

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

    const stop = () => {
        if (pollRef.current) {
            window.clearTimeout(pollRef.current);
            pollRef.current = null;
        }
    };

    const poll = useCallback(() => {
        stop();
        const currentUrl = urlRef.current;
        if (!currentUrl) return;

        http.get(currentUrl)
            .then(({ data }) => {
                setJob(data);

                if (data && ACTIVE_STATUSES.includes(data.status)) {
                    pollRef.current = window.setTimeout(poll, intervalMs);
                }
            })
            .catch(() => undefined);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [intervalMs]);

    useEffect(() => {
        setJob(null);
        poll();
        return stop;
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url]);

    return [job, poll];
}
