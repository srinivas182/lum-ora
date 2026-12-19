/**
 * Lumi's small, safe formatting (Sprint 6A), parsed once and rendered by both
 * the website and the app: paragraphs, "- " and "1. " lists, **bold**,
 * *italics*, `code`, fractions written 3/8 and powers written 2^3. No HTML is
 * ever produced from the text, so nothing in a reply can inject markup.
 */

export type Span =
  | { t: 'text'; v: string }
  | { t: 'b'; v: string }
  | { t: 'i'; v: string }
  | { t: 'code'; v: string }
  | { t: 'frac'; n: string; d: string }
  | { t: 'sup'; base: string; exp: string };

export type Block = { t: 'p'; spans: Span[] } | { t: 'ul' | 'ol'; items: Span[][] };

const INLINE = /\*\*([^*]+)\*\*|\*([^*\s][^*]*)\*|`([^`]+)`|(?<![\w/])(\d+)\/(\d+)(?![\w/])|(?<![\w^])(\d+|[a-zA-Z])\^(\d+)(?!\w)/g;

export function inline(text: string, maths = true): Span[] {
  const out: Span[] = [];
  let last = 0;
  for (const m of text.matchAll(INLINE)) {
    const at = m.index ?? 0;
    const isMaths = m[4] !== undefined || m[6] !== undefined;
    if (isMaths && !maths) continue;
    if (at > last) out.push({ t: 'text', v: text.slice(last, at) });
    if (m[1] !== undefined) out.push({ t: 'b', v: m[1] });
    else if (m[2] !== undefined) out.push({ t: 'i', v: m[2] });
    else if (m[3] !== undefined) out.push({ t: 'code', v: m[3] });
    else if (m[4] !== undefined) out.push({ t: 'frac', n: m[4], d: m[5]! });
    else out.push({ t: 'sup', base: m[6]!, exp: m[7]! });
    last = at + m[0].length;
  }
  if (last < text.length) out.push({ t: 'text', v: text.slice(last) });
  return out;
}

/** @param maths render fractions and powers (The Studio); other worlds keep them as typed. */
export function richText(text: string, maths = true): Block[] {
  const blocks: Block[] = [];
  let para: string[] = [];
  const flush = () => {
    if (para.length) blocks.push({ t: 'p', spans: inline(para.join(' '), maths) });
    para = [];
  };
  for (const raw of text.replace(/\r/g, '').split('\n')) {
    const line = raw.trim();
    const ul = /^[-•*]\s+(.*)$/.exec(line);
    const ol = /^\d+[.)]\s+(.*)$/.exec(line);
    if (!line) {
      flush();
    } else if (ul || ol) {
      flush();
      const kind = ul ? 'ul' : 'ol';
      const item = inline((ul ?? ol)![1]!, maths);
      const prev = blocks[blocks.length - 1];
      if (prev && prev.t === kind) prev.items.push(item);
      else blocks.push({ t: kind, items: [item] });
    } else {
      para.push(line);
    }
  }
  flush();
  return blocks;
}

/** Plain text for read-aloud: the formatting marks removed, fractions said as words. */
export function speakable(text: string): string {
  return text
    .replace(/\*\*([^*]+)\*\*/g, '$1')
    .replace(/\*([^*]+)\*/g, '$1')
    .replace(/`([^`]+)`/g, '$1')
    .replace(/(?<![\w/])(\d+)\/(\d+)(?![\w/])/g, '$1 over $2')
    .replace(/(\d+)\^(\d+)/g, '$1 to the power $2')
    .replace(/^\s*[-•*]\s+/gm, '');
}
