import { useEffect, useState } from 'react';

export type LowDataPreference = 'auto' | 'on' | 'off';
const KEY = 'lumora.lowData';

function read(): LowDataPreference {
    try {
        const v = window.localStorage.getItem(KEY);
        return v === 'on' || v === 'off' ? v : 'auto';
    } catch {
        return 'auto';
    }
}

/** The connection asks to save data, or is slow (Network Information API where available). */
function slowConnection(): boolean {
    const c = (navigator as Navigator & { connection?: { saveData?: boolean; effectiveType?: string } }).connection;
    return !!c && (c.saveData === true || c.effectiveType === 'slow-2g' || c.effectiveType === '2g');
}

/** Low-data mode on the website, same rules as the app: automatic, always on, or off. */
export function useLowData(): { preference: LowDataPreference; setPreference: (p: LowDataPreference) => void; enabled: boolean } {
    const [preference, setPref] = useState<LowDataPreference>('auto');
    const [slow, setSlow] = useState(false);
    useEffect(() => {
        setPref(read());
        setSlow(slowConnection());
    }, []);
    const setPreference = (p: LowDataPreference) => {
        setPref(p);
        try {
            window.localStorage.setItem(KEY, p);
        } catch {
            // Storage can be unavailable; the choice then lasts for this page only.
        }
    };
    const enabled = preference === 'on' || (preference === 'auto' && slow);
    useEffect(() => {
        document.documentElement.toggleAttribute('data-low-data', enabled);
    }, [enabled]);
    return { preference, setPreference, enabled };
}
