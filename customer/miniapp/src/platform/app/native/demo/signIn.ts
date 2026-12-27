// Stands in for ../../signIn in the sample build: the sample session never ends.
import { DEMO_TOKEN } from './backend';

export function renew(): Promise<string | null> {
  return Promise.resolve(DEMO_TOKEN);
}

export function accessToken(): Promise<string | null> {
  return Promise.resolve(DEMO_TOKEN);
}
