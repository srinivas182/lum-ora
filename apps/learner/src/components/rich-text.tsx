import { richText, type Span } from '@lumora/core';
import { StyleSheet, Text, View, type TextStyle } from 'react-native';
import { fontFamily } from '@/theme/world';

function spans(list: Span[], base: TextStyle) {
  return list.map((s, i) => {
    switch (s.t) {
      case 'b': return <Text key={i} style={{ fontFamily: fontFamily.bodyBold }}>{s.v}</Text>;
      case 'i': return <Text key={i} style={{ fontStyle: 'italic' }}>{s.v}</Text>;
      case 'code': return <Text key={i} style={styles.code}>{s.v}</Text>;
      // Inline fractions as ⁿ⁄ₙ-style text; screen readers hear "3 over 8".
      case 'frac': return <Text key={i} accessibilityLabel={`${s.n} over ${s.d}`} style={{ fontFamily: fontFamily.bodyBold }}>{s.n}⁄{s.d}</Text>;
      case 'sup': return <Text key={i} accessibilityLabel={`${s.base} to the power ${s.exp}`}>{s.base}<Text style={{ fontSize: (base.fontSize ?? 15) * 0.7, lineHeight: (base.fontSize ?? 15) * 0.9 }}>{s.exp}</Text></Text>;
      default: return <Text key={i}>{s.v}</Text>;
    }
  });
}

/** Lumi's formatting in the app, from the same parser as the website (@lumora/core). */
export function RichText({ text, maths = true, style }: { text: string; maths?: boolean; style: TextStyle }) {
  return (
    <View style={{ gap: 6 }}>
      {richText(text, maths).map((b, i) =>
        b.t === 'p' ? <Text key={i} style={style}>{spans(b.spans, style)}</Text> : (
          <View key={i} style={{ gap: 3 }}>
            {b.items.map((it, j) => (
              <View key={j} style={styles.item}>
                <Text style={style}>{b.t === 'ul' ? '•' : `${j + 1}.`}</Text>
                <Text style={[style, { flex: 1 }]}>{spans(it, style)}</Text>
              </View>
            ))}
          </View>
        ),
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  item: { flexDirection: 'row', gap: 6 },
  code: { fontFamily: 'monospace', backgroundColor: 'rgba(0,0,0,0.05)' },
});
