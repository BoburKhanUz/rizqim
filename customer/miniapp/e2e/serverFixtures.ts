// The frozen answers of the contract (packages/api-spec/fixtures/<area>/<name>.json) for the fake backend's courier and partner
// servers. FakeApi is also the backend of the sample app (src/platform/app/native/demo), which runs in a phone: nothing here
// or in the fakes may import from Node, so the browser tests hand the reader in (./fixtures.ts). The sample app has no staff
// side and never asks these servers anything: there they have nothing to say.
type Read = (file: string) => unknown

let read: Read = () => ({ status: 404, request: null, response: { success: false, message: '', data: {} } })

export const readServerFixturesWith = (reader: Read): void => void (read = reader)

export const serverFixture = <T>(area: 'courier' | 'partner', name: string): T => read(`${area}/${name}.json`) as T
