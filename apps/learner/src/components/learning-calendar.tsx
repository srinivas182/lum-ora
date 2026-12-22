import { monthGrid, shiftMonth, todayInSouthAfrica, weekDates, weekSummary, type LearningWeek } from '@lumora/core';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { request, type CalendarView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';
import { currentLocale, tr } from '@/i18n/tr';

const DAY = () => tr('ui.day-letters').split(',');
const DAY_NAME = () => [tr('ui.monday'), tr('ui.tuesday'), tr('ui.wednesday'), tr('ui.thursday'), tr('ui.friday'), tr('ui.saturday'), tr('ui.sunday')];

/** This week as seven calm dots and one kind sentence (Sprint 5B), as on the website. */
export function WeekStrip({ week }: { week: LearningWeek }) {
  const { world } = useWorld();
  const c = world.colors;
  const today = todayInSouthAfrica();
  return (
    <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]} accessibilityLabel={tr('ui.my-learning-week')}>
      <Text style={[styles.h2, { color: c.text }]}>{weekSummary(week, world.key, currentLocale())}</Text>
      <View style={styles.strip}>
        {weekDates(today).map((d, i) => {
          const learned = week.days.includes(d);
          return (
            <View key={d} style={styles.day} accessible accessibilityLabel={`${DAY_NAME()[i]}${learned ? ', learned' : ''}`}>
              <View style={[styles.dot, { borderColor: d === today ? c.primary : c.border, backgroundColor: learned ? c.accent : 'transparent' }]}>
                <Text style={[styles.dotText, { color: learned ? '#FFFFFF' : c.textMuted }]}>{learned ? '✓' : ''}</Text>
              </View>
              <Text style={[styles.small, { color: c.textMuted }]}>{DAY()[i]}</Text>
            </View>
          );
        })}
      </View>
    </View>
  );
}

/** Goal picker: 1–7 learning days a week. */
export function GoalPicker({ learnerUuid, goal, token, onSaved }: { learnerUuid: string; goal: number; token: string | null; onSaved?: (week: LearningWeek) => void }) {
  const [value, setValue] = useState(goal);
  useEffect(() => setValue(goal), [goal]);
  return (
    <View style={styles.goals} accessibilityRole="radiogroup" accessibilityLabel={tr('ui.learning-days-a-week')}>
      {[1, 2, 3, 4, 5, 6, 7].map((n) => (
        <Pressable key={n} accessibilityRole="radio" accessibilityState={{ checked: value === n }}
          onPress={() => { setValue(n); void request<{ data: LearningWeek }>('PUT', `/learners/${learnerUuid}/weekly-goal`, { weekly_goal: n }, token).then((r) => onSaved?.(r.data)).catch(() => undefined); }}
          style={[styles.goal, { backgroundColor: value === n ? '#17202D' : '#F5F7FA' }]}>
          <Text style={[styles.goalText, { color: value === n ? '#FFFFFF' : '#647084' }]}>{n}</Text>
        </Pressable>
      ))}
    </View>
  );
}

/** Month view of learning days with the weekly goal (Sprint 5B). */
export function MonthCalendar() {
  const { world } = useWorld();
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const c = world.colors;
  const today = todayInSouthAfrica();
  const [month, setMonth] = useState(today.slice(0, 7));
  const [data, setData] = useState<CalendarView | null>(null);
  useEffect(() => {
    if (!learner) return;
    request<{ data: CalendarView }>('GET', `/learners/${learner.uuid}/calendar?month=${month}`, undefined, token).then((r) => setData(r.data)).catch(() => undefined);
  }, [learner, month, token]);
  if (!data || !learner) return null;
  const learned = new Map(data.days.map((d) => [d.date, d]));
  const planned = new Set(data.revision ?? []);
  const label = `${tr('ui.months').split(',')[Number(month.slice(5, 7)) - 1] ?? ''} ${month.slice(0, 4)}`;
  return (
    <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]} accessibilityLabel={tr('ui.my-learning-days')}>
      <View style={styles.head}>
        <Text style={[styles.h2, { color: c.text }]}>{tr('ui.my-learning-days')}</Text>
        <View style={styles.nav}>
          <Pressable accessibilityRole="button" accessibilityLabel={tr('ui.previous-month')} onPress={() => setMonth(shiftMonth(month, -1))} style={styles.navBtn}><Text style={[styles.h2, { color: c.text }]}>‹</Text></Pressable>
          <Text style={[styles.small, { color: c.text, fontSize: 14 }]}>{label}</Text>
          <Pressable accessibilityRole="button" accessibilityLabel={tr('ui.next-month')} disabled={month >= shiftMonth(today.slice(0, 7), 3)} onPress={() => setMonth(shiftMonth(month, 1))} style={[styles.navBtn, month >= shiftMonth(today.slice(0, 7), 3) && { opacity: 0.3 }]}><Text style={[styles.h2, { color: c.text }]}>›</Text></Pressable>
        </View>
      </View>
      <View style={styles.row}>{DAY().map((d, i) => <Text key={i} style={[styles.cellHead, { color: c.textMuted }]}>{d}</Text>)}</View>
      {monthGrid(month).map((row, r) => (
        <View key={r} style={styles.row}>
          {row.map((d, i) => {
            const day = d ? learned.get(d) : undefined;
            return (
              <View key={i} style={styles.cell}>
                {d && (
                  <View accessible accessibilityLabel={`${d}${day ? `, ${tr('ui.learned-minutes', { n: day.minutes })}` : ''}${planned.has(d) ? `, ${tr('rev.calendarKey')}` : ''}`}
                    style={[styles.date, { backgroundColor: day ? c.accent : 'transparent', borderColor: d === today ? c.primary : planned.has(d) && !day ? c.accent : 'transparent' }]}>
                    <Text style={[styles.dateText, { color: day ? '#FFFFFF' : d > today && !planned.has(d) ? c.border : c.text }]}>{Number(d.slice(8))}</Text>
                  </View>
                )}
              </View>
            );
          })}
        </View>
      ))}
      <Text style={[styles.body, { color: c.textMuted }]}>{tr('ui.month-line', { n: data.days.length })}</Text>
      {planned.size > 0 && <Text style={[styles.body, { color: c.text }]}>◯ {tr('rev.calendarKey')}</Text>}
      {data.can_set_goal && (
        <View style={{ gap: 6 }}>
          <Text style={[styles.small, { color: c.text, fontSize: 14 }]}>{tr('ui.my-weekly-goal-learning-days-a')}</Text>
          <GoalPicker learnerUuid={learner.uuid} goal={data.week.goal} token={token} onSaved={(wk) => setData({ ...data, week: wk })} />
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { padding: 16, borderWidth: 1, gap: 10 },
  h2: { fontFamily: fontFamily.heading, fontSize: 18 },
  body: { fontFamily: fontFamily.body, fontSize: 14 },
  small: { fontFamily: fontFamily.bodyBold, fontSize: 12 },
  strip: { flexDirection: 'row', justifyContent: 'space-between' },
  day: { alignItems: 'center', gap: 4 },
  dot: { width: 36, height: 36, borderRadius: 18, borderWidth: 2, alignItems: 'center', justifyContent: 'center' },
  dotText: { fontFamily: fontFamily.headingBold, fontSize: 14 },
  goals: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  goal: { width: 42, height: 44, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  goalText: { fontFamily: fontFamily.headingBold, fontSize: 15 },
  head: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', gap: 6 },
  nav: { flexDirection: 'row', alignItems: 'center', gap: 4 },
  navBtn: { width: 40, height: 40, alignItems: 'center', justifyContent: 'center' },
  row: { flexDirection: 'row' },
  cellHead: { flex: 1, textAlign: 'center', fontFamily: fontFamily.bodyBold, fontSize: 12 },
  cell: { flex: 1, alignItems: 'center', paddingVertical: 2 },
  date: { width: 34, height: 34, borderRadius: 17, borderWidth: 2, alignItems: 'center', justifyContent: 'center' },
  dateText: { fontFamily: fontFamily.bodyBold, fontSize: 13 },
});
