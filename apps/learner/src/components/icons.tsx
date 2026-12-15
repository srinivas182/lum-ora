import Svg, { Circle, Path, Rect } from 'react-native-svg';

export type DoorKey = 'explore' | 'learn' | 'build';

/** The three Lumora doors: Explore, Learn, Build. */
export function DoorIcon({ door, size = 28, color }: { door: DoorKey; size?: number; color: string }) {
  const common = { stroke: color, strokeWidth: 2.2, fill: 'none', strokeLinecap: 'round' as const, strokeLinejoin: 'round' as const };
  return (
    <Svg width={size} height={size} viewBox="0 0 24 24">
      {door === 'explore' && (
        <>
          <Circle cx="12" cy="12" r="9" {...common} />
          <Path d="M15.5 8.5 L13.5 13.5 L8.5 15.5 L10.5 10.5 Z" {...common} />
        </>
      )}
      {door === 'learn' && (
        <>
          <Path d="M3 5.5 C6 4 9 4 12 6 C15 4 18 4 21 5.5 V19 C18 17.5 15 17.5 12 19 C9 17.5 6 17.5 3 19 Z" {...common} />
          <Path d="M12 6 V19" {...common} />
        </>
      )}
      {door === 'build' && (
        <>
          <Rect x="3" y="13" width="8" height="8" rx="1.5" {...common} />
          <Rect x="13" y="13" width="8" height="8" rx="1.5" {...common} />
          <Rect x="8" y="3" width="8" height="8" rx="1.5" {...common} />
        </>
      )}
    </Svg>
  );
}
