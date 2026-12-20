/**
 * Virtual lab engine (Sprint 10A, spec §4.1; S10-2). Small, school-level
 * models shared by the website, the app and (through a PHP port checked
 * against `labs.fixtures.json`) the server, which re-runs every trial.
 *
 * A lab attempt is `{trials: [{inputs}], answer}`: the learner changes the
 * variables, runs trials (outputs come from the model, never the client),
 * then answers a question from their own results.
 */

export type LabModel = 'pendulum' | 'plant' | 'dissolve' | 'shadow' | 'float';

export interface LabVariable { key: string; min: number; max: number; step: number; unit: string; start: number }
export interface LabScene { model: LabModel; variables: LabVariable[]; fixed?: Record<string, number> }
export interface LabTrial { inputs: Record<string, number> }
export interface LabDesign { trials: LabTrial[]; answer: number | null }
export type LabTest =
  | { key: 'trials'; min: number; one_change?: boolean }
  | { key: 'answer'; correct: number; question?: Record<string, string>; options?: Record<string, string>[] };

/** What each model takes and gives, with units, for players and HQ. */
export const LAB_MODELS: Record<LabModel, { inputs: string[]; outputs: { key: string; unit: string }[] }> = {
  pendulum: { inputs: ['length', 'mass'], outputs: [{ key: 'period', unit: 's' }] },
  plant: { inputs: ['light', 'water'], outputs: [{ key: 'growth', unit: 'cm' }] },
  dissolve: { inputs: ['temperature', 'stirs'], outputs: [{ key: 'time', unit: 's' }] },
  shadow: { inputs: ['height', 'angle'], outputs: [{ key: 'shadow', unit: 'cm' }] },
  float: { inputs: ['mass', 'volume'], outputs: [{ key: 'density', unit: 'g/cm³' }, { key: 'floats', unit: '' }] },
};

const r = (x: number, places: number): number => {
  const f = 10 ** places;
  return Math.round(x * f) / f;
};

/** Runs one trial of a model. Unknown inputs default to 0. */
export function runLab(model: LabModel, inputs: Record<string, number>): Record<string, number> {
  const v = (k: string) => Number(inputs[k] ?? 0);
  switch (model) {
    case 'pendulum': // period = 2π√(L/g); the weight makes no difference
      return { period: r(2 * Math.PI * Math.sqrt(Math.max(0, v('length')) / 100 / 9.81), 2) };
    case 'plant': { // light helps up to a point; too little or too much water hurts
      const light = Math.max(0, v('light'));
      const water = Math.max(0, v('water'));
      const fromLight = light / (light + 4);
      const fromWater = Math.max(0, 1 - ((water - 100) / 100) ** 2);
      return { growth: r(12 * fromLight * fromWater, 1) };
    }
    case 'dissolve': // warmer water and more stirring dissolve sugar faster
      return { time: Math.round(600 / (1 + Math.max(0, v('temperature')) / 20) / (1 + Math.max(0, v('stirs')) / 30)) };
    case 'shadow': { // shadow = height ÷ tan(sun angle)
      const angle = Math.min(89, Math.max(1, v('angle')));
      return { shadow: r(Math.max(0, v('height')) / Math.tan((angle * Math.PI) / 180), 1) };
    }
    case 'float': { // floats when density < 1 g/cm³
      const density = v('volume') > 0 ? v('mass') / v('volume') : 0;
      return { density: r(density, 2), floats: density < 1 ? 1 : 0 };
    }
  }
}

export interface LabCheck { key: string; passed: boolean; message: string; params: Record<string, string | number> }
export interface LabResult { passed: boolean; checks: LabCheck[]; stats: { trials: number; results: Record<string, number>[] } }

/** Is this trial inside the lab's ranges and steps? */
export function validTrial(scene: LabScene, trial: LabTrial): boolean {
  return scene.variables.every((v) => {
    const x = trial.inputs[v.key];
    if (typeof x !== 'number' || !Number.isFinite(x) || x < v.min || x > v.max) return false;
    const steps = (x - v.min) / v.step;
    return Math.abs(steps - Math.round(steps)) < 1e-6;
  }) && Object.keys(trial.inputs).every((k) => scene.variables.some((v) => v.key === k));
}

/** Checks a lab attempt: enough fair trials, then the answer. Outputs are always recomputed from inputs. */
export function checkLab(scene: LabScene, design: LabDesign, tests: LabTest[]): LabResult {
  const checks: LabCheck[] = [];
  const trials = design.trials.filter((t) => validTrial(scene, t));
  const unique = new Map(trials.map((t) => [scene.variables.map((v) => t.inputs[v.key]).join('|'), t]));
  const results = [...unique.values()].map((t) => ({ ...t.inputs, ...runLab(scene.model, { ...(scene.fixed ?? {}), ...t.inputs }) }));
  if (trials.length !== design.trials.length) checks.push({ key: 'range', passed: false, message: 'workbench.lab.range', params: {} });
  for (const t of tests) {
    if (t.key === 'trials') {
      checks.push(unique.size >= t.min
        ? { key: 'trials', passed: true, message: 'workbench.lab.trials', params: { n: unique.size } }
        : { key: 'trials', passed: false, message: 'workbench.lab.trials.few', params: { n: unique.size, min: t.min } });
      if (t.one_change) {
        // A fair test: some pair of trials differs in exactly one variable.
        const list = [...unique.values()];
        let fair = false;
        for (let i = 0; i < list.length && !fair; i++) {
          for (let j = i + 1; j < list.length && !fair; j++) {
            fair = scene.variables.filter((v) => list[i]!.inputs[v.key] !== list[j]!.inputs[v.key]).length === 1;
          }
        }
        checks.push(fair
          ? { key: 'fair', passed: true, message: 'workbench.lab.fair', params: {} }
          : { key: 'fair', passed: false, message: 'workbench.lab.fair.not', params: {} });
      }
    }
    if (t.key === 'answer') {
      checks.push(design.answer === t.correct
        ? { key: 'answer', passed: true, message: 'workbench.lab.answer', params: {} }
        : { key: 'answer', passed: false, message: design.answer === null ? 'workbench.lab.answer.none' : 'workbench.lab.answer.wrong', params: {} });
    }
  }
  return { passed: checks.length > 0 && checks.every((c) => c.passed), checks, stats: { trials: unique.size, results } };
}

/** Live step check for labs: `{key: 'trials', min}` ticks once that many different valid trials exist. */
export function labStepDone(scene: LabScene, design: LabDesign, check: { key: string; min?: number } | null | undefined): boolean {
  if (!check || check.key !== 'trials') return false;
  const unique = new Set(design.trials.filter((t) => validTrial(scene, t)).map((t) => scene.variables.map((v) => t.inputs[v.key]).join('|')));
  return unique.size >= (check.min ?? 1);
}

/** Adds a trial unless the same settings were already run; returns the new design. */
export function addTrial(scene: LabScene, design: LabDesign, inputs: Record<string, number>): LabDesign {
  const key = scene.variables.map((v) => inputs[v.key]).join('|');
  if (design.trials.some((t) => scene.variables.map((v) => t.inputs[v.key]).join('|') === key)) return design;
  return { ...design, trials: [...design.trials, { inputs: { ...inputs } }] };
}

/** Make & show (Sprint 10B): a learner's design is the evidence they picked and their reflection. */
export interface MakeDesign { evidence: string[]; reflection: string }
export interface MakeEvidenceView { uuid: string; kind: 'photo' | 'video' | 'voice'; status: 'checking' | 'passed' | 'failed' }

/** Live step check for Make & show: `{key: 'evidence', min}` or `{key: 'reflection', min_words}`. */
export function makeStepDone(design: MakeDesign, evidence: MakeEvidenceView[], check: { key: string; min?: number; min_words?: number } | null | undefined): boolean {
  if (!check) return false;
  if (check.key === 'evidence') return evidence.filter((e) => e.status === 'passed').length >= (check.min ?? 1);
  if (check.key === 'reflection') return wordCount(design.reflection) >= (check.min_words ?? 5);
  return false;
}

export function wordCount(text: string): number {
  const t = text.trim();
  return t === '' ? 0 : t.split(/\s+/u).length;
}
