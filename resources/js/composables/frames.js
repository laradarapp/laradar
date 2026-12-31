import { shortClassName } from './shortClassName.js';

/**
 * Whether a frame is the application's own code. Its path is relative to the application, and a file outside that has only a
 * name. An entry script, such as public/index.php or artisan, is in every trace and says nothing.
 */
const isApp = (file) => file.includes('/') && !file.startsWith('vendor/') && !/^public\/[^/]+$/.test(file);

/**
 * How to show one frame of a stack trace: the function, with its class short, and the place in it.
 *
 * @param {{file: string, line: number, class: string, function: string}} frame as the beacon recorded it
 * @returns {{name: string, whole: string, place: string, isApp: boolean}}
 */
export function describeFrame({ file, line, class: className, function: name }) {
    const nameIn = (container) => (container === '' ? name : `${container}->${name}`);

    return {
        name: nameIn(shortClassName(className)) || '–',
        whole: nameIn(className) || 'Outside any function',
        place: file === '' ? 'PHP itself' : `${file}:${line}`,
        isApp: isApp(file),
    };
}
