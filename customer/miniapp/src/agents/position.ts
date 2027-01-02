import { useEffect, useState } from 'react';
import { getCurrentPosition, GeolocationError } from '../features/address/geolocation';
import { notes } from './drafts/store';

export interface Spot {
  lat: number;
  lng: number;
  /** How exactly the phone knows it, in metres; missing when it did not say. */
  accuracy?: number;
}

const KNOWN = 'position';
const FRESH_MS = 2 * 60_000;
let last: { spot: Spot; at: number } | null = null;

/** Where the phone is now. The first time the phone asks its person. */
export async function whereAmI(): Promise<Spot> {
  if (last && Date.now() - last.at < FRESH_MS / 4) return last.spot;
  const spot = await getCurrentPosition();
  last = { spot, at: Date.now() };
  notes.write(KNOWN, true);
  return spot;
}

/** Without a question: only where the person has let the app know the place before. */
export function useSpot(): Spot | null {
  const [spot, setSpot] = useState<Spot | null>(() => (last && Date.now() - last.at < FRESH_MS ? last.spot : null));
  useEffect(() => {
    if (!notes.read(KNOWN, false)) return;
    let here = true;
    whereAmI().then(
      (found) => here && setSpot(found),
      () => {},
    );
    return () => {
      here = false;
    };
  }, []);
  return spot;
}

export const whyNot = (error: unknown): string =>
  error instanceof GeolocationError && error.reason === 'denied'
    ? "Joylashuvga ruxsat berilmagan. Xaritada joyni barmoq bilan belgilang."
    : "Joylashuv aniqlanmadi. Xaritada joyni barmoq bilan belgilang.";
