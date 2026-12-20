import type { Placement, Scene, Tool } from '@lumora/core';
import * as Device from 'expo-device';

/** Colours shared by the app's 2D and 3D Workbench views (Sprint 9C), the same as the website. */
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
  label: string;
}

/** S9-4: 3D only with at least 3 GB of memory and low-data mode off; otherwise the simple view. */
export function canUse3d(lowData: boolean): boolean {
  if (lowData) return false;
  const memory = Device.totalMemory;
  return memory !== null && memory >= 3 * 1024 ** 3;
}
