import { describe, expect, it } from 'vitest';
import { inline, richText, speakable } from './rich-text';

describe('richText', () => {
  it('parses paragraphs, lists and inline marks', () => {
    const blocks = richText('**Fractions** are *equal* parts.\n\n- one half\n- 3/8 of a pizza\n1. first\n2. then 2^3');
    expect(blocks[0]).toEqual({ t: 'p', spans: [{ t: 'b', v: 'Fractions' }, { t: 'text', v: ' are ' }, { t: 'i', v: 'equal' }, { t: 'text', v: ' parts.' }] });
    expect(blocks[1]).toMatchObject({ t: 'ul', items: [[{ t: 'text', v: 'one half' }], [{ t: 'frac', n: '3', d: '8' }, { t: 'text', v: ' of a pizza' }]] });
    expect(blocks[2]).toMatchObject({ t: 'ol' });
    expect((blocks[2] as { items: unknown[][] }).items[1]).toContainEqual({ t: 'sup', base: '2', exp: '3' });
  });
  it('leaves dates, URLs and maths alone when maths is off', () => {
    expect(inline('on 12/05/2027')).toEqual([{ t: 'text', v: 'on 12/05/2027' }]);
    expect(inline('3/8 and 2^3', false)).toEqual([{ t: 'text', v: '3/8 and 2^3' }]);
  });
  it('never turns text into markup', () => {
    const blocks = richText('<script>alert(1)</script> **<b>x</b>**');
    expect(JSON.stringify(blocks)).toContain('<script>');
    expect(blocks[0]!.t).toBe('p');
  });
  it('reads nicely aloud', () => {
    expect(speakable('**Add** 3/8 and 2/8\n- then 2^3')).toBe('Add 3 over 8 and 2 over 8\nthen 2 to the power 3');
  });
});
