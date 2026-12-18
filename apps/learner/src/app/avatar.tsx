import { CLOTHING_COLOURS, HAIR_COLOURS, POSES, SKIN_TONES, randomChoice, type AvatarChoice, type ClothingColour, type HairColour, type Slot } from '@lumora/avatar';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { AvatarFigure } from '@/components/avatar';
import { Button, Notice, WorldScreen } from '@/components/ui';
import { messageOf, request, type AvatarItemState, type AvatarState } from '@/lib/api';
import { deviceReadAloud } from '@/speech/read-aloud';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

type Tab = 'look' | 'hair' | 'clothes' | 'extras';

const LITTLE_STEPS = ['Pick your skin colour', 'Pick your hair', 'Pick your favourite colour', 'A hat or a backpack?'] as const;
const OPTIONAL: Slot[] = ['glasses', 'headwear', 'accessory', 'held'];

/**
 * Avatar builder (Sprint 2C), same design as the website:
 * Little Builders get four big picture steps read aloud; Rising Builders tabs
 * per part; Future Builders every style, with locked items showing how to
 * earn them. Surprise me, undo and save everywhere. Items are earned, never bought.
 */
export default function AvatarBuilderScreen() {
  const { learner, learnerToken, guardianToken, refresh } = useSession();
  const { world } = useWorld();
  const token = learnerToken ?? guardianToken;
  const [state, setState] = useState<AvatarState | null>(null);
  const [choice, setChoice] = useState<AvatarChoice | null>(null);
  const [history, setHistory] = useState<AvatarChoice[]>([]);
  const [tab, setTab] = useState<Tab>('look');
  const [step, setStep] = useState(0);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const c = world.colors;
  const little = world.key === 'little';
  const url = learner ? `/learners/${learner.uuid}/avatar` : '';

  useEffect(() => {
    if (!url) return;
    request<{ data: AvatarState }>('GET', url, undefined, token)
      .then((r) => {
        setState(r.data);
        setChoice(r.data.choice);
      })
      .catch((e) => setError(messageOf(e)));
  }, [url, token]);

  useEffect(() => {
    if (little) void deviceReadAloud.speak(LITTLE_STEPS[step]!, { language: learner?.home_language ?? 'en' });
    return () => deviceReadAloud.stop();
  }, [little, step, learner?.home_language]);

  if (!learner || !state || !choice) {
    return <WorldScreen>{error ? <Notice tone="error">{error}</Notice> : <Text style={{ color: c.textMuted }}>Loading…</Text>}</WorldScreen>;
  }

  const earned = state.items.filter((i) => i.owned && i.unlock !== 'starter').map((i) => i.key);
  const change = (next: Partial<AvatarChoice>) => {
    setHistory((h) => [...h.slice(-19), choice]);
    setChoice({ ...choice, ...next });
  };

  async function save() {
    setBusy(true);
    setError(undefined);
    try {
      await request('PUT', url, { choice }, token);
      await refresh();
      if (little) await deviceReadAloud.speak(`Looking great, ${learner?.first_name}!`, { language: learner?.home_language ?? 'en' });
      router.back();
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  }

  const tile = (on: boolean, locked = false) => [styles.tile, { borderColor: on ? c.text : c.border, borderRadius: world.radius.md, backgroundColor: c.surface, opacity: locked ? 0.55 : 1 }];
  const size = little ? 84 : 64;

  const options = (label: string, slot: Slot, full = false) => {
    const current = choice[slot as keyof AvatarChoice];
    const list = state.items.filter((i) => i.slot === slot && (!little || (i.owned && i.wearable_now)));
    return (
      <View style={styles.group} key={slot}>
        <Text style={[styles.label, { color: c.text }]}>{label}</Text>
        <View style={styles.grid}>
          {OPTIONAL.includes(slot) && (
            <Pressable accessibilityRole="button" accessibilityState={{ selected: current === null }} onPress={() => change({ [slot]: null } as Partial<AvatarChoice>)} style={tile(current === null)}>
              <Text style={[styles.tileText, { color: c.text }]}>None</Text>
            </Pressable>
          )}
          {list.map((i: AvatarItemState) => {
            const usable = i.owned && i.wearable_now;
            return (
              <Pressable key={i.key} accessibilityRole="button" accessibilityLabel={usable ? i.name : `${i.name}, locked. ${i.hint ?? ''}`} accessibilityState={{ selected: current === i.key, disabled: !usable }} disabled={!usable}
                onPress={() => change({ [slot]: i.key } as Partial<AvatarChoice>)} style={tile(current === i.key, !usable)}>
                <AvatarFigure choice={{ ...choice, [slot]: i.key }} world={world.key} size={size} portrait={!full} />
                <Text style={[styles.tileText, { color: c.text }]} numberOfLines={2}>{usable ? i.name : `🔒 ${i.name}`}</Text>
                {!usable && i.hint && <Text style={[styles.hint, { color: c.textMuted }]} numberOfLines={3}>{i.hint}</Text>}
              </Pressable>
            );
          })}
        </View>
      </View>
    );
  };

  const swatches = (label: string, colours: [string, string][], value: string, pick: (k: string) => void) => (
    <View style={styles.group} key={label}>
      <Text style={[styles.label, { color: c.text }]}>{label}</Text>
      <View style={styles.swatches}>
        {colours.map(([k, hex]) => (
          <Pressable key={k} accessibilityRole="button" accessibilityLabel={`${label}: ${k.replace('-', ' ')}`} accessibilityState={{ selected: value === k }} onPress={() => pick(k)}
            style={[styles.swatch, { backgroundColor: hex, width: little ? 56 : 40, height: little ? 56 : 40, borderColor: value === k ? c.text : 'rgba(0,0,0,0.12)', borderWidth: value === k ? 3 : 1 }]} />
        ))}
      </View>
    </View>
  );

  return (
    <WorldScreen scroll={false}>
      <View style={[styles.preview, { backgroundColor: c.accentSoft, borderRadius: world.radius.lg }]}>
        <AvatarFigure choice={choice} world={world.key} size={little ? 170 : 150} label={`${learner.first_name}'s avatar`} />
      </View>
      {error && <Notice tone="error">{error}</Notice>}

      {little ? (
        <View style={styles.steps}>
          {LITTLE_STEPS.map((s, i) => <Pressable key={s} accessibilityRole="button" accessibilityLabel={s} onPress={() => setStep(i)} style={[styles.dot, { backgroundColor: i <= step ? c.accent : c.border }]} />)}
        </View>
      ) : (
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.tabs}>
          {(['look', 'hair', 'clothes', 'extras'] as Tab[]).map((t) => (
            <Pressable key={t} accessibilityRole="tab" accessibilityState={{ selected: tab === t }} onPress={() => setTab(t)} style={[styles.tab, { backgroundColor: tab === t ? c.text : c.surface, borderColor: c.border }]}>
              <Text style={[styles.tabText, { color: tab === t ? c.surface : c.text }]}>{{ look: 'Skin & face', hair: 'Hair', clothes: 'Clothes', extras: 'Extras' }[t]}</Text>
            </Pressable>
          ))}
        </ScrollView>
      )}

      <ScrollView style={{ flex: 1 }} contentContainerStyle={{ gap: 16, paddingBottom: 24 }}>
        {little ? (
          <>
            <Text style={[styles.stepTitle, { color: c.text }]} accessibilityRole="header">{LITTLE_STEPS[step]}</Text>
            {step === 0 && swatches('Skin', SKIN_TONES.map((h, i) => [String(i), h]), String(choice.skin), (k) => change({ skin: Number(k) }))}
            {step === 1 && options('Hair', 'hair')}
            {step === 2 && swatches('Favourite colour', Object.entries(CLOTHING_COLOURS), choice.topColour, (k) => change({ topColour: k as ClothingColour, fabricColour: k as ClothingColour }))}
            {step === 3 && (
              <View style={styles.grid}>
                {[
                  { label: 'Nothing', next: { headwear: null, accessory: null } },
                  { label: 'Cap', next: { headwear: 'cap', accessory: null } },
                  { label: 'Sun hat', next: { headwear: 'bucket-hat', accessory: null } },
                  { label: 'Backpack', next: { headwear: null, accessory: 'backpack' } },
                ].map((o) => {
                  const on = choice.headwear === o.next.headwear && choice.accessory === o.next.accessory;
                  return (
                    <Pressable key={o.label} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={() => change(o.next)} style={tile(on)}>
                      <AvatarFigure choice={{ ...choice, ...o.next }} world={world.key} size={84} />
                      <Text style={[styles.tileText, { color: c.text }]}>{o.label}</Text>
                    </Pressable>
                  );
                })}
              </View>
            )}
            <View style={styles.row}>
              {step > 0 && <View style={{ flex: 1 }}><Button variant="ghost" label="Back" onPress={() => setStep(step - 1)} /></View>}
              {step < 3 && <View style={{ flex: 1 }}><Button variant="dark" label="Next" onPress={() => setStep(step + 1)} /></View>}
            </View>
          </>
        ) : (
          <>
            {tab === 'look' && [
              swatches('Skin tone', SKIN_TONES.map((h, i) => [String(i), h]), String(choice.skin), (k) => change({ skin: Number(k) })),
              options('Face', 'face'),
              options('Eyes', 'eyes'),
              <View style={styles.group} key="pose">
                <Text style={[styles.label, { color: c.text }]}>Pose</Text>
                <View style={styles.grid}>
                  {POSES.map((p) => (
                    <Pressable key={p} accessibilityRole="button" accessibilityState={{ selected: (choice.pose ?? 'stand') === p }} onPress={() => change({ pose: p })} style={tile((choice.pose ?? 'stand') === p)}>
                      <AvatarFigure choice={{ ...choice, pose: p }} world={world.key} size={64} />
                      <Text style={[styles.tileText, { color: c.text }]}>{{ stand: 'Standing', wave: 'Waving', cheer: 'Cheering' }[p]}</Text>
                    </Pressable>
                  ))}
                </View>
              </View>,
            ]}
            {tab === 'hair' && [
              options('Style', 'hair'),
              swatches('Hair colour', Object.entries(HAIR_COLOURS), choice.hairColour, (k) => change({ hairColour: k as HairColour })),
              ['doek', 'beanie', 'hijab'].includes(choice.hair) ? swatches('Fabric colour', Object.entries(CLOTHING_COLOURS), choice.fabricColour, (k) => change({ fabricColour: k as ClothingColour })) : null,
            ]}
            {tab === 'clothes' && [
              options('Top', 'top'),
              swatches('Top colour', Object.entries(CLOTHING_COLOURS), choice.topColour, (k) => change({ topColour: k as ClothingColour })),
              options('Bottom', 'bottom'),
              swatches('Bottom colour', Object.entries(CLOTHING_COLOURS), choice.bottomColour, (k) => change({ bottomColour: k as ClothingColour })),
              options('Shoes', 'shoes', true),
              swatches('Shoe colour', Object.entries(CLOTHING_COLOURS), choice.shoesColour, (k) => change({ shoesColour: k as ClothingColour })),
            ]}
            {tab === 'extras' && [
              options('Glasses', 'glasses'),
              options('On my head', 'headwear'),
              options('Accessory', 'accessory'),
              options('In my hand', 'held', true),
              swatches('Accessory colour', Object.entries(CLOTHING_COLOURS), choice.fabricColour, (k) => change({ fabricColour: k as ClothingColour })),
            ]}
          </>
        )}
      </ScrollView>

      <View style={[styles.actions, { borderTopColor: c.border }]}>
        <View style={{ flex: 1 }}><Button variant="ghost" label="Surprise me" onPress={() => change(randomChoice(earned, world.key))} /></View>
        <View style={{ flex: 1 }}><Button variant="ghost" label="Undo" disabled={history.length === 0} onPress={() => { const prev = history[history.length - 1]; if (prev) { setChoice(prev); setHistory(history.slice(0, -1)); } }} /></View>
        <View style={{ flex: 1.3 }}><Button label="Save" loading={busy} onPress={() => void save()} /></View>
      </View>
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  preview: { alignItems: 'center', paddingVertical: 12 },
  steps: { flexDirection: 'row', gap: 8 },
  dot: { flex: 1, height: 12, borderRadius: 6 },
  stepTitle: { fontFamily: fontFamily.heading, fontSize: 26 },
  tabs: { gap: 8, paddingVertical: 4 },
  tab: { paddingHorizontal: 16, minHeight: 44, borderRadius: 14, borderWidth: 1, justifyContent: 'center' },
  tabText: { fontFamily: fontFamily.headingBold, fontSize: 14 },
  group: { gap: 8 },
  label: { fontFamily: fontFamily.headingBold, fontSize: 15 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  tile: { width: 100, minHeight: 100, borderWidth: 2, padding: 6, alignItems: 'center', justifyContent: 'center', gap: 4 },
  tileText: { fontFamily: fontFamily.bodyBold, fontSize: 12, textAlign: 'center' },
  hint: { fontFamily: fontFamily.body, fontSize: 10, textAlign: 'center' },
  swatches: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  swatch: { borderRadius: 999 },
  row: { flexDirection: 'row', gap: 10 },
  actions: { flexDirection: 'row', gap: 8, paddingTop: 10, borderTopWidth: 1 },
});
