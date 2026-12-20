import { COLOUR_NAMES, SHAPE_NAMES, makeRound, praise, songsForLevel, type GameChoice, type GameKey, type GameQuestion, type Song } from '@lumora/core';
import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Pressable, StyleSheet, Text, View } from 'react-native';
import { celebrate } from '@/components/celebration';
import { ShapeIcon } from '@/components/games/shape-icon';
import { Lumi } from '@/components/lumi';
import { WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { request, type GamePlayReply, type GamesView } from '@/lib/api';
import { useSession } from '@/session/session';
import { deviceReadAloud } from '@/speech/read-aloud';
import { fontFamily, useWorld } from '@/theme/world';

const KEYS: GameKey[] = ['sounds', 'counting', 'shapes', 'songs'];

/**
 * One early learning game (Sprint 11A), the same as the website: Lumi speaks
 * every question, choices are big pictures, a wrong tap dims that choice,
 * and a round ends with praise, never a score.
 */
export default function GameScreen() {
  const t = useT();
  const { world } = useWorld();
  const { learner, learnerToken, guardianToken } = useSession();
  const params = useLocalSearchParams<{ game: string }>();
  const game = (KEYS.includes(params.game as GameKey) ? params.game : 'counting') as GameKey;
  const lang = learner?.home_language === 'zu' ? 'zu' : 'en';
  const token = learnerToken ?? guardianToken;
  const [level, setLevel] = useState<number | null>(null);
  const [max, setMax] = useState(1);
  const c = world.colors;

  useEffect(() => {
    if (learner) request<{ data: GamesView }>('GET', `/learners/${learner.uuid}/games`, undefined, token).then((r) => { setLevel(r.data.games[game].level); setMax(r.data.games[game].max); }).catch(() => setLevel(1));
  }, [learner, token, game]);
  const save = useCallback(async (correct: number, total: number, seconds: number, played: number) => {
    if (!learner) return;
    try {
      const r = await request<{ data: GamePlayReply }>('POST', `/learners/${learner.uuid}/games/${game}/plays`, { level: played, correct, total, seconds, language: lang }, token);
      setLevel(r.data.level);
      celebrate(r.data.celebrate);
    } catch { /* offline or resting: the round still happened for the child */ }
  }, [learner, game, lang, token]);

  return (
    <WorldScreen>
      <View style={styles.top}>
        <Pressable accessibilityRole="link" onPress={() => router.back()}><Text style={[styles.back, { color: c.accentText }]}>← {t('games.back')}</Text></Pressable>
        {level !== null && <Text style={[styles.small, { color: c.textMuted }]}>{t('games.grownups', { level, max })}</Text>}
      </View>
      {level === null ? null : game === 'songs'
        ? <Songs level={level} lang={lang} onDone={(n, s) => void save(n, n, s, level)} />
        : <Round game={game} level={level} lang={lang} onDone={(ok, total, s) => void save(ok, total, s, level)} />}
    </WorldScreen>
  );
}

function say(text: string, lang: string) {
  void deviceReadAloud.speak(text, { language: lang });
}

function Round({ game, level, lang, onDone }: { game: GameKey; level: number; lang: 'en' | 'zu'; onDone: (correct: number, total: number, seconds: number) => void }) {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const [seed, setSeed] = useState(() => Math.floor(Math.random() * 1e9));
  const [round, setRound] = useState<GameQuestion[]>(() => makeRound(game, level, seed, lang));
  const [index, setIndex] = useState(0);
  const [wrong, setWrong] = useState<number[]>([]);
  const [right, setRight] = useState<number | null>(null);
  const [correct, setCorrect] = useState(0);
  const [done, setDone] = useState(false);
  const started = useRef(Date.now());
  const q = round[index];

  useEffect(() => { if (q && !done) say(q.say[lang], lang); return () => deviceReadAloud.stop(); }, [q, done, lang]);

  if (done) {
    return (
      <View style={[styles.praise, { backgroundColor: c.accentSoft, borderColor: c.border, borderRadius: world.radius.lg }]} accessibilityLiveRegion="polite">
        <Lumi size={140} mood="celebrating" />
        <Text style={[styles.big, { color: c.text }]}>{praise(correct, round.length, seed)[lang]}</Text>
        <Pressable accessibilityRole="button" onPress={() => { const s = Math.floor(Math.random() * 1e9); setSeed(s); setRound(makeRound(game, level, s, lang)); setIndex(0); setWrong([]); setRight(null); setCorrect(0); setDone(false); started.current = Date.now(); }}
          style={[styles.primary, { backgroundColor: c.primary }]}>
          <Text style={[styles.primaryText, { color: c.onPrimary }]}>🔁 {t('games.again')}</Text>
        </Pressable>
      </View>
    );
  }
  if (!q) return null;

  const choose = (i: number) => {
    if (right !== null || wrong.includes(i)) return;
    if (i === q.answer) {
      setRight(i);
      const firstTry = wrong.length === 0;
      if (firstTry) setCorrect((n) => n + 1);
      say(t('games.yes'), lang);
      setTimeout(() => {
        setRight(null);
        setWrong([]);
        if (index + 1 >= round.length) {
          const total = correct + (firstTry ? 1 : 0);
          setDone(true);
          say(praise(total, round.length, seed)[lang], lang);
          onDone(total, round.length, Math.round((Date.now() - started.current) / 1000));
        } else {
          setIndex(index + 1);
        }
      }, 900);
    } else {
      setWrong([...wrong, i]);
      say(t('games.tryAnother'), lang);
      AccessibilityInfo.announceForAccessibility(t('games.tryAnother'));
    }
  };
  const columns = q.choices.length > 3 ? 2 : q.choices.length;

  return (
    <View style={{ gap: 18 }}>
      <View style={[styles.ask, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
        <Lumi size={72} mood="talking" />
        <Text style={[styles.prompt, { color: c.text }]} accessibilityLiveRegion="polite">{q.say[lang]}</Text>
        <Pressable accessibilityRole="button" accessibilityLabel={t('games.listen')} onPress={() => say(q.say[lang], lang)} style={[styles.listen, { backgroundColor: c.accentSoft }]}><Text style={{ fontSize: 28 }}>🔊</Text></Pressable>
      </View>
      <View style={styles.dots} accessibilityElementsHidden>{round.map((_, i) => <View key={i} style={[styles.dot, { backgroundColor: i < index ? c.primary : c.border }]} />)}</View>
      {q.picture && (
        <View style={[styles.picture, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]} accessibilityElementsHidden>
          {Array.from({ length: q.picture.count }, (_, i) => <Text key={i} style={{ fontSize: 42 }}>{q.picture!.emoji}</Text>)}
        </View>
      )}
      <View style={styles.choices}>
        {q.choices.map((ch, i) => (
          <Pressable key={i} accessibilityRole="button" accessibilityLabel={label(ch, lang)} accessibilityState={{ disabled: wrong.includes(i) }} onPress={() => choose(i)}
            style={[styles.choice, { width: `${100 / columns - 3}%`, backgroundColor: right === i ? '#D3F9D8' : c.surface, borderColor: right === i ? '#30A46C' : c.border, borderRadius: world.radius.lg, opacity: wrong.includes(i) ? 0.3 : 1 }]}>
            <ChoiceView c={ch} color={c.text} />
          </Pressable>
        ))}
      </View>
    </View>
  );
}

function Songs({ level, lang, onDone }: { level: number; lang: 'en' | 'zu'; onDone: (lines: number, seconds: number) => void }) {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const [song, setSong] = useState<Song | null>(null);
  const [line, setLine] = useState(0);
  const [taps, setTaps] = useState(0);
  const started = useRef(Date.now());
  useEffect(() => {
    if (!song) return;
    const text = song.lines[line]?.text[lang];
    if (!text) return;
    say(text, lang);
    const id = setTimeout(() => {
      if (line + 1 >= song.lines.length) { onDone(song.lines.length, Math.round((Date.now() - started.current) / 1000)); setSong(null); setLine(0); } else setLine(line + 1);
    }, 3500);
    return () => clearTimeout(id);
  }, [song, line, lang]);

  if (!song) {
    return (
      <View style={{ gap: 14 }}>
        <Text style={[styles.big, { color: c.text }]} accessibilityRole="header">{t('games.pickSong')}</Text>
        {songsForLevel(level).map((s) => (
          <Pressable key={s.key} accessibilityRole="button" onPress={() => { started.current = Date.now(); setTaps(0); setSong(s); setLine(0); }}
            style={[styles.songTile, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
            <Text style={{ fontSize: 48 }}>🎵</Text>
            <Text style={[styles.prompt, { color: c.text }]}>{s.title[lang]}</Text>
          </Pressable>
        ))}
      </View>
    );
  }
  return (
    <View style={{ alignItems: 'center', gap: 16 }} accessibilityLabel={song.title[lang]}>
      <Lumi size={110} mood="happy" />
      {song.lines.map((ln, i) => <Text key={i} style={[styles.line, { color: i === line ? c.text : c.textMuted, opacity: i === line ? 1 : 0.4 }]}>{ln.text[lang]}</Text>)}
      <Text style={[styles.small, { color: c.textMuted }]}>{t('games.tapBeat')}</Text>
      <Pressable accessibilityRole="button" accessibilityLabel={t('games.tapBeat')} onPress={() => setTaps(taps + 1)} style={[styles.drum, { backgroundColor: c.accentSoft }]}>
        <Text style={{ fontSize: 64 }}>🥁</Text>
      </Pressable>
    </View>
  );
}

function ChoiceView({ c, color }: { c: GameChoice; color: string }) {
  if (c.kind === 'letter') return <Text style={[styles.choiceText, { color }]}>{c.text}</Text>;
  if (c.kind === 'number') return <Text style={[styles.choiceText, { color }]}>{c.value}</Text>;
  if (c.kind === 'group') return <View style={styles.group}>{Array.from({ length: c.count }, (_, i) => <Text key={i} style={{ fontSize: 26 }}>{c.emoji}</Text>)}</View>;
  return <ShapeIcon shape={c.shape} colour={c.colour} size={96} />;
}

function label(c: GameChoice, l: 'en' | 'zu'): string {
  if (c.kind === 'letter') return c.text;
  if (c.kind === 'number') return String(c.value);
  if (c.kind === 'group') return `${c.count} ${c.emoji}`;
  return l === 'zu' ? `${SHAPE_NAMES[c.shape].zu} ${COLOUR_NAMES[c.colour].zu}` : `${COLOUR_NAMES[c.colour].en} ${SHAPE_NAMES[c.shape].en}`;
}

const styles = StyleSheet.create({
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  back: { fontFamily: fontFamily.bodyBold, fontSize: 16 },
  small: { fontFamily: fontFamily.body, fontSize: 12 },
  ask: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1, padding: 12 },
  prompt: { flex: 1, fontFamily: fontFamily.heading, fontSize: 22 },
  listen: { width: 60, height: 60, borderRadius: 30, alignItems: 'center', justifyContent: 'center' },
  dots: { flexDirection: 'row', justifyContent: 'center', gap: 8 },
  dot: { width: 12, height: 12, borderRadius: 6 },
  picture: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'center', gap: 10, borderWidth: 1, padding: 16 },
  choices: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'center', gap: 12 },
  choice: { minHeight: 130, borderWidth: 4, alignItems: 'center', justifyContent: 'center', padding: 10 },
  choiceText: { fontFamily: fontFamily.heading, fontSize: 56 },
  group: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'center', gap: 4 },
  praise: { alignItems: 'center', gap: 16, borderWidth: 1, padding: 24 },
  big: { fontFamily: fontFamily.heading, fontSize: 30, textAlign: 'center' },
  primary: { borderRadius: 28, paddingHorizontal: 32, paddingVertical: 18 },
  primaryText: { fontFamily: fontFamily.heading, fontSize: 22 },
  songTile: { borderWidth: 2, padding: 18, flexDirection: 'row', alignItems: 'center', gap: 14, minHeight: 100 },
  line: { fontFamily: fontFamily.heading, fontSize: 22, textAlign: 'center' },
  drum: { width: 140, height: 140, borderRadius: 70, alignItems: 'center', justifyContent: 'center' },
});
