import { describe, expect, it } from 'vitest';
import { resolverEnter } from '../../resources/js/lib/resolverEnter';

const arroz = { id: 1, descripcion: 'Arroz 1 kg', codigo_barras: '775000000001' };
const canasta = { id: 9, descripcion: 'Canasta Básica Familiar', codigo_barras: null };
const sardina = { id: 8, descripcion: 'Sardina en lata', codigo_barras: '775000000008' };

describe('resolverEnter', () => {
    it('usa el producto con código exacto aunque no sea el primero', () => {
        const r = resolverEnter('775000000008', [arroz, canasta, sardina]);

        expect(r.tipo).toBe('producto');
        expect(r.producto).toBe(sardina);
    });

    it('un código inexistente de 12 dígitos no agrega un parecido', () => {
        const r = resolverEnter('775000000099', [arroz, sardina]);

        expect(r).toEqual({ tipo: 'no-encontrado' });
    });

    it('un texto con letras y un único resultado devuelve ese producto', () => {
        const r = resolverEnter('arroz', [arroz]);

        expect(r.tipo).toBe('producto');
        expect(r.producto).toBe(arroz);
    });

    it('un texto con letras y varios resultados pide abrir la lista', () => {
        expect(resolverEnter('a', [arroz, canasta, sardina])).toEqual({ tipo: 'lista' });
    });

    it('sin resultados no encuentra nada', () => {
        expect(resolverEnter('arroz', [])).toEqual({ tipo: 'no-encontrado' });
    });

    it('un código vacío no busca', () => {
        expect(resolverEnter('   ', [arroz])).toEqual({ tipo: 'no-encontrado' });
    });

    it('tolera espacios alrededor del código', () => {
        const r = resolverEnter(' 775000000001 ', [arroz]);

        expect(r.tipo).toBe('producto');
        expect(r.producto).toBe(arroz);
    });
});
