/**
 * Lumora brand constants. These never change between age worlds
 * (Khumo's handover, page 11): yellow, charcoal, Manrope + DM Sans, Lumi.
 */
export const brand = {
  yellow: '#F5C84B',
  yellowDeep: '#E0AE2C',
  charcoal: '#17202D',
  slate: '#24303F',
  canvas: '#F5F7FA',
  white: '#FFFFFF',
  muted: '#647084',
} as const;

export const fonts = {
  heading: 'Manrope',
  body: 'DM Sans',
} as const;

/** Topic mastery states used in every world (v1.1: mastery, not points). */
export const masteryLevels = ['not_started', 'practising', 'confident', 'mastered'] as const;
export type MasteryLevel = (typeof masteryLevels)[number];
