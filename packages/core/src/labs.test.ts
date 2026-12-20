import { describe, expect, it } from 'vitest';
import fixtures from './labs.fixtures.json';
import { checkLab, runLab, validTrial, type LabDesign, type LabModel, type LabScene, type LabTest } from './labs';

describe('lab models (shared fixtures with the server)', () => {
  for (const f of fixtures.runs as unknown as { model: LabModel; inputs: Record<string, number>; expected: Record<string, number> }[]) {
    it(`${f.model} ${JSON.stringify(f.inputs)}`, () => expect(runLab(f.model, f.inputs)).toEqual(f.expected));
  }
  for (const f of fixtures.checks as unknown as { name: string; scene: LabScene; design: LabDesign; tests: LabTest[]; expected: unknown }[]) {
    it(f.name, () => expect(checkLab(f.scene, f.design, f.tests)).toEqual(f.expected));
  }
  it('keeps trials on the lab’s steps and ranges', () => {
    const scene: LabScene = { model: 'shadow', variables: [{ key: 'angle', min: 10, max: 80, step: 5, unit: '°', start: 40 }] };
    expect(validTrial(scene, { inputs: { angle: 45 } })).toBe(true);
    expect(validTrial(scene, { inputs: { angle: 47 } })).toBe(false);
    expect(validTrial(scene, { inputs: { angle: 45, height: 3 } })).toBe(false);
  });
  it('makes the classic pendulum surprise true: weight changes nothing', () => {
    expect(runLab('pendulum', { length: 80, mass: 50 })).toEqual(runLab('pendulum', { length: 80, mass: 500 }));
  });
});

describe('lab editing helpers', () => {
  const scene: LabScene = { model: 'pendulum', variables: [{ key: 'length', min: 10, max: 200, step: 10, unit: 'cm', start: 50 }] };
  it('adds each setting once and ticks steps by different trials', async () => {
    const { addTrial, labStepDone } = await import('./labs');
    let d: LabDesign = { trials: [], answer: null };
    d = addTrial(scene, d, { length: 50 });
    d = addTrial(scene, d, { length: 50 });
    expect(d.trials).toHaveLength(1);
    expect(labStepDone(scene, d, { key: 'trials', min: 1 })).toBe(true);
    expect(labStepDone(scene, d, { key: 'trials', min: 2 })).toBe(false);
  });
});
