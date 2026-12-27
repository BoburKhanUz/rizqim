import type { CourierFixture } from './courierFixtures';

// The frozen answers of the partner app's contract (packages/api-spec/fixtures/partner), those the web uses
export type PartnerFixture = CourierFixture;

type Glob = (pattern: string, options: { eager: true; import: 'default' }) => Record<string, PartnerFixture>;

const FIXTURES = (import.meta as unknown as { glob: Glob }).glob('../../../../api-spec/fixtures/partner/*.json', { eager: true, import: 'default' });

export function partnerFixture(name: string): PartnerFixture {
  const fixture = Object.entries(FIXTURES).find(([path]) => path.endsWith(`/${name}.json`))?.[1];
  if (!fixture) throw new Error(`No partner fixture ${name}`);
  return structuredClone(fixture);
}
