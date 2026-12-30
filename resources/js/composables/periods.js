/**
 * How each period is written: "Last <name>", one bar for each <unit>, and "more than <before>".
 */
export const periods = {
    '1H': { name: 'hour', unit: 'minute', before: 'the hour before' },
    '24H': { name: '24 hours', unit: 'hour', before: 'the day before' },
    '7D': { name: '7 days', unit: '6 hours', before: 'the 7 days before' },
    '14D': { name: '14 days', unit: '12 hours', before: 'the 14 days before' },
    '30D': { name: '30 days', unit: 'day', before: 'the 30 days before' },
    '60D': { name: '60 days', unit: 'day', before: 'the 60 days before' },
    '90D': { name: '90 days', unit: 'day', before: 'the 90 days before' },
};
