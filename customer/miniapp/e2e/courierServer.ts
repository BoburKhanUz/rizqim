// The courier side of the browser tests' FakeApi, with the contract's frozen fixtures read from the disk. Its own file: FakeApi
// is also the backend of the sample app (src/platform/app/native/demo), which has no disk and no couriers.
import { readFileSync } from 'node:fs'
import type { CourierFixture } from '../../../packages/ts/staff/src/test/courierFixtures'
import { FakeCouriers } from './fakeCouriers'

const FIXTURES = new URL('../../../packages/api-spec/fixtures/courier/', import.meta.url)

export const courierServer = (): FakeCouriers =>
  new FakeCouriers((name) => JSON.parse(readFileSync(new URL(`${name}.json`, FIXTURES), 'utf8')) as CourierFixture)
