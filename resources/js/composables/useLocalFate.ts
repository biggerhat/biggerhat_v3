import { createLocalFate, type FateFeed, type FateLogLine, type FateResult, type FateState } from '@/lib/fate/fate';
import { ref } from 'vue';

/**
 * The sandbox's practice deck: the same 54 cards and rules as a game's, shuffled in the browser. There is no opponent and no game to
 * keep a hand from, so every hand is shown. It is kept on this device, so a refresh does not shuffle it away, and lasts until the table is reset.
 */
const STORAGE_KEY = 'tabletop-fate-v1';

function read(): string | null {
    try {
        return localStorage.getItem(STORAGE_KEY);
    } catch {
        return null;
    }
}
function write(text: string | null) {
    try {
        if (text === null) localStorage.removeItem(STORAGE_KEY);
        else localStorage.setItem(STORAGE_KEY, text);
    } catch {
        // storage unavailable: the deck simply lasts until the page closes
    }
}

export function useLocalFate(): FateFeed & { reset: () => void; start: () => Promise<void>; setHandBonuses: (next: Record<number, number>) => void } {
    const engine = createLocalFate([1, 2]);
    const saved = typeof window === 'undefined' ? null : read(); // the server renders this too, where there is no device storage
    if (saved && !engine.load(saved)) write(null);
    const state = ref<FateState | null>(engine.state());
    const busy = ref(false);
    const error = ref<string | null>(null);

    async function act(name: string, body: Record<string, unknown> = {}): Promise<FateResult> {
        const result = engine.act(name, body);
        error.value = result.error ?? null;
        state.value = result.state ?? engine.state();
        if (!result.error) write(engine.save());
        return result;
    }

    return {
        state,
        busy,
        error,
        act,
        log: async (): Promise<FateLogLine[]> => engine.log(),
        reset: () => {
            engine.reset();
            write(null);
            error.value = null;
            state.value = engine.state();
        },
        start: async () => {},
        setHandBonuses: (next: Record<number, number>) => {
            if (engine.setHandBonuses(next)) state.value = engine.state();
        },
    };
}
