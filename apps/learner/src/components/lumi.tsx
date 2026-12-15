import Svg, { Circle, Ellipse, Path, Defs, RadialGradient, Stop } from 'react-native-svg';

/** Lumi, the Lumora guide. Same character in every world; only size changes. */
export function Lumi({ size = 96 }: { size?: number }) {
  return (
    <Svg width={size} height={size * 1.08} viewBox="0 0 100 108" accessibilityLabel="Lumi">
      <Defs>
        <RadialGradient id="lumiBody" cx="35%" cy="30%" r="75%">
          <Stop offset="0" stopColor="#FFF3B0" />
          <Stop offset="0.45" stopColor="#FFD54A" />
          <Stop offset="1" stopColor="#E6A817" />
        </RadialGradient>
      </Defs>
      <Ellipse cx="50" cy="102" rx="26" ry="5" fill="#17202D" opacity={0.12} />
      <Path d="M50 22 L50 8" stroke="#E0AE2C" strokeWidth={4} strokeLinecap="round" />
      <Circle cx="50" cy="7" r="5" fill="#F5C84B" />
      <Path d="M38 24 L32 12" stroke="#E0AE2C" strokeWidth={3.5} strokeLinecap="round" />
      <Path d="M62 24 L68 12" stroke="#E0AE2C" strokeWidth={3.5} strokeLinecap="round" />
      <Circle cx="50" cy="60" r="38" fill="url(#lumiBody)" />
      <Circle cx="38" cy="56" r="10" fill="#FFFFFF" />
      <Circle cx="62" cy="56" r="10" fill="#FFFFFF" />
      <Circle cx="40" cy="57" r="5.5" fill="#17202D" />
      <Circle cx="60" cy="57" r="5.5" fill="#17202D" />
      <Circle cx="42" cy="55" r="1.8" fill="#FFFFFF" />
      <Circle cx="62" cy="55" r="1.8" fill="#FFFFFF" />
      <Path d="M40 74 Q50 82 60 74" stroke="#17202D" strokeWidth={3.5} fill="none" strokeLinecap="round" />
      <Ellipse cx="28" cy="70" rx="5" ry="3" fill="#FF9C76" opacity={0.5} />
      <Ellipse cx="72" cy="70" rx="5" ry="3" fill="#FF9C76" opacity={0.5} />
    </Svg>
  );
}
