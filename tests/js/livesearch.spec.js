import { afterEach, describe, expect, it, vi } from 'vitest';
import { useBusquedaEnVivo } from '../../resources/js/lib/useBusquedaEnVivo';

afterEach(() => {
    vi.useRealTimers();
});

describe('useBusquedaEnVivo', () => {
    it('no abre ni busca al enfocar con el campo vacío', async () => {
        vi.useFakeTimers();
        const buscar = vi.fn().mockResolvedValue([{ id: 1 }]);
        const b = useBusquedaEnVivo({ buscar, debounce: 100 });

        b.abrir();
        await vi.advanceTimersByTimeAsync(500);

        expect(b.abierto.value).toBe(false);
        expect(buscar).not.toHaveBeenCalled();
    });

    it('abre al escribir y distingue "buscando" de "sin resultados"', async () => {
        vi.useFakeTimers();
        const buscar = vi.fn().mockResolvedValue([]);
        const b = useBusquedaEnVivo({ buscar, debounce: 100 });

        b.alEscribir('a');
        expect(b.abierto.value).toBe(true);
        expect(b.cargando.value).toBe(true);
        expect(b.buscado.value).toBe(false);

        await vi.advanceTimersByTimeAsync(100);
        expect(b.cargando.value).toBe(false);
        expect(b.buscado.value).toBe(true);
        expect(b.resultados.value).toEqual([]);
    });

    it('descarta la respuesta vieja si llega después de la nueva', async () => {
        vi.useFakeTimers();
        let resolverVieja;
        const buscar = vi.fn()
            .mockImplementationOnce(() => new Promise((resolve) => { resolverVieja = resolve; }))
            .mockImplementationOnce(() => Promise.resolve([{ id: 2 }]));
        const b = useBusquedaEnVivo({ buscar, debounce: 100 });

        b.alEscribir('a');
        await vi.advanceTimersByTimeAsync(100);
        expect(buscar).toHaveBeenCalledTimes(1);

        b.alEscribir('ab');
        await vi.advanceTimersByTimeAsync(100);
        expect(b.resultados.value).toEqual([{ id: 2 }]);

        resolverVieja([{ id: 1 }]);
        await Promise.resolve();
        await Promise.resolve();

        expect(b.resultados.value).toEqual([{ id: 2 }]);
    });

    it('cerrar cancela el debounce y no abre después', async () => {
        vi.useFakeTimers();
        const buscar = vi.fn().mockResolvedValue([{ id: 1 }]);
        const b = useBusquedaEnVivo({ buscar, debounce: 100 });

        b.alEscribir('a');
        b.cerrar();
        await vi.advanceTimersByTimeAsync(500);

        expect(buscar).not.toHaveBeenCalled();
        expect(b.abierto.value).toBe(false);
        expect(b.cargando.value).toBe(false);
    });

    it('una respuesta que llega después de cerrar se descarta', async () => {
        vi.useFakeTimers();
        let resolver;
        const buscar = vi.fn(() => new Promise((r) => { resolver = r; }));
        const b = useBusquedaEnVivo({ buscar, debounce: 100 });

        b.alEscribir('a');
        await vi.advanceTimersByTimeAsync(100);
        b.cerrar();

        resolver([{ id: 1 }]);
        await Promise.resolve();
        await Promise.resolve();

        expect(b.resultados.value).toEqual([]);
        expect(b.abierto.value).toBe(false);
    });

    it('consulta vacía cierra y limpia resultados', async () => {
        vi.useFakeTimers();
        const buscar = vi.fn().mockResolvedValue([{ id: 1 }]);
        const b = useBusquedaEnVivo({ buscar, debounce: 100 });

        b.alEscribir('a');
        await vi.advanceTimersByTimeAsync(100);
        expect(b.resultados.value).toHaveLength(1);

        b.alEscribir('   ');
        await vi.advanceTimersByTimeAsync(500);

        expect(b.abierto.value).toBe(false);
        expect(b.resultados.value).toEqual([]);
        expect(buscar).toHaveBeenCalledTimes(1);
    });

    it('respeta minChars', async () => {
        vi.useFakeTimers();
        const buscar = vi.fn().mockResolvedValue([{ id: 1 }]);
        const b = useBusquedaEnVivo({ buscar, debounce: 100, minChars: 2 });

        b.alEscribir('a');
        expect(b.abierto.value).toBe(false);
        await vi.advanceTimersByTimeAsync(300);
        expect(buscar).not.toHaveBeenCalled();

        b.alEscribir('ab');
        await vi.advanceTimersByTimeAsync(100);
        expect(buscar).toHaveBeenCalledWith('ab');
    });
});
