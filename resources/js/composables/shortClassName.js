/**
 * A class without its namespace, such as "ChargeCustomer" for "App\Jobs\ChargeCustomer".
 */
export function shortClassName(name) {
    return name.slice(name.lastIndexOf('\\') + 1);
}
