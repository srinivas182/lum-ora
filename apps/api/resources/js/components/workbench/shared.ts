import type { Placement, Scene, Tool } from '@lumora/core';

/** Colours for parts and terrain, shared by the 2D and 3D views (Sprint 9B). */
export const MATERIAL_COLOUR: Record<string, string> = { wood: '#C8873A', steel: '#7B8794', concrete: '#B9B4AA', stone: '#8E8A84' };
export const GROUND = '#7DB46C';
export const EARTH = '#8A6A4A';
export const WATER = '#5AA9E6';
export const WEAK = '#E5484D';

export interface ViewProps {
    scene: Scene;
    design: Placement[];
    cursor: { x: number; y: number } | null;
    tool: Tool | null;
    weak: { from: number; to: number }[];
    testing: boolean;
    onCell: (x: number, y: number) => void;
    onHover?: (x: number, y: number) => void;
    label: string;
}

/** Can this browser draw the 3D view well? (S9-4: WebGL2, ≥ 3 GB memory, not low-data.) */
export function canUse3d(lowData: boolean): boolean {
    if (lowData || typeof window === 'undefined') return false;
    try {
        const memory = (navigator as Navigator & { deviceMemory?: number }).deviceMemory;
        if (memory !== undefined && memory < 3) return false;
        return !!document.createElement('canvas').getContext('webgl2');
    } catch {
        return false;
    }
}
