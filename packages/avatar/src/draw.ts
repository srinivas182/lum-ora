/**
 * Draws an avatar as a list of SVG path shapes in a 200 × 260 box.
 *
 * Every part is computed from the world's proportions (Little Builders have a
 * big head and short body; The Studio has teen proportions), so the same
 * choice gets the right variant in each world. The web renders the shapes
 * with <svg>, the app with react-native-svg — the shapes are identical.
 */
import { CLOTHING_COLOURS, HAIR_COLOURS, SKIN_TONES, type AvatarChoice, type AvatarWorld } from './model';

export const VIEW_BOX = '0 0 200 260';

export interface Shape {
  d: string;
  fill?: string;
  stroke?: string;
  strokeWidth?: number;
  opacity?: number;
}

interface Geometry {
  cx: number;
  /** Head centre and radius. */
  hy: number;
  r: number;
  /** Shoulder line, torso height and half-widths at the shoulders and waist. */
  sy: number;
  th: number;
  sw: number;
  ww: number;
  /** Leg length and half-width of each leg. */
  lh: number;
  lw: number;
  cheeks: boolean;
}

export const GEOMETRY: Record<AvatarWorld, Geometry> = {
  little: { cx: 100, hy: 78, r: 48, sy: 136, th: 60, sw: 34, ww: 31, lh: 40, lw: 13, cheeks: true },
  rising: { cx: 100, hy: 66, r: 40, sy: 118, th: 72, sw: 36, ww: 30, lh: 52, lw: 12, cheeks: false },
  future: { cx: 100, hy: 54, r: 34, sy: 100, th: 82, sw: 40, ww: 31, lh: 64, lw: 12, cheeks: false },
};

const n = (v: number) => Math.round(v * 10) / 10;

export function circle(x: number, y: number, r: number): string {
  return `M${n(x - r)} ${n(y)}a${n(r)} ${n(r)} 0 1 0 ${n(2 * r)} 0a${n(r)} ${n(r)} 0 1 0 ${n(-2 * r)} 0Z`;
}

export function ellipse(x: number, y: number, rx: number, ry: number): string {
  return `M${n(x - rx)} ${n(y)}a${n(rx)} ${n(ry)} 0 1 0 ${n(2 * rx)} 0a${n(rx)} ${n(ry)} 0 1 0 ${n(-2 * rx)} 0Z`;
}

export function rect(x: number, y: number, w: number, h: number, rad = 0): string {
  const k = Math.min(rad, w / 2, h / 2);
  if (k <= 0) return `M${n(x)} ${n(y)}h${n(w)}v${n(h)}h${n(-w)}Z`;
  return `M${n(x + k)} ${n(y)}h${n(w - 2 * k)}a${n(k)} ${n(k)} 0 0 1 ${n(k)} ${n(k)}v${n(h - 2 * k)}a${n(k)} ${n(k)} 0 0 1 ${n(-k)} ${n(k)}h${n(-(w - 2 * k))}a${n(k)} ${n(k)} 0 0 1 ${n(-k)} ${n(-k)}v${n(-(h - 2 * k))}a${n(k)} ${n(k)} 0 0 1 ${n(k)} ${n(-k)}Z`;
}

/** Darkens (negative) or lightens (positive) a #RRGGBB colour. */
export function shade(hex: string, amount: number): string {
  const v = parseInt(hex.slice(1), 16);
  const ch = (s: number) => {
    const c = (v >> s) & 255;
    const out = amount < 0 ? c * (1 + amount) : c + (255 - c) * amount;
    return Math.max(0, Math.min(255, Math.round(out)));
  };
  return `#${[16, 8, 0].map((s) => ch(s).toString(16).padStart(2, '0')).join('')}`;
}

/** The top of the head, down to a hairline `drop` radii above the eyes. */
function cap(g: Geometry, grow = 1.06, drop = 0.42, sideDrop = 0.15): string {
  const R = g.r * grow;
  const x1 = g.cx - R;
  const x2 = g.cx + R;
  const y = g.hy + g.r * sideDrop;
  return `M${n(x1)} ${n(y)}A${n(R)} ${n(R * 1.02)} 0 0 1 ${n(x2)} ${n(y)}Q${n(g.cx + g.r * 0.55)} ${n(g.hy - g.r * drop)} ${n(g.cx)} ${n(g.hy - g.r * (drop + 0.08))}Q${n(g.cx - g.r * 0.55)} ${n(g.hy - g.r * drop)} ${n(x1)} ${n(y)}Z`;
}

interface Layers {
  back: Shape[];
  body: Shape[];
  head: Shape[];
  front: Shape[];
  top: Shape[];
}

function hair(c: AvatarChoice, g: Geometry, L: Layers) {
  const col = HAIR_COLOURS[c.hairColour];
  const dark = shade(col, -0.35);
  const fabric = CLOTHING_COLOURS[c.fabricColour];
  const { cx, hy, r } = g;

  switch (c.hair) {
    case 'afro':
      L.back.push({ d: circle(cx, hy - r * 0.18, r * 1.38), fill: col });
      L.front.push({ d: cap(g, 1.08, 0.5, 0), fill: col });
      break;
    case 'puffs':
      L.back.push({ d: circle(cx - r * 0.92, hy - r * 0.78, r * 0.52), fill: col }, { d: circle(cx + r * 0.92, hy - r * 0.78, r * 0.52), fill: col });
      L.front.push({ d: cap(g, 1.05, 0.48), fill: col });
      break;
    case 'bantu-knots':
      L.front.push({ d: cap(g, 1.04, 0.5), fill: col });
      for (const [dx, dy] of [[-0.78, -0.62], [-0.3, -1.0], [0.3, -1.0], [0.78, -0.62], [0, -0.55]] as const) {
        L.front.push({ d: circle(cx + r * dx, hy + r * dy, r * 0.24), fill: col }, { d: circle(cx + r * dx - r * 0.05, hy + r * dy - r * 0.05, r * 0.09), fill: shade(col, 0.18) });
      }
      break;
    case 'cornrows':
      L.front.push({ d: cap(g, 1.05, 0.62), fill: col });
      for (let i = -3; i <= 3; i++) {
        const x = cx + i * r * 0.24;
        const x0 = cx + i * r * 0.2;
        L.front.push({ d: `M${n(x0)} ${n(hy - r * 0.6)}Q${n(cx + i * r * 0.17)} ${n(hy - r * 0.9)} ${n(cx + i * r * 0.07)} ${n(hy - r * 1.02)}`, stroke: dark, strokeWidth: n(r * 0.05) });
      }
      break;
    case 'braids':
    case 'locs':
    case 'twists': {
      const len = c.hair === 'twists' ? 0.75 : c.hair === 'locs' ? 1.9 : 2.1;
      const w = r * (c.hair === 'locs' ? 0.2 : 0.16);
      L.front.push({ d: cap(g, 1.06, 0.5), fill: col });
      for (const side of [-1, 1]) {
        for (let k = 0; k < 4; k++) {
          const x = cx + side * (r * 0.78 + k * w * 0.9) - w / 2;
          const y0 = hy - r * (0.25 + k * 0.12);
          const h = r * len - k * r * 0.12;
          L.back.push({ d: rect(x, y0, w, h, w / 2), fill: k % 2 ? dark : col });
          if (c.hair === 'braids') {
            for (let s = 1; s < 6; s++) L.back.push({ d: `M${n(x)} ${n(y0 + (h * s) / 6)}h${n(w)}`, stroke: shade(col, -0.5), strokeWidth: 1, opacity: 0.6 });
          }
        }
      }
      break;
    }
    case 'plaits':
      L.front.push({ d: cap(g, 1.05, 0.45), fill: col });
      for (const side of [-1, 1]) {
        const x = cx + side * r * 0.98;
        for (let s = 0; s < 5; s++) L.back.push({ d: ellipse(x, hy + r * (0.15 + s * 0.3), r * 0.17, r * 0.19), fill: s % 2 ? dark : col });
        L.back.push({ d: circle(x, hy + r * 1.68, r * 0.09), fill: CLOTHING_COLOURS[c.fabricColour] });
      }
      break;
    case 'ponytail':
      L.back.push({ d: ellipse(cx + r * 0.95, hy + r * 0.2, r * 0.32, r * 0.85), fill: col });
      L.front.push({ d: cap(g, 1.05, 0.38), fill: col }, { d: circle(cx + r * 0.78, hy - r * 0.55, r * 0.12), fill: CLOTHING_COLOURS[c.fabricColour] });
      break;
    case 'curly-top':
      L.front.push({ d: cap(g, 1.0, 0.45, 0.05), fill: shade(col, -0.1) });
      for (const [dx, dy, s] of [[-0.62, -0.75, 0.32], [-0.2, -1.0, 0.36], [0.25, -1.0, 0.36], [0.65, -0.75, 0.32], [0, -0.7, 0.3]] as const) {
        L.front.push({ d: circle(cx + r * dx, hy + r * dy, r * s), fill: col });
      }
      break;
    case 'fade':
      L.front.push({ d: cap(g, 1.02, 0.55, 0.0), fill: shade(col, 0.12), opacity: 0.75 }, { d: cap(g, 1.0, 0.6, -0.35), fill: col });
      break;
    case 'buzz':
      L.front.push({ d: cap(g, 1.01, 0.55, 0.0), fill: col, opacity: 0.7 });
      break;
    case 'short-crop':
      L.front.push({ d: cap(g, 1.05, 0.3, 0.05), fill: col });
      break;
    case 'doek':
      L.front.push(
        { d: `M${n(cx - r * 1.08)} ${n(hy - r * 0.15)}Q${n(cx - r * 1.25)} ${n(hy - r * 1.55)} ${n(cx)} ${n(hy - r * 1.45)}Q${n(cx + r * 1.25)} ${n(hy - r * 1.55)} ${n(cx + r * 1.08)} ${n(hy - r * 0.15)}Q${n(cx)} ${n(hy - r * 0.55)} ${n(cx - r * 1.08)} ${n(hy - r * 0.15)}Z`, fill: fabric },
        { d: `M${n(cx - r * 0.75)} ${n(hy - r * 0.62)}Q${n(cx)} ${n(hy - r * 1.05)} ${n(cx + r * 0.75)} ${n(hy - r * 0.62)}`, stroke: shade(fabric, -0.25), strokeWidth: n(r * 0.06) },
        { d: ellipse(cx + r * 0.35, hy - r * 1.42, r * 0.42, r * 0.26), fill: shade(fabric, -0.12) },
        { d: ellipse(cx - r * 0.25, hy - r * 1.48, r * 0.36, r * 0.22), fill: fabric },
      );
      break;
    case 'beanie':
      L.front.push(
        { d: cap(g, 1.1, 0.5, -0.15), fill: fabric },
        { d: rect(cx - r * 1.1, hy - r * 0.48, r * 2.2, r * 0.32, r * 0.14), fill: shade(fabric, -0.2) },
        { d: circle(cx, hy - r * 1.18, r * 0.2), fill: shade(fabric, 0.3) },
      );
      break;
    case 'hijab':
      L.back.push({ d: `M${n(cx - r * 1.2)} ${n(hy)}A${n(r * 1.2)} ${n(r * 1.25)} 0 0 1 ${n(cx + r * 1.2)} ${n(hy)}L${n(cx + r * 1.15)} ${n(hy + r * 1.5)}Q${n(cx)} ${n(hy + r * 2.0)} ${n(cx - r * 1.15)} ${n(hy + r * 1.5)}Z`, fill: fabric });
      L.front.push({ d: `M${n(cx - r * 1.02)} ${n(hy + r * 0.25)}A${n(r * 1.02)} ${n(r * 1.04)} 0 0 1 ${n(cx + r * 1.02)} ${n(hy + r * 0.25)}Q${n(cx + r * 0.85)} ${n(hy - r * 0.55)} ${n(cx)} ${n(hy - r * 0.62)}Q${n(cx - r * 0.85)} ${n(hy - r * 0.55)} ${n(cx - r * 1.02)} ${n(hy + r * 0.25)}Z`, fill: fabric });
      L.front.push({ d: `M${n(cx - r * 0.98)} ${n(hy + r * 0.3)}Q${n(cx - r * 1.05)} ${n(hy + r * 0.95)} ${n(cx - r * 0.55)} ${n(hy + r * 1.18)}`, stroke: shade(fabric, -0.2), strokeWidth: n(r * 0.05) });
      break;
    default:
      L.front.push({ d: cap(g), fill: col });
  }
}

function head(c: AvatarChoice, g: Geometry, L: Layers) {
  const skin = SKIN_TONES[c.skin] ?? SKIN_TONES[6];
  const { cx, hy, r } = g;
  const covered = c.hair === 'hijab';

  // Neck and ears.
  L.body.push({ d: rect(cx - r * 0.22, hy + r * 0.7, r * 0.44, g.sy - (hy + r * 0.7) + 6, r * 0.1), fill: shade(skin, -0.12) });
  if (!covered) {
    L.head.push({ d: circle(cx - r * 0.98, hy + r * 0.1, r * 0.17), fill: shade(skin, -0.06) }, { d: circle(cx + r * 0.98, hy + r * 0.1, r * 0.17), fill: shade(skin, -0.06) });
  }

  const face =
    c.face === 'face-oval' ? ellipse(cx, hy + r * 0.04, r * 0.92, r * 1.04) : c.face === 'face-square' ? rect(cx - r * 0.97, hy - r * 0.95, r * 1.94, r * 1.95, r * 0.55) : circle(cx, hy, r);
  L.head.push({ d: face, fill: skin });

  // Eyes, brows, mouth.
  const ey = hy + r * 0.1;
  const ex = r * 0.38;
  const ink = '#1E1A1A';
  for (const side of [-1, 1]) {
    const x = cx + side * ex;
    if (c.eyes === 'eyes-smile') {
      L.head.push({ d: `M${n(x - r * 0.13)} ${n(ey + r * 0.03)}Q${n(x)} ${n(ey - r * 0.13)} ${n(x + r * 0.13)} ${n(ey + r * 0.03)}`, stroke: ink, strokeWidth: n(r * 0.06) });
    } else if (c.eyes === 'eyes-calm') {
      L.head.push({ d: ellipse(x, ey, r * 0.11, r * 0.08), fill: ink }, { d: `M${n(x - r * 0.14)} ${n(ey - r * 0.04)}h${n(r * 0.28)}`, stroke: skin, strokeWidth: n(r * 0.07) });
    } else {
      const big = c.eyes === 'eyes-sparkle' ? 0.14 : 0.11;
      L.head.push({ d: ellipse(x, ey, r * big, r * (big + 0.02)), fill: ink }, { d: circle(x + r * 0.04, ey - r * 0.05, r * 0.04), fill: '#FFFFFF' });
      if (c.eyes === 'eyes-sparkle') L.head.push({ d: circle(x - r * 0.04, ey + r * 0.05, r * 0.02), fill: '#FFFFFF' });
    }
    L.head.push({ d: `M${n(x - r * 0.15)} ${n(ey - r * 0.24)}Q${n(x)} ${n(ey - r * 0.32)} ${n(x + r * 0.15)} ${n(ey - r * 0.24)}`, stroke: shade(HAIR_COLOURS[c.hairColour], -0.2), strokeWidth: n(r * 0.05), opacity: 0.85 });
  }
  if (g.cheeks) {
    L.head.push({ d: circle(cx - r * 0.56, ey + r * 0.3, r * 0.14), fill: '#FF7A7A', opacity: 0.28 }, { d: circle(cx + r * 0.56, ey + r * 0.3, r * 0.14), fill: '#FF7A7A', opacity: 0.28 });
  }
  L.head.push({ d: `M${n(cx - r * 0.2)} ${n(hy + r * 0.46)}Q${n(cx)} ${n(hy + r * 0.64)} ${n(cx + r * 0.2)} ${n(hy + r * 0.46)}`, stroke: shade(skin, -0.55), strokeWidth: n(r * 0.06) });
  L.head.push({ d: `M${n(cx)} ${n(hy + r * 0.2)}q${n(-r * 0.05)} ${n(r * 0.12)} 0 ${n(r * 0.14)}`, stroke: shade(skin, -0.25), strokeWidth: n(r * 0.04) });
}

/** Torso outline from shoulders to waist. */
function torso(g: Geometry, extra = 0, length = 1): string {
  const { cx, sy, th, sw, ww } = g;
  const h = th * length;
  return `M${n(cx - sw - extra)} ${n(sy + 8)}Q${n(cx - sw - extra)} ${n(sy)} ${n(cx - sw + 10)} ${n(sy)}H${n(cx + sw - 10)}Q${n(cx + sw + extra)} ${n(sy)} ${n(cx + sw + extra)} ${n(sy + 8)}L${n(cx + ww + extra)} ${n(sy + h)}H${n(cx - ww - extra)}Z`;
}

function body(c: AvatarChoice, g: Geometry, L: Layers) {
  const skin = SKIN_TONES[c.skin] ?? SKIN_TONES[6];
  const top = CLOTHING_COLOURS[c.topColour];
  const bottom = CLOTHING_COLOURS[c.bottomColour];
  const shoe = CLOTHING_COLOURS[c.shoesColour];
  const { cx, sy, th, sw, ww, lh, lw } = g;
  const waist = sy + th;
  const feet = waist + lh;

  // Legs and bottoms.
  const legX = [cx - ww * 0.48, cx + ww * 0.48];
  for (const x of legX) L.body.push({ d: rect(x - lw, waist - 4, lw * 2, lh + 2, lw * 0.6), fill: skin });
  if (c.bottom === 'trousers' || c.bottom === 'track-pants') {
    for (const x of legX) L.body.push({ d: rect(x - lw - 2, waist - 6, lw * 2 + 4, lh - 2, 5), fill: bottom });
    L.body.push({ d: rect(cx - ww, waist - 8, ww * 2, 14, 4), fill: bottom });
    if (c.bottom === 'track-pants') for (const x of legX) L.body.push({ d: rect(x + lw - 2, waist - 4, 2.5, lh - 6), fill: '#FFFFFF', opacity: 0.85 });
  } else if (c.bottom === 'shorts') {
    for (const x of legX) L.body.push({ d: rect(x - lw - 3, waist - 6, lw * 2 + 6, lh * 0.45, 5), fill: bottom });
    L.body.push({ d: rect(cx - ww - 1, waist - 8, ww * 2 + 2, 14, 4), fill: bottom });
  } else {
    L.body.push({ d: `M${n(cx - ww)} ${n(waist - 8)}H${n(cx + ww)}L${n(cx + ww + lh * 0.3)} ${n(waist + lh * 0.55)}H${n(cx - ww - lh * 0.3)}Z`, fill: bottom });
  }

  // Shoes.
  for (const x of legX) {
    const w = c.shoes === 'boots' ? lw * 1.35 : lw * 1.25;
    if (c.shoes === 'boots') L.body.push({ d: rect(x - lw - 1, feet - lh * 0.3, lw * 2 + 2, lh * 0.3, 4), fill: shade(shoe, -0.1) });
    L.body.push({ d: rect(x - w, feet - 6, w * 2 + 4, 10, 5), fill: c.shoes === 'school-shoes' ? '#1D1D22' : shoe });
    if (c.shoes === 'sneakers') L.body.push({ d: rect(x - w, feet + 1, w * 2 + 4, 3, 1.5), fill: '#FFFFFF' });
    if (c.shoes === 'sandals') L.body.push({ d: `M${n(x - lw)} ${n(feet - 8)}l${n(lw)} 5l${n(lw)} -5`, stroke: shade(shoe, -0.3), strokeWidth: 2.5 });
  }

  // Arms (behind the torso), sleeves and hands.
  const sleeveLong = ['hoodie', 'school-jersey', 'lab-coat', 'chef-jacket', 'star-jersey'].includes(c.top);
  const sleeveless = c.top === 'sports-vest' || c.top === 'pinafore';
  const armLen = th * 0.95;
  const armColour = c.top === 'school-shirt' || c.top === 'pinafore' ? CLOTHING_COLOURS.white : c.top === 'lab-coat' || c.top === 'chef-jacket' ? '#FBFBF8' : top;
  for (const side of [-1, 1]) {
    const raised = c.pose === 'cheer' || (c.pose === 'wave' && side < 0);
    if (raised) {
      // Arm up beside the head; sleeve at the shoulder end.
      const x = cx + side * (sw + 4) - (side < 0 ? 14 : 0);
      L.body.push({ d: rect(x, sy + 8 - armLen, 14, armLen, 7), fill: skin });
      if (!sleeveless) L.body.push({ d: rect(x - 1, sleeveLong ? sy + 12 - armLen : sy + 10 - armLen * 0.38, 16, sleeveLong ? armLen - 6 : armLen * 0.38, 7), fill: armColour });
      L.body.push({ d: circle(x + 7, sy + 4 - armLen, 8), fill: skin });
      continue;
    }
    const x = cx + side * (sw - 5) - (side < 0 ? 14 : 0);
    L.body.push({ d: rect(x, sy + 4, 14, armLen, 7), fill: skin });
    if (!sleeveless) L.body.push({ d: rect(x - 1, sy + 2, 16, sleeveLong ? armLen - 6 : armLen * 0.38, 7), fill: armColour });
    L.body.push({ d: circle(x + 7, sy + armLen + 4, 8), fill: skin });
  }

  // Tops.
  switch (c.top) {
    case 'hoodie':
      L.back.push({ d: ellipse(cx, sy + 2, sw * 0.7, 14), fill: shade(top, -0.15) });
      L.body.push({ d: torso(g, 2), fill: top }, { d: rect(cx - ww * 0.6, waist - th * 0.38, ww * 1.2, th * 0.26, 6), fill: shade(top, -0.12) });
      L.body.push({ d: `M${n(cx - 6)} ${n(sy + 4)}v${n(th * 0.32)}M${n(cx + 6)} ${n(sy + 4)}v${n(th * 0.32)}`, stroke: '#FFFFFF', strokeWidth: 2 });
      break;
    case 'school-shirt':
      L.body.push({ d: torso(g), fill: CLOTHING_COLOURS.white });
      L.body.push({ d: `M${n(cx - 12)} ${n(sy)}L${n(cx)} ${n(sy + 10)}L${n(cx + 12)} ${n(sy)}`, stroke: '#D8D8D0', strokeWidth: 3 });
      L.body.push({ d: `M${n(cx - 4)} ${n(sy + 9)}h8l3 ${n(th * 0.55)}-7 8-7-8Z`, fill: top });
      break;
    case 'school-jersey':
      L.body.push({ d: torso(g, 1), fill: top });
      L.body.push({ d: `M${n(cx - 14)} ${n(sy)}L${n(cx)} ${n(sy + th * 0.35)}L${n(cx + 14)} ${n(sy)}Z`, fill: CLOTHING_COLOURS.white });
      L.body.push({ d: `M${n(cx - 14)} ${n(sy)}L${n(cx)} ${n(sy + th * 0.35)}L${n(cx + 14)} ${n(sy)}`, stroke: shade(top, -0.3), strokeWidth: 3 });
      L.body.push({ d: rect(cx - ww - 1, waist - 7, ww * 2 + 2, 7, 3), fill: shade(top, -0.2) });
      break;
    case 'pinafore':
      L.body.push({ d: torso(g), fill: CLOTHING_COLOURS.white });
      L.body.push({ d: `M${n(cx - sw * 0.55)} ${n(sy + 6)}H${n(cx + sw * 0.55)}L${n(cx + ww + 8)} ${n(waist + lh * 0.4)}H${n(cx - ww - 8)}Z`, fill: top });
      L.body.push({ d: rect(cx - ww, waist - th * 0.2, ww * 2, 6, 2), fill: shade(top, -0.25) });
      break;
    case 'sports-vest':
      L.body.push({ d: torso(g, -4), fill: top }, { d: rect(cx - 10, sy + 14, 20, 16, 4), fill: '#FFFFFF', opacity: 0.85 });
      break;
    case 'lab-coat':
      L.body.push({ d: torso(g, 3, 1.35), fill: '#FBFBF8' }, { d: `M${n(cx)} ${n(sy + 6)}V${n(sy + th * 1.35)}`, stroke: '#C9CCD2', strokeWidth: 2 });
      L.body.push({ d: `M${n(cx - 12)} ${n(sy)}L${n(cx)} ${n(sy + 20)}L${n(cx + 12)} ${n(sy)}Z`, fill: top });
      L.body.push({ d: rect(cx + 8, sy + 22, 12, 9, 2), fill: '#E3E7EE' }, { d: `M${n(cx + 11)} ${n(sy + 20)}v8`, stroke: '#2E5AAC', strokeWidth: 2 });
      break;
    case 'chef-jacket':
      L.body.push({ d: torso(g, 2), fill: '#FBFBF8' });
      for (const dy of [0.25, 0.5, 0.75]) for (const dx of [-7, 7]) L.body.push({ d: circle(cx + dx, sy + th * dy, 2.4), fill: '#8A94A6' });
      break;
    case 'hi-vis':
      L.body.push({ d: torso(g), fill: top }, { d: torso(g, 1), fill: '#D8F23A', opacity: 0.95 });
      L.body.push({ d: rect(cx - ww - 1, sy + th * 0.55, ww * 2 + 2, 6), fill: '#E9ECEF' }, { d: rect(cx - ww - 1, sy + th * 0.75, ww * 2 + 2, 6), fill: '#E9ECEF' });
      L.body.push({ d: rect(cx - 8, sy, 16, th, 0), fill: top, opacity: 0.9 });
      break;
    case 'star-jersey':
      L.body.push({ d: torso(g, 1), fill: top });
      L.body.push({ d: star(cx, sy + th * 0.45, th * 0.18), fill: CLOTHING_COLOURS.yellow });
      break;
    default: // tshirt
      L.body.push({ d: torso(g), fill: top }, { d: `M${n(cx - 11)} ${n(sy)}Q${n(cx)} ${n(sy + 12)} ${n(cx + 11)} ${n(sy)}`, stroke: shade(top, -0.25), strokeWidth: 3 });
  }
}

function star(x: number, y: number, R: number): string {
  const pts: string[] = [];
  for (let i = 0; i < 10; i++) {
    const a = -Math.PI / 2 + (i * Math.PI) / 5;
    const rr = i % 2 === 0 ? R : R * 0.45;
    pts.push(`${n(x + Math.cos(a) * rr)} ${n(y + Math.sin(a) * rr)}`);
  }
  return `M${pts.join('L')}Z`;
}

function extras(c: AvatarChoice, g: Geometry, L: Layers) {
  const { cx, hy, r, sy, th, sw } = g;
  const top = CLOTHING_COLOURS[c.topColour];
  const fabric = CLOTHING_COLOURS[c.fabricColour];

  switch (c.accessory) {
    case 'backpack':
      L.back.push({ d: rect(cx - sw - 6, sy + 6, (sw + 6) * 2, th * 0.8, 12), fill: shade(fabric, -0.1) });
      L.body.push({ d: `M${n(cx - sw * 0.55)} ${n(sy + 1)}V${n(sy + th * 0.75)}M${n(cx + sw * 0.55)} ${n(sy + 1)}V${n(sy + th * 0.75)}`, stroke: shade(fabric, -0.3), strokeWidth: 5 });
      break;
    case 'headphones':
      L.top.push({ d: `M${n(cx - r * 1.02)} ${n(hy + r * 0.05)}A${n(r * 1.05)} ${n(r * 1.12)} 0 0 1 ${n(cx + r * 1.02)} ${n(hy + r * 0.05)}`, stroke: '#2B3442', strokeWidth: n(r * 0.12) });
      L.top.push({ d: rect(cx - r * 1.18, hy - r * 0.12, r * 0.32, r * 0.5, r * 0.12), fill: fabric }, { d: rect(cx + r * 0.86, hy - r * 0.12, r * 0.32, r * 0.5, r * 0.12), fill: fabric });
      break;
    case 'scarf':
      L.body.push({ d: rect(cx - r * 0.55, sy - 6, r * 1.1, 13, 6), fill: fabric }, { d: rect(cx + r * 0.15, sy + 2, 11, th * 0.45, 4), fill: shade(fabric, -0.12) });
      break;
  }

  switch (c.glasses) {
    case 'round-frames':
    case 'square-frames':
    case 'sunnies': {
      const ey = hy + r * 0.1;
      const s = r * 0.24;
      const lens = (x: number) => (c.glasses === 'round-frames' ? circle(x, ey, s) : rect(x - s, ey - s * 0.8, s * 2, s * 1.6, s * 0.35));
      for (const x of [cx - r * 0.38, cx + r * 0.38]) {
        L.top.push(c.glasses === 'sunnies' ? { d: lens(x), fill: '#1B2330', opacity: 0.92 } : { d: lens(x), stroke: '#2B3442', strokeWidth: n(r * 0.05) });
      }
      L.top.push({ d: `M${n(cx - r * 0.14)} ${n(ey)}h${n(r * 0.28)}`, stroke: '#2B3442', strokeWidth: n(r * 0.05) });
      break;
    }
  }

  switch (c.headwear) {
    case 'cap':
      L.top.push({ d: cap(g, 1.08, 0.55, -0.3), fill: top }, { d: ellipse(cx + r * 0.45, hy - r * 0.42, r * 0.85, r * 0.16), fill: shade(top, -0.2) });
      break;
    case 'bucket-hat':
      L.top.push({ d: cap(g, 1.0, 0.55, -0.45), fill: fabric }, { d: ellipse(cx, hy - r * 0.5, r * 1.32, r * 0.22), fill: shade(fabric, -0.15) });
      break;
    case 'hard-hat':
      L.top.push({ d: cap(g, 1.06, 0.55, -0.4), fill: '#F5C84B' }, { d: rect(cx - r * 1.25, hy - r * 0.55, r * 2.5, r * 0.2, r * 0.1), fill: '#E0B23A' }, { d: rect(cx - r * 0.1, hy - r * 1.12, r * 0.2, r * 0.6, r * 0.08), fill: '#E0B23A' });
      break;
    case 'chef-hat':
      L.top.push({ d: rect(cx - r * 0.75, hy - r * 1.05, r * 1.5, r * 0.55, r * 0.1), fill: '#FBFBF8' });
      for (const dx of [-0.5, 0, 0.5]) L.top.push({ d: circle(cx + r * dx, hy - r * 1.25, r * 0.42), fill: '#FBFBF8' });
      L.top.push({ d: `M${n(cx - r * 0.75)} ${n(hy - r * 0.62)}h${n(r * 1.5)}`, stroke: '#D7DAE0', strokeWidth: 2 });
      break;
    case 'grad-cap':
      L.top.push({ d: cap(g, 1.0, 0.55, -0.5), fill: '#202833' }, { d: `M${n(cx - r * 1.2)} ${n(hy - r * 0.95)}L${n(cx)} ${n(hy - r * 1.3)}L${n(cx + r * 1.2)} ${n(hy - r * 0.95)}L${n(cx)} ${n(hy - r * 0.62)}Z`, fill: '#202833' });
      L.top.push({ d: `M${n(cx)} ${n(hy - r * 0.95)}L${n(cx + r * 0.95)} ${n(hy - r * 0.8)}V${n(hy - r * 0.35)}`, stroke: '#F5C84B', strokeWidth: 2 });
      break;
    case 'crown':
      L.top.push({ d: `M${n(cx - r * 0.7)} ${n(hy - r * 0.75)}L${n(cx - r * 0.75)} ${n(hy - r * 1.35)}L${n(cx - r * 0.35)} ${n(hy - r * 1.05)}L${n(cx)} ${n(hy - r * 1.45)}L${n(cx + r * 0.35)} ${n(hy - r * 1.05)}L${n(cx + r * 0.75)} ${n(hy - r * 1.35)}L${n(cx + r * 0.7)} ${n(hy - r * 0.75)}Z`, fill: '#F5C84B' });
      L.top.push({ d: circle(cx, hy - r * 0.98, r * 0.1), fill: CLOTHING_COLOURS.coral });
      break;
  }

  // Held item in the right hand.
  const hx = cx + sw + (c.pose === 'cheer' ? 13 : 9);
  const hyHand = c.pose === 'cheer' ? sy - th * 0.95 + 4 : sy + th * 0.95 + 4;
  switch (c.held) {
    case 'book':
      L.top.push({ d: rect(hx - 4, hyHand - 16, 22, 28, 3), fill: CLOTHING_COLOURS.navy }, { d: rect(hx - 1, hyHand - 13, 16, 22, 2), fill: '#FFFFFF', opacity: 0.25 });
      break;
    case 'ball':
      L.top.push({ d: circle(hx + 8, hyHand + 6, 13), fill: '#FFFFFF', stroke: '#202833', strokeWidth: 1.5 }, { d: star(hx + 8, hyHand + 6, 6), fill: '#202833' });
      break;
    case 'tablet':
      L.top.push({ d: rect(hx - 4, hyHand - 18, 22, 30, 4), fill: '#202833' }, { d: rect(hx - 1, hyHand - 15, 16, 22, 2), fill: '#7CC8FF' });
      break;
    case 'paintbrush':
      L.top.push({ d: `M${n(hx + 2)} ${n(hyHand + 6)}L${n(hx + 18)} ${n(hyHand - 22)}`, stroke: '#8D5534', strokeWidth: 4 }, { d: ellipse(hx + 19, hyHand - 25, 4, 7), fill: CLOTHING_COLOURS.purple });
      break;
    case 'microscope':
      L.top.push({ d: rect(hx - 6, hyHand + 6, 26, 6, 2), fill: '#3A4352' }, { d: rect(hx + 4, hyHand - 22, 7, 28, 3), fill: '#5B6575' }, { d: rect(hx - 2, hyHand - 4, 16, 5, 2), fill: '#3A4352' });
      break;
    case 'laptop':
      L.top.push({ d: rect(hx - 10, hyHand - 20, 30, 20, 3), fill: '#3A4352' }, { d: rect(hx - 7, hyHand - 17, 24, 14, 2), fill: '#7CC8FF' }, { d: rect(hx - 14, hyHand, 38, 5, 2), fill: '#5B6575' });
      break;
    case 'trophy':
      L.top.push({ d: `M${n(hx - 4)} ${n(hyHand - 18)}h22v8a11 11 0 0 1 -22 0Z`, fill: '#F5C84B' }, { d: rect(hx + 3, hyHand + 1, 8, 8, 1), fill: '#E0B23A' }, { d: rect(hx - 1, hyHand + 8, 16, 5, 2), fill: '#8D5534' });
      break;
  }
}

/** A square view box around the head and shoulders, for badges and option tiles. */
export function portraitViewBox(world: AvatarWorld): string {
  const g = GEOMETRY[world];
  const s = g.r * 3.3;
  return `${n(g.cx - s / 2)} ${n(g.hy - g.r * 1.75)} ${n(s)} ${n(s)}`;
}

/** All the shapes for a choice in a world, back to front. */
export function draw(choice: AvatarChoice, world: AvatarWorld): Shape[] {
  const g = GEOMETRY[world];
  const L: Layers = { back: [], body: [], head: [], front: [], top: [] };
  hair(choice, g, L);
  body(choice, g, L);
  head(choice, g, L);
  extras(choice, g, L);
  return [...L.back, ...L.body, ...L.head, ...L.front, ...L.top];
}

/** A standalone SVG document (for receipts, e-mail, PDFs and tests). */
export function toSvg(choice: AvatarChoice, world: AvatarWorld, size = 200): string {
  const shapes = draw(choice, world)
    .map((s) => {
      const attrs = [`d="${s.d}"`, `fill="${s.fill ?? 'none'}"`];
      if (s.stroke) attrs.push(`stroke="${s.stroke}"`, `stroke-width="${s.strokeWidth ?? 1}"`, 'stroke-linecap="round"', 'stroke-linejoin="round"');
      if (s.opacity !== undefined) attrs.push(`opacity="${s.opacity}"`);
      return `<path ${attrs.join(' ')}/>`;
    })
    .join('');
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${VIEW_BOX}" width="${size}" height="${Math.round((size * 260) / 200)}">${shapes}</svg>`;
}
