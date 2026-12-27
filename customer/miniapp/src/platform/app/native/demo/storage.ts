// Stands in for ../../storage in the sample build: everything stays in the page's own storage.
import type { StateStorage } from 'zustand/middleware';
import { openedBy } from './launchData';

export const launchIdentity = (): string | null => openedBy();

export const accountStorage = (base: StateStorage): StateStorage => base;
