import axios, { isAxiosError } from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { DEMO_TOKEN, DemoApi } from './backend';
import { alwaysOnline, demoAdapter, demoFetch } from './http';

const client = () => axios.create({ baseURL: '/api/v1', adapter: demoAdapter(new DemoApi(null), 0), headers: { Authorization: `Bearer ${DEMO_TOKEN}` } });

describe('the sample build answers the API client in the page', () => {
  beforeEach(() => vi.stubGlobal('fetch', vi.fn(() => Promise.reject(new Error('no network in the sample')))));
  afterEach(() => vi.unstubAllGlobals());

  it('passes the query, the body and the token on', async () => {
    const api = client();
    const page = await api.get('/stores', { params: { page: 1, per_page: 2 } });
    expect(page.data.data).toHaveLength(2);
    await api.post('/user/profile', { name: 'Boshqa ism' });
    expect((await api.get('/user')).data.data.user.name).toBe('Boshqa ism');
    expect(fetch).not.toHaveBeenCalled();
  });

  it('fails as a server does: an axios error with the status and the message', async () => {
    const error: unknown = await client().post('/promo/validate', { code: 'X' }).catch((reason: unknown) => reason);
    expect(isAxiosError(error) && error.response?.status).toBe(422);
    expect(isAxiosError<{ message: string }>(error) && error.response?.data.message).toBeTruthy();
  });

  it('answers fetch() too', async () => {
    const api = new DemoApi(null);
    const answer = await demoFetch(() => api)('http://localhost/api/v1/realtime');
    expect(answer.status).toBe(200);
    expect(await answer.json()).toMatchObject({ data: { live: false } });
  });

  it('counts as online on a phone without a connection', () => {
    vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
    alwaysOnline();
    const heard = vi.fn();
    window.addEventListener('offline', heard);
    window.dispatchEvent(new Event('offline'));
    expect(navigator.onLine).toBe(true);
    expect(heard).not.toHaveBeenCalled();
    window.removeEventListener('offline', heard);
    Reflect.deleteProperty(navigator, 'onLine');
  });
});
