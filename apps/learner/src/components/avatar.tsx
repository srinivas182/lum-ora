import Svg, { Circle, Path, Rect } from 'react-native-svg';

/**
 * Learner avatar. Sprint 0 ships the base character; the avatar builder
 * (skin, hair, clothes, earned items) arrives in Sprint 2.
 */
export function Avatar({ size = 48, skin = '#8D5A3B', hair = '#2A1A12', shirt = '#EF5B37', cap = true }: {
  size?: number;
  skin?: string;
  hair?: string;
  shirt?: string;
  cap?: boolean;
}) {
  return (
    <Svg width={size} height={size} viewBox="0 0 80 80" accessibilityLabel="Your avatar">
      <Circle cx="40" cy="40" r="40" fill="#FFE7DA" />
      <Path d="M14 80 C16 60 28 54 40 54 C52 54 64 60 66 80Z" fill={shirt} />
      <Circle cx="40" cy="36" r="17" fill={skin} />
      <Path d="M22 30 C22 16 58 16 58 30 C58 26 50 22 40 22 C30 22 22 26 22 30Z" fill={hair} />
      {cap && (
        <>
          <Path d="M20 30 C20 18 60 18 60 30 L62 31 C62 33 18 33 18 31Z" fill="#F5C84B" />
          <Rect x="36" y="16" width="8" height="5" rx="2" fill="#F5C84B" />
        </>
      )}
      <Circle cx="34" cy="38" r="2.2" fill="#17202D" />
      <Circle cx="46" cy="38" r="2.2" fill="#17202D" />
      <Path d="M34 45 Q40 49 46 45" stroke="#17202D" strokeWidth={2.2} fill="none" strokeLinecap="round" />
    </Svg>
  );
}
