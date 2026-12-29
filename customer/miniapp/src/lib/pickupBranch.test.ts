import { beforeEach, describe, expect, it } from 'vitest';
import { nearestBranchId, pickupBranchHint, rememberPickupBranch } from './pickupBranch';

beforeEach(() => window.sessionStorage.clear());

describe('pickupBranch', () => {
  it('remembers the branch the pickup list named, per store', () => {
    expect(pickupBranchHint(1)).toBeNull();
    rememberPickupBranch(1, 6);
    rememberPickupBranch('2', 9);
    expect(pickupBranchHint('1')).toBe(6);
    expect(pickupBranchHint(2)).toBe(9);
  });

  it('reads a broken or foreign value as no hint', () => {
    window.sessionStorage.setItem('rizqim:pickup-branch-hint', '{"1":"x","2":-4}');
    expect(pickupBranchHint(1)).toBeNull();
    expect(pickupBranchHint(2)).toBeNull();
    window.sessionStorage.setItem('rizqim:pickup-branch-hint', 'not json');
    expect(pickupBranchHint(1)).toBeNull();
  });

  it('finds the branch nearest to the pin, skipping branches without coordinates', () => {
    const branches = [
      { id: 4, latitude: null, longitude: null },
      { id: 5, latitude: 40.64, longitude: 72.24 },
      { id: 6, latitude: '40.78', longitude: '72.34' },
    ];
    expect(nearestBranchId(branches, { lat: 40.8, lng: 72.3 })).toBe(6);
    expect(nearestBranchId(branches, { lat: 40.6, lng: 72.2 })).toBe(5);
    // One closed at this hour is passed over while another is open (Phase 8, H2-F)
    const closed = (...ids: number[]) => branches.map((branch) => ({ ...branch, is_open: !ids.includes(branch.id) }));
    expect(nearestBranchId(closed(6), { lat: 40.8, lng: 72.3 })).toBe(5);
    // None is open: the nearest one, for a later time
    expect(nearestBranchId(closed(4, 5, 6), { lat: 40.8, lng: 72.3 })).toBe(6);
    expect(nearestBranchId(branches, null)).toBeNull();
    expect(nearestBranchId([branches[0]], { lat: 40.8, lng: 72.3 })).toBeNull();
  });
});
