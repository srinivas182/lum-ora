import type { ShapeColour, ShapeKind } from '@lumora/core';
import Svg, { Circle, Path, Polygon, Rect } from 'react-native-svg';

export const SHAPE_FILL: Record<ShapeColour, string> = { red: '#E5484D', blue: '#3B82F6', yellow: '#F5B700', green: '#30A46C' };

/** A big, friendly shape for the Shapes game (Sprint 11A), the same as the website. */
export function ShapeIcon({ shape, colour, size = 96 }: { shape: ShapeKind; colour: ShapeColour; size?: number }) {
  const common = { fill: SHAPE_FILL[colour], stroke: '#17202D', strokeWidth: 3, strokeLinejoin: 'round' as const };
  return (
    <Svg width={size} height={size} viewBox="0 0 100 100" accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
      {shape === 'circle' && <Circle cx="50" cy="50" r="38" {...common} />}
      {shape === 'square' && <Rect x="14" y="14" width="72" height="72" rx="6" {...common} />}
      {shape === 'rectangle' && <Rect x="8" y="28" width="84" height="44" rx="6" {...common} />}
      {shape === 'triangle' && <Polygon points="50,12 90,86 10,86" {...common} />}
      {shape === 'star' && <Polygon points="50,8 61,38 93,38 67,57 77,89 50,70 23,89 33,57 7,38 39,38" {...common} />}
      {shape === 'heart' && <Path d="M50 86 C20 64 8 48 8 32 C8 18 19 9 31 9 C40 9 46 14 50 21 C54 14 60 9 69 9 C81 9 92 18 92 32 C92 48 80 64 50 86 Z" {...common} />}
    </Svg>
  );
}
