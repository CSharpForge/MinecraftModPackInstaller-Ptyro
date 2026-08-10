import { useEffect, useState } from 'react';
import http from '@/api/http';

/**
 * One-shot mount check for whether the current server's egg looks like
 * Minecraft (see IsMinecraftEgg on the backend) - used to gate the
 * Modpacks/Mods tabs' content, since Blueprint's Navigation.Routes schema
 * has no per-server conditional-visibility field to hide the tabs
 * themselves. Fails open (isMinecraft defaults true) so a transient error
 * never blocks a legitimate Minecraft server from seeing the real UI.
 */
export default function useMinecraftCheck(base: string, uuid: string): { loading: boolean; isMinecraft: boolean } {
    const [loading, setLoading] = useState(true);
    const [isMinecraft, setIsMinecraft] = useState(true);

    useEffect(() => {
        setLoading(true);
        http.get(`${base}/servers/${uuid}/compatibility`)
            .then(({ data }) => setIsMinecraft(data.is_minecraft))
            .catch(() => setIsMinecraft(true))
            .then(() => setLoading(false));
    }, [base, uuid]);

    return { loading, isMinecraft };
}
