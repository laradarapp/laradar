import { expect, it } from 'vitest';
import { classOfLevel } from './logLevels.js';

it.each([
    ['emergency', 'error'],
    ['CRITICAL', 'error'],
    ['error', 'error'],
    ['Warning', 'warning'],
    ['notice', 'info'],
    ['debug', 'info'],
    ['anything', 'info'],
])('counts %s as %s', (level, expected) => {
    expect(classOfLevel(level)).toBe(expected);
});
