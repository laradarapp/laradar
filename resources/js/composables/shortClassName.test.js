import { expect, it } from 'vitest';
import { shortClassName } from './shortClassName.js';

it.each([
    ['App\\Jobs\\ChargeCustomer', 'ChargeCustomer'],
    ['RuntimeException', 'RuntimeException'],
    ['', ''],
])('shortens "%s" to "%s"', (name, expected) => {
    expect(shortClassName(name)).toBe(expected);
});
