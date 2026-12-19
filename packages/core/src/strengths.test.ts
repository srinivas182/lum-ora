import { describe, expect, it } from 'vitest';
import { compassPoint, compassPolygon, sparkStyle, toUnit, topArea } from './strengths';

describe('strength map drawing', () => {
  it('maps −1…+1 to 0…1 and treats no evidence as the centre', () => {
    expect(toUnit(-1)).toBe(0);
    expect(toUnit(0)).toBe(0.5);
    expect(toUnit(1)).toBe(1);
    expect(toUnit(null)).toBe(0);
    expect(toUnit(3)).toBe(1);
  });

  it('places axes clockwise from the top', () => {
    expect(compassPoint(0, 6, 1, 100)).toEqual({ x: 100, y: 0 });
    expect(compassPoint(3, 6, 1, 100)).toEqual({ x: 100, y: 200 });
    expect(compassPoint(1, 6, 0.5, 100).x).toBeGreaterThan(100);
    expect(compassPolygon([1, null], 10)).toBe('10,0 10,10');
  });

  it('makes brighter sparks bigger with more rays', () => {
    expect(sparkStyle(0)).toEqual({ scale: 0.7, opacity: 0.35, rays: 0 });
    expect(sparkStyle(3).rays).toBe(8);
    expect(sparkStyle(9)).toEqual(sparkStyle(3));
  });

  it('talks about the brightest, clearest area first', () => {
    const areas = [
      { key: 'a', glow: 2, confidence: 'low' as const },
      { key: 'b', glow: 2, confidence: 'medium' as const },
      { key: 'c', glow: 1, confidence: 'high' as const },
    ];
    expect(topArea(areas)?.key).toBe('b');
    expect(topArea([{ key: 'x', glow: 0, confidence: 'low' as const }])).toBeNull();
  });
});
