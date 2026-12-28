// The frozen answers of the courier contract (packages/api-spec/fixtures/courier): what the real server sends
export interface CourierFixture {
  request: { method: string; path: string; body: Record<string, unknown> | null; headers: Record<string, string> };
  status: number;
  response: { success: boolean; message: string; data: Record<string, unknown> };
}

type Glob = (pattern: string, options: { eager: true; import: 'default' }) => Record<string, CourierFixture>;

const FIXTURES = (import.meta as unknown as { glob: Glob }).glob('../../../../api-spec/fixtures/courier/*.json', { eager: true, import: 'default' });

export function courierFixture(name: string): CourierFixture {
  const fixture = Object.entries(FIXTURES).find(([path]) => path.endsWith(`/${name}.json`))?.[1];
  if (!fixture) throw new Error(`No courier fixture ${name}`);
  return structuredClone(fixture);
}
