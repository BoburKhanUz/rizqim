// The server's own answers (packages/api-spec/fixtures/agents), by name
interface Fixture {
  name: string;
  status: number;
  response: { success: boolean; message: string; data: unknown };
}

const all = import.meta.glob<Fixture>('../../../../../packages/api-spec/fixtures/agents/*.json', { eager: true, import: 'default' });

export function fixture(name: string): Fixture {
  const found = Object.values(all).find((it) => it.name === name);
  if (!found) throw new Error(`No fixture ${name}`);
  return structuredClone(found);
}

export const answer = <T>(name: string): T => fixture(name).response.data as T;
