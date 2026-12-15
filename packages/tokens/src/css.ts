import { brand, fonts } from './brand';
import { worlds, type WorldKey } from './worlds';

/** CSS custom properties for one world, for web portals and the web learner app. */
export function worldCssVariables(key: WorldKey): Record<string, string> {
  const w = worlds[key];
  const vars: Record<string, string> = {
    '--lm-font-heading': `${fonts.heading}, system-ui, sans-serif`,
    '--lm-font-body': `'${fonts.body}', system-ui, sans-serif`,
    '--lm-brand-yellow': brand.yellow,
    '--lm-brand-charcoal': brand.charcoal,
    '--lm-radius-sm': `${w.radius.sm}px`,
    '--lm-radius-md': `${w.radius.md}px`,
    '--lm-radius-lg': `${w.radius.lg}px`,
    '--lm-touch': `${w.touchTarget}px`,
    '--lm-type-scale': String(w.typeScale),
  };
  for (const [name, value] of Object.entries(w.colors)) {
    vars[`--lm-${name.replace(/[A-Z]/g, (c) => `-${c.toLowerCase()}`)}`] = value;
  }
  return vars;
}

/** A complete stylesheet with one `[data-world=...]` block per world. */
export function worldsStylesheet(): string {
  return (Object.keys(worlds) as WorldKey[])
    .map((key) => {
      const body = Object.entries(worldCssVariables(key))
        .map(([k, v]) => `  ${k}: ${v};`)
        .join('\n');
      return `[data-world="${key}"] {\n${body}\n}`;
    })
    .join('\n\n');
}
