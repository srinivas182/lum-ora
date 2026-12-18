import { describe, expect, it } from 'vitest';
import { connectionIsSlow, lowDataEnabled } from './network';

describe('low-data mode', () => {
  it('turns on for 2G and 3G, data saver and expensive cellular', () => {
    expect(connectionIsSlow({ type: 'cellular', generation: '3g' })).toBe(true);
    expect(connectionIsSlow({ generation: 'slow-2g' })).toBe(true);
    expect(connectionIsSlow({ type: 'wifi', saveData: true })).toBe(true);
    expect(connectionIsSlow({ type: 'cellular', generation: '4g', isExpensive: true })).toBe(true);
  });

  it('stays off on Wi-Fi, 4G without a metered flag, and 5G', () => {
    expect(connectionIsSlow({ type: 'wifi', generation: '4g' })).toBe(false);
    expect(connectionIsSlow({ type: 'cellular', generation: '4g', isExpensive: false })).toBe(false);
    expect(connectionIsSlow({ type: 'cellular', generation: '5g', isExpensive: true })).toBe(false);
  });

  it('respects the manual setting', () => {
    expect(lowDataEnabled('on', { type: 'wifi' })).toBe(true);
    expect(lowDataEnabled('off', { generation: '2g' })).toBe(false);
    expect(lowDataEnabled('auto', { generation: '2g' })).toBe(true);
  });
});
