import { DEFAULT_CHOICE, VIEW_BOX, draw, portraitViewBox, type AvatarChoice, type AvatarWorld } from '@lumora/avatar';
import { worlds } from '@lumora/tokens';
import { memo, useMemo } from 'react';
import { View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { useSession } from '@/session/session';
import { useWorld } from '@/theme/world';

/** Draws an avatar with react-native-svg — the same shapes the website draws with <svg>. */
export const AvatarFigure = memo(function AvatarFigure({ choice, world, size = 160, portrait = false, label }: { choice: AvatarChoice; world: AvatarWorld; size?: number; portrait?: boolean; label?: string }) {
  const shapes = useMemo(() => draw(choice, world), [choice, world]);
  return (
    <Svg width={size} height={portrait ? size : (size * 260) / 200} viewBox={portrait ? portraitViewBox(world) : VIEW_BOX} accessibilityLabel={label} accessible={!!label}>
      {shapes.map((s, i) => (
        <Path key={i} d={s.d} fill={s.fill ?? 'none'} stroke={s.stroke} strokeWidth={s.strokeWidth} strokeLinecap="round" strokeLinejoin="round" opacity={s.opacity} />
      ))}
    </Svg>
  );
});

/** Round badge of an avatar in its world's colours. */
export function AvatarBadge({ choice, world, size = 56 }: { choice: AvatarChoice; world: AvatarWorld; size?: number }) {
  const w = worlds[world];
  return (
    <View style={{ width: size, height: size, borderRadius: size / 2, overflow: 'hidden', backgroundColor: w.colors.accentSoft, borderWidth: 3, borderColor: w.colors.accent }}>
      <AvatarFigure choice={choice} world={world} size={size - 6} portrait />
    </View>
  );
}

/** The signed-in learner's own avatar (home and Me). */
export function Avatar({ size = 48 }: { size?: number }) {
  const { learner } = useSession();
  const { world } = useWorld();
  return <AvatarBadge choice={learner?.avatar ?? DEFAULT_CHOICE} world={world.key} size={size} />;
}
