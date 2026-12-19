import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Card, Row, Toggle } from '@/components/grown-up-ui';
import { messageOf, request, type NotificationChannel, type NotificationPreferences } from '@/lib/api';
import { tr } from '@/i18n/tr';

const LABEL = (): Record<NotificationChannel, string> => ({ in_app: tr('ui.in-lumora'), push: 'Push', whatsapp: 'WhatsApp', email: 'E-mail', sms: 'SMS' });

/**
 * Notification settings in the app (Sprint 6C), the same as the website:
 * channels per message type, and the family's quiet hours. Pass a child's
 * uuid to manage that child's reminders.
 */
export function NotificationSettings({ token, learnerUuid, title }: { token: string | null; learnerUuid?: string; title?: string }) {
  const [prefs, setPrefs] = useState<NotificationPreferences | null>(null);
  const [note, setNote] = useState<string>();
  const query = learnerUuid ? `?learner=${learnerUuid}` : '';

  useEffect(() => {
    request<{ data: NotificationPreferences }>('GET', `/me/notification-preferences${query}`, undefined, token).then((r) => setPrefs(r.data)).catch((e) => setNote(messageOf(e)));
  }, [query, token]);

  async function save(body: Record<string, unknown>) {
    try {
      const r = await request<{ data: NotificationPreferences }>('PUT', `/me/notification-preferences${query}`, { ...body, learner_settings: learnerUuid }, token);
      setPrefs(r.data);
      setNote(tr('ui.saved'));
    } catch (e) {
      setNote(messageOf(e));
    }
  }

  if (!prefs) return null;
  return (
    <Card title={title ?? tr('ui.notifications')} body={tr('ui.choose-how-lumora-reaches-you-safety')}>
      {prefs.types.map((t) => (
        <View key={t.key} style={styles.type}>
          <Text style={styles.label}>{t.label}</Text>
          <Text style={styles.help}>{t.description}</Text>
          {t.channels.map((c) => (
            <Row key={c.channel} label={LABEL()[c.channel]} right={<Toggle label={`${t.label}: ${LABEL()[c.channel]}`} value={c.enabled} disabled={!t.can_opt_out} onChange={(v) => void save({ preferences: [{ type: t.key, channel: c.channel, enabled: v }] })} />} />
          ))}
        </View>
      ))}
      {!learnerUuid && (
        <View style={styles.type}>
          <Text style={styles.label}>{tr('ui.quiet-hours')}</Text>
          <Text style={styles.help}>{tr('ui.no-reminders-between-these-times-south')}</Text>
          <View style={styles.row}>
            <TextInput accessibilityLabel={tr('ui.quiet-hours-start')} value={prefs.quiet_start} onChangeText={(v) => setPrefs({ ...prefs, quiet_start: v })} style={styles.time} maxLength={5} keyboardType="numbers-and-punctuation" />
            <Text style={styles.help}>to</Text>
            <TextInput accessibilityLabel={tr('ui.quiet-hours-end')} value={prefs.quiet_end} onChangeText={(v) => setPrefs({ ...prefs, quiet_end: v })} style={styles.time} maxLength={5} keyboardType="numbers-and-punctuation" />
            <Pressable accessibilityRole="button" onPress={() => void save({ quiet_start: prefs.quiet_start, quiet_end: prefs.quiet_end })} style={styles.save}><Text style={styles.saveText}>{tr('ui.save')}</Text></Pressable>
          </View>
        </View>
      )}
      {note && <Text style={styles.help}>{note}</Text>}
    </Card>
  );
}

const styles = StyleSheet.create({
  type: { gap: 4, paddingVertical: 8, borderTopWidth: 1, borderTopColor: '#E6E9EF' },
  label: { fontFamily: 'Manrope_800ExtraBold', fontSize: 15, color: '#17202D' },
  help: { fontFamily: 'DMSans_400Regular', fontSize: 13, color: '#647084' },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  time: { borderWidth: 1, borderColor: '#E6E9EF', borderRadius: 12, paddingHorizontal: 12, minHeight: 44, width: 76, fontFamily: 'DMSans_700Bold', fontSize: 15, color: '#17202D' },
  save: { backgroundColor: '#17202D', borderRadius: 12, paddingHorizontal: 16, minHeight: 44, justifyContent: 'center' },
  saveText: { color: '#FFFFFF', fontFamily: 'Manrope_800ExtraBold', fontSize: 14 },
});
