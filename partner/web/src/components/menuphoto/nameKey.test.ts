import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { nameKey } from './nameKey';

// The server's NameKey runs the same table (PrintedMenuTest). Read, not imported: the image of the panel is built without backend/
const table = join(dirname(fileURLToPath(import.meta.url)), '../../../../../backend/tests/Fixtures/name_key_cases.json');
const { cases } = JSON.parse(readFileSync(table, 'utf8')) as { cases: Array<[string, string]> };

describe('the key of a name is the same as the server\'s', () => {
  it.each(cases)('%j: %j', (name, key) => expect(nameKey(name)).toBe(key));
});
