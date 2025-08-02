import { ref, watch } from 'vue';

const STORAGE_KEY = 'user-timezone-preference';

const storedValue = localStorage.getItem(STORAGE_KEY);
const timezone = ref(storedValue || 'UTC');

export function useTimezone() {
    watch(timezone, (newValue) => {
        localStorage.setItem(STORAGE_KEY, newValue)
    });

    const setTimezone = (value) => {
        timezone.value = value
    }

    const getTimezone = () => {
        return timezone.value
    }

    return {
        timezone,
        setTimezone,
        getTimezone
    }
}
