// composables/useFormatter.js
import { useTimezone } from './useTimezone'; // Adjust the path as needed

export function useFormatter() {
    const { timezone } = useTimezone();

    const formatDuration = (microseconds) => {
        let value, unit;

        if (microseconds < 1000) {
            value = microseconds;
            unit = 'μs';
        } else if (microseconds < 1000000) {
            value = microseconds / 1000;
            unit = 'ms';
        } else if (microseconds < 60000000) {
            value = microseconds / 1000000;
            unit = 's';
        } else {
            value = microseconds / 60000000;
            unit = 'm';
        }

        const formatted = value.toFixed(2).replace(/\.?0+$/, '');
        return `${formatted}${unit}`;
    };


    const formatDate = (date, format = 'medium') => {
        if (!date) return '';

        const d = new Date(date);
        const formats = {
            short: { year: 'numeric', month: '2-digit', day: '2-digit' },
            medium: { year: 'numeric', month: 'short', day: 'numeric' },
            long: { year: 'numeric', month: 'long', day: 'numeric' },
            full: { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }
        };

        return d.toLocaleDateString('en-US', formats[format] || formats.medium);
    };

    // TODO: Refactor this... use toLocal
    const formatNumber = (num, decimals = 1) => {
        if (num < 1000) return num.toString();

        const units = ['K', 'M', 'B', 'T'];
        const unit = Math.floor((num.toString().length - 1) / 3) - 1;
        const scaled = num / Math.pow(1000, unit + 1);

        return scaled.toFixed(decimals) + units[unit];
    };

    const formatPercentage = (value, decimals = 0) => {
        return `${(value * 100).toFixed(decimals)}%`;
    };

    const formatRelativeTime = (date) => {
        const rtf = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });
        const diff = (new Date(date) - new Date()) / 1000; // difference in seconds

        const units = [
            { unit: 'year', seconds: 31536000 },
            { unit: 'month', seconds: 2592000 },
            { unit: 'week', seconds: 604800 },
            { unit: 'day', seconds: 86400 },
            { unit: 'hour', seconds: 3600 },
            { unit: 'minute', seconds: 60 },
            { unit: 'second', seconds: 1 }
        ];

        for (const { unit, seconds } of units) {
            const interval = diff / seconds;
            if (Math.abs(interval) >= 1) {
                return rtf.format(Math.round(interval), unit);
            }
        }

        return 'just now';
    };

    const formatDateTime = (dateString) => {
        if (!dateString) return '';

        const date = new Date(dateString);

        // Get ordinal suffix for day
        const getOrdinalSuffix = (day) => {
            if (day > 3 && day < 21) return 'th';
            switch (day % 10) {
                case 1: return 'st';
                case 2: return 'nd';
                case 3: return 'rd';
                default: return 'th';
            }
        };

        // Month names
        const monthNames = [
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'
        ];

        let displayDate, hours, minutes, timezoneLabel;

        if (timezone.value === 'UTC') {
            // Use UTC values
            const day = date.getUTCDate();
            const month = monthNames[date.getUTCMonth()];
            const year = date.getUTCFullYear();
            hours = date.getUTCHours();
            minutes = date.getUTCMinutes();

            displayDate = `${day}${getOrdinalSuffix(day)} ${month} ${year}`;
        } else {
            // Use local values
            const day = date.getDate();
            const month = monthNames[date.getMonth()];
            const year = date.getFullYear();
            hours = date.getHours();
            minutes = date.getMinutes();

            displayDate = `${day}${getOrdinalSuffix(day)} ${month} ${year}`;
        }

        const formattedTime = `${hours.toString().padStart(2, '0')}:${minutes.toString().padStart(2, '0')}`;

        return `${displayDate}\, ${formattedTime}`;
    };

    return {
        formatDuration,
        formatDate,
        formatNumber,
        formatPercentage,
        formatRelativeTime,
        formatDateTime,
    };
}
