/**
 * Whether a frame is the application's own code. Its path is relative to the application, and a file outside that has only a
 * name. An entry script, such as public/index.php or artisan, is in every trace and says nothing.
 */
const isApp = (file) => file.includes('/') && !file.startsWith('vendor/') && !/^public\/[^/]+$/.test(file);

/**
 * How to show one frame of a stack trace: the function, with its whole class, and the place in it.
 *
 * @param {{file: string, line: number, class: string, function: string}} frame as the beacon recorded it
 * @returns {{name: string, place: string, isApp: boolean}}
 */
export function describeFrame({ file, line, class: className, function: name }) {
    return {
        name: (className === '' ? name : `${className}->${name}`) || 'Function not known',
        place: file === '' ? 'PHP itself' : `${file}:${line}`,
        isApp: isApp(file),
    };
}
