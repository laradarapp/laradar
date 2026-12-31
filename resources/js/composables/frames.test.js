import { expect, it } from 'vitest';
import { describeFrame } from './frames.js';

const frame = (changes) => ({ file: 'app/Services/Cart.php', line: 88, class: 'App\\Services\\Cart', function: 'total', ...changes });

it.each([
    ['the application', 'app/Services/Cart.php', true],
    ['a package of its own', 'packages/billing/src/Pay.php', true],
    ['a file below public/', 'public/tools/run.php', true],
    ['a package', 'vendor/laravel/framework/src/Illuminate/Routing/Router.php', false],
    ['the entry script', 'public/index.php', false],
    ['artisan', 'artisan', false],
    ['a file outside the application', 'helpers.php', false],
    ['the closure of a cached route', 'closure', false],
])('tells the application from %s', (_, file, isApp) => {
    expect(describeFrame(frame({ file }))).toMatchObject({ isApp, place: `${file}:88` });
});

it.each([
    ['a method', {}, 'Cart->total', 'App\\Services\\Cart->total'],
    ['a closure in a class', { function: '{closure}' }, 'Cart->{closure}', 'App\\Services\\Cart->{closure}'],
    ['a function', { class: '', function: 'array_map' }, 'array_map', 'array_map'],
    ['no function at all', { class: '', function: '' }, '–', 'Outside any function'],
])('names %s', (_, changes, name, whole) => {
    expect(describeFrame(frame(changes))).toMatchObject({ name, whole });
});

it('says when PHP itself is the place', () => {
    expect(describeFrame(frame({ file: '', line: 0 }))).toMatchObject({ place: 'PHP itself', isApp: false });
});
