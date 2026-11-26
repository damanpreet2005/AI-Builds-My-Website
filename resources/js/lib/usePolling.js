import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/** Reloads the given props while `active` is true. Stops on its own when work finishes. */
export default function usePolling(active, only = ['project'], interval = 2000) {
    useEffect(() => {
        if (!active) return undefined;
        let cancelled = false;
        let timer;
        const tick = () => {
            router.reload({
                only,
                preserveScroll: true,
                preserveState: true,
                onFinish: () => {
                    if (!cancelled) timer = setTimeout(tick, interval);
                },
            });
        };
        timer = setTimeout(tick, interval);
        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [active, interval]);
}
