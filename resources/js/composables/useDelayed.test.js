import { effectScope, ref } from 'vue';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { LOADING_DELAY, useDelayed } from './useDelayed.js';

beforeEach(() => vi.useFakeTimers());
afterEach(() => vi.useRealTimers());

function start(isLoading) {
    const scope = effectScope();

    return { isLate: scope.run(() => useDelayed(() => isLoading.value)), stop: () => scope.stop() };
}

it('says nothing until something has been loading for 150 ms', () => {
    const { isLate } = start(ref(true));
    expect(LOADING_DELAY).toBe(150);

    vi.advanceTimersByTime(149);
    expect(isLate.value).toBe(false);
    vi.advanceTimersByTime(1);
    expect(isLate.value).toBe(true);
});

it('never says anything when it arrives before', () => {
    const isLoading = ref(true);
    const { isLate } = start(isLoading);
    vi.advanceTimersByTime(149);
    isLoading.value = false;

    expect(vi.getTimerCount()).toBe(0);
    vi.advanceTimersByTime(1_000);
    expect(isLate.value).toBe(false);
});

it('ends at once when it arrives after, and waits again the next time', () => {
    const isLoading = ref(true);
    const { isLate } = start(isLoading);
    vi.advanceTimersByTime(150);
    isLoading.value = false;
    expect(isLate.value).toBe(false);

    isLoading.value = true;
    expect(isLate.value).toBe(false);
    vi.advanceTimersByTime(150);
    expect(isLate.value).toBe(true);
});

it('leaves no timer behind', () => {
    const { isLate, stop } = start(ref(true));
    stop();

    expect(vi.getTimerCount()).toBe(0);
    vi.advanceTimersByTime(1_000);
    expect(isLate.value).toBe(false);
});
