import { useEffect, useState } from 'react';

/**
 * Reads a JSON address as soon as it is known and again whenever it changes, waiting for the
 * person to stop typing. An answer is only offered while its question is still the current one.
 */
export function useLiveQuery<T>(url: string | null, wait = 400) {
    const [answer, setAnswer] = useState<{
        question: string;
        data: T | null;
    } | null>(null);
    const [attempt, setAttempt] = useState(0);
    const question = url && `${attempt} ${url}`;

    useEffect(() => {
        if (!url || !question) {
            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(async () => {
            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                const data = response.ok
                    ? ((await response.json()) as T)
                    : null;

                if (!controller.signal.aborted) {
                    setAnswer({ question, data });
                }
            } catch {
                if (!controller.signal.aborted) {
                    setAnswer({ question, data: null });
                }
            }
        }, wait);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [url, question, wait]);

    const current = question && answer?.question === question ? answer : null;

    return {
        data: current?.data ?? null,
        loading: !!question && !current,
        failed: !!current && !current.data,
        retry: () => setAttempt((value) => value + 1),
    };
}
