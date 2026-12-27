import { describe, expect, it } from 'vitest';
import { addressCardText, matchPlaces, namesInAddress } from './placeNames';

const regions = [{ id: 1, name: 'Toshkent shahri' }, { id: 2, name: 'Andijon viloyati' }];
const districts = [
  { id: 10, region_id: 1, name: "Mirzo Ulug'bek tumani" },
  { id: 20, region_id: 2, name: 'Andijon shahri' },
  { id: 21, region_id: 2, name: 'Andijon tumani' },
  { id: 22, region_id: 2, name: 'Qo‘rg‘ontepa tumani' },
];

describe('matchPlaces', () => {
  it.each([
    ['Andijon Tumani', 'Andijon viloyati', 2, 21],
    ['Андижон шаҳри', 'Андижон вилояти', 2, 20],
    ['Andijon', 'Andijon viloyati', 2, 20],
    ["Qo'rg'ontepa tumani", null, 2, 22],
    ['Mirzo Ulug‘bek tumani', null, 1, 10],
    ['Asaka tumani', 'Andijon viloyati', 2, ''],
    ['Andijon tumani', 'Farg‘ona viloyati', '', ''],
    [null, null, '', ''],
  ])('%s / %s', (district, region, regionId, districtId) => {
    expect(matchPlaces({ district, region }, regions, districts)).toEqual({ regionId, districtId });
  });
});

describe('namesInAddress', () => {
  it('prefers a tumani over a shahri', () => {
    expect(namesInAddress('5, Asaka shahri, Asaka tumani, Andijon viloyati')).toEqual({ district: 'Asaka tumani', region: 'Andijon viloyati' });
  });
});

describe('addressCardText', () => {
  it('adds only what the address does not already say', () => {
    const tags = { region_name: 'Andijon viloyati', district_name: 'Asaka tumani' };
    expect(addressCardText({ address: 'Navoiy 5', ...tags })).toBe('Andijon viloyati, Asaka tumani, Navoiy 5');
    expect(addressCardText({ address: 'Kuyganyor, Andijon tumani, Andijon viloyati', ...tags })).toBe('Kuyganyor, Andijon tumani, Andijon viloyati');
  });
});
