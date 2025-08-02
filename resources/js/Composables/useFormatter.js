// composables/useFormatter.js
export function useFormatter() {
    // Duration formatter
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

    // Currency formatter
    const formatCurrency = (amount, currency = 'USD', locale = 'en-US') => {
        return new Intl.NumberFormat(locale, {
            style: 'currency',
            currency: currency,
        }).format(amount);
    };

    // Date formatter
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

    // Number formatter with abbreviations (1.2K, 3.4M, etc.)
    const formatNumber = (num, decimals = 1) => {
        if (num < 1000) return num.toString();

        const units = ['K', 'M', 'B', 'T'];
        const unit = Math.floor((num.toString().length - 1) / 3) - 1;
        const scaled = num / Math.pow(1000, unit + 1);

        return scaled.toFixed(decimals) + units[unit];
    };

    // Percentage formatter
    const formatPercentage = (value, decimals = 0) => {
        return `${(value * 100).toFixed(decimals)}%`;
    };

    // File size formatter
    const formatFileSize = (bytes, decimals = 2) => {
        if (bytes === 0) return '0 Bytes';

        const k = 1024;
        const dm = decimals < 0 ? 0 : decimals;
        const sizes = ['Bytes', 'KB', 'MB', 'GB', 'TB'];

        const i = Math.floor(Math.log(bytes) / Math.log(k));

        return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
    };

    // Phone number formatter (US format)
    const formatPhoneNumber = (phone) => {
        const cleaned = ('' + phone).replace(/\D/g, '');
        const match = cleaned.match(/^(\d{3})(\d{3})(\d{4})$/);

        if (match) {
            return '(' + match[1] + ') ' + match[2] + '-' + match[3];
        }

        return phone;
    };

    // Relative time formatter (e.g., "2 hours ago", "in 3 days")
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

    // Title case formatter
    const formatTitleCase = (str) => {
        return str.replace(/\w\S*/g, (txt) => {
            return txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase();
        });
    };

    // Slug formatter
    const formatSlug = (str) => {
        return str
            .toLowerCase()
            .trim()
            .replace(/[^\w\s-]/g, '')
            .replace(/[\s_-]+/g, '-')
            .replace(/^-+|-+$/g, '');
    };

    return {
        formatDuration,
        formatCurrency,
        formatDate,
        formatNumber,
        formatPercentage,
        formatFileSize,
        formatPhoneNumber,
        formatRelativeTime,
        formatTitleCase,
        formatSlug,
    };
}
