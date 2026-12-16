// El tema y la barra lateral deben funcionar aunque el navegador bloquee el almacenamiento.
const temporary = new Map();

export function readPreference(key) {
    if (temporary.has(key)) return temporary.get(key);
    try {
        return sessionStorage.getItem(key);
    } catch {
        return null;
    }
}

export function savePreference(key, value) {
    try {
        if (value === null) sessionStorage.removeItem(key);
        else sessionStorage.setItem(key, value);
        temporary.delete(key);
    } catch {
        temporary.set(key, value);
    }
}
