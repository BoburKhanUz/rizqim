import { describe, expect, it } from 'vitest';

// The sample build swaps these modules of src/platform/app for the ones here (vite.config.ts, demoModules): a name the
// real module gains and the stand-in lacks would only show as a broken sample build.
const load = (modules: Record<string, () => Promise<unknown>>) =>
  Object.fromEntries(Object.entries(modules).map(([path, module]) => [path.replace(/^.*\//, '').replace(/\.tsx?$/, ''), module]));
const real = load(import.meta.glob('../../{Gate,launchData,native,signIn,storage,useAuth}.{ts,tsx}'));
const standIns = load(import.meta.glob('./{Gate,launchData,native,signIn,storage,useAuth}.{ts,tsx}'));

describe('the stand-ins of the sample build', () => {
  it('covers every module that is swapped', () => {
    expect(Object.keys(standIns).sort()).toEqual(['Gate', 'launchData', 'native', 'signIn', 'storage', 'useAuth']);
    expect(Object.keys(real).sort()).toEqual(Object.keys(standIns).sort());
  });

  it.each(Object.keys(standIns))('%s exports the same names as the module it stands in for', async (name) => {
    expect(Object.keys((await standIns[name]()) as object).sort()).toEqual(Object.keys((await real[name]()) as object).sort());
  });
});
