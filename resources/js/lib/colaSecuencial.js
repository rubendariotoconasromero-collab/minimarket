// Ejecuta tareas async una detrás de otra, sin solaparlas ni romper la cola.
export function crearColaSecuencial() {
    let cola = Promise.resolve();

    return (tarea) => {
        cola = cola.then(tarea).catch(() => {});
        return cola;
    };
}
