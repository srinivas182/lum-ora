import { deepLinkToSubscriptions, getAvailablePurchases, isUserCancelledError, useIAP, type Purchase } from 'expo-iap';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Linking, Platform, Pressable, StyleSheet, Text, View } from 'react-native';
import { messageOf, request, type Billing, type Learner } from '@/lib/api';
import { fontFamily } from '@/theme/world';
import { Notice } from './ui';

type Store = 'apple' | 'google';
const STORE: Store = Platform.OS === 'ios' ? 'apple' : 'google';
const PACKAGE = 'za.co.lumora.app';

/**
 * Grown-ups → each child's plan (Sprint 3D). This screen is behind the parent
 * PIN. Premium and Platinum can be bought through the App Store or Google
 * Play at the store's price. A plan bought on the website is changed there.
 * Lumora's server checks every purchase with Apple or Google before the plan
 * starts.
 */
export function FamilyPlans({ learners, token }: { learners: Learner[]; token: string | null }) {
  const [plans, setPlans] = useState<Record<string, Billing>>({});
  const [error, setError] = useState<string>();
  const [notice, setNotice] = useState<string>();
  const [busy, setBusy] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!token) return;
    const rows = await Promise.all(learners.map(async (l) => [l.uuid, (await request<{ data: Billing }>('GET', `/learners/${l.uuid}/billing`, undefined, token)).data] as const));
    setPlans(Object.fromEntries(rows));
  }, [learners, token]);

  useEffect(() => { load().catch((e) => setError(messageOf(e))); }, [load]);

  const verify = useCallback(async (purchase: Purchase) => {
    if (!purchase.purchaseToken) return;
    if (STORE === 'apple') await request('POST', '/store/apple/verify', { signed_transaction: purchase.purchaseToken }, token);
    else await request('POST', '/store/google/verify', { purchase_token: purchase.purchaseToken }, token);
  }, [token]);

  const finishing = useRef(false);
  const { connected, subscriptions, fetchProducts, requestPurchase, finishTransaction } = useIAP({
    onPurchaseSuccess: async (purchase) => {
      if (finishing.current) return;
      finishing.current = true;
      try {
        await verify(purchase);
        // Finish only after our server has the purchase, so nothing is lost if the network drops.
        await finishTransaction({ purchase, isConsumable: false });
        setNotice('Thank you! The new plan has started.');
        await load();
      } catch (e) {
        setError(`${messageOf(e)} Your purchase is safe: tap “Restore purchases” to try again.`);
      } finally {
        finishing.current = false;
        setBusy(null);
      }
    },
    onPurchaseError: (e) => {
      setBusy(null);
      if (!isUserCancelledError(e)) setError(e.message);
    },
  });

  const products = useMemo(() => Object.values(plans).find((b) => b.store)?.store?.products ?? [], [plans]);
  const skus = useMemo(() => products.map((p) => (STORE === 'apple' ? p.apple_product_id : p.google_product_id)).filter((s): s is string => !!s), [products]);
  useEffect(() => {
    if (connected && skus.length > 0) void fetchProducts({ skus, type: 'subs' }).catch(() => undefined);
  }, [connected, skus, fetchProducts]);

  async function buy(learner: Learner, plan: string, sku: string) {
    setError(undefined);
    setNotice(undefined);
    setBusy(`${learner.uuid}:${plan}`);
    try {
      const { data } = await request<{ data: { token: string; product_id: string } }>('POST', `/learners/${learner.uuid}/store/intent`, { plan, store: STORE }, token);
      const offer = subscriptions.find((s) => s.id === sku)?.subscriptionOffers?.find((o) => o.offerTokenAndroid)?.offerTokenAndroid;
      await requestPurchase({
        type: 'subs',
        request: {
          apple: { sku, appAccountToken: data.token },
          google: { skus: [sku], obfuscatedAccountId: data.token, subscriptionOffers: offer ? [{ sku, offerToken: offer }] : undefined },
        },
      });
    } catch (e) {
      setBusy(null);
      setError(messageOf(e));
    }
  }

  async function restore() {
    setError(undefined);
    setBusy('restore');
    try {
      const purchases = await getAvailablePurchases();
      let restored = 0;
      for (const p of purchases) {
        try {
          await verify(p);
          restored++;
        } catch {
          // A purchase made by another family on this device is skipped.
        }
      }
      setNotice(restored > 0 ? 'Purchases restored.' : 'No purchases to restore.');
      await load();
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(null);
    }
  }

  async function manage(sku: string | null) {
    if (STORE === 'apple') await Linking.openURL('https://apps.apple.com/account/subscriptions');
    else await deepLinkToSubscriptions({ skuAndroid: sku, packageNameAndroid: PACKAGE });
  }

  if (learners.length === 0) return null;

  return (
    <View style={styles.card}>
      <Text style={styles.cardTitle} accessibilityRole="header">Plans</Text>
      {error && <Notice tone="error">{error}</Notice>}
      {notice && <Notice tone="success">{notice}</Notice>}
      {learners.map((l) => {
        const b = plans[l.uuid];
        const shown = b?.plan.features.filter((f) => f.value !== false && f.value !== 0) ?? [];
        const storeOwned = b?.store?.managed_by;
        return (
          <View key={l.uuid} style={styles.row}>
            <Text style={styles.name}>{l.first_name} · {b ? b.plan.name : '…'}</Text>
            {b?.subscription?.status === 'cancelled' && b.subscription.period_end && (
              <Text style={styles.body}>Ends on {new Date(b.subscription.period_end).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long' })}.</Text>
            )}
            {shown.map((f) => <Text key={f.key} style={styles.body}>• {f.label}: {f.display}</Text>)}

            {b?.manage_on_web ? (
              <Text style={styles.note}>This plan is managed on the website.</Text>
            ) : storeOwned && storeOwned !== STORE ? (
              <Text style={styles.note}>This plan was bought on another kind of phone. Change it there.</Text>
            ) : (
              <View style={{ gap: 8, marginTop: 8 }}>
                {products.filter((p) => p.plan !== b?.plan.key || !storeOwned).map((p) => {
                  const sku = STORE === 'apple' ? p.apple_product_id : p.google_product_id;
                  const product = subscriptions.find((s) => s.id === sku);
                  if (!sku) return null;
                  const key = `${l.uuid}:${p.plan}`;
                  return (
                    <Pressable key={p.plan} accessibilityRole="button" accessibilityLabel={`${storeOwned ? 'Switch to' : 'Choose'} ${p.name} for ${l.first_name}${product ? `, ${product.displayPrice} a month` : ''}`}
                      disabled={!connected || !product || busy !== null} onPress={() => void buy(l, p.plan, sku)}
                      style={[styles.buy, (!connected || !product) && { opacity: 0.5 }]}>
                      <Text style={styles.buyText}>{busy === key ? 'Opening the store…' : `${storeOwned ? 'Switch to' : 'Choose'} ${p.name}`}</Text>
                      <Text style={styles.buyPrice}>{product ? `${product.displayPrice} / month` : connected ? 'Not available yet' : 'Connecting to the store…'}</Text>
                    </Pressable>
                  );
                })}
                {storeOwned === STORE && (
                  <Pressable accessibilityRole="button" onPress={() => void manage(STORE === 'google' ? products.find((p) => p.plan === b?.plan.key)?.google_product_id ?? null : null)} style={styles.link}>
                    <Text style={styles.linkText}>Manage or cancel in {STORE === 'apple' ? 'the App Store' : 'Google Play'}</Text>
                  </Pressable>
                )}
              </View>
            )}
          </View>
        );
      })}
      <Pressable accessibilityRole="button" disabled={busy !== null} onPress={() => void restore()} style={styles.link}>
        <Text style={styles.linkText}>{busy === 'restore' ? 'Restoring…' : 'Restore purchases'}</Text>
      </Pressable>
      <Text style={styles.note}>
        Payment is taken by {STORE === 'apple' ? 'Apple' : 'Google'} and renews monthly until cancelled in your {STORE === 'apple' ? 'App Store' : 'Google Play'} subscriptions. Refunds and receipts come from {STORE === 'apple' ? 'Apple' : 'Google'}.
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: '#FFFFFF', borderRadius: 24, borderWidth: 1, borderColor: '#E3E7EE', padding: 18, gap: 12 },
  cardTitle: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  row: { gap: 2, paddingVertical: 6, borderTopWidth: 1, borderTopColor: '#E3E7EE' },
  name: { fontFamily: fontFamily.headingBold, fontSize: 15, color: '#17202D' },
  body: { fontFamily: fontFamily.body, fontSize: 14, color: '#647084', lineHeight: 20 },
  note: { fontFamily: fontFamily.body, fontSize: 13, color: '#647084', lineHeight: 18 },
  buy: { borderRadius: 18, backgroundColor: '#FFC83D', paddingHorizontal: 16, paddingVertical: 12, minHeight: 52 },
  buyText: { fontFamily: fontFamily.heading, fontSize: 16, color: '#17202D' },
  buyPrice: { fontFamily: fontFamily.bodyBold, fontSize: 13, color: '#17202D' },
  link: { minHeight: 44, justifyContent: 'center' },
  linkText: { fontFamily: fontFamily.bodyBold, fontSize: 14, color: '#17202D', textDecorationLine: 'underline' },
});
