import { describe, expect, it } from 'vitest';
import { addressCardText, matchPlaces, namesInAddress } from './placeNames';
// The table the backend's PlaceNames runs too. Read as text (?raw): the Docker build has no backend/ to resolve.
import sharedCases from '../../../../../backend/tests/Fixtures/place_name_cases.json?raw';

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

interface SharedTable {
  regions: { name: string; name_ru: string | null }[];
  districts: { region: string; name: string; name_ru: string | null }[];
  cases: [string | null, string | null, string | null, string | null][];
}

describe('the table shared with the backend', () => {
  const table = JSON.parse(sharedCases) as SharedTable;
  const listedRegions = table.regions.map((row, index) => ({ id: index + 1, ...row }));
  const listedDistricts = table.districts.map((row, index) => ({ id: 100 + index, region_id: listedRegions.find((region) => region.name === row.region)!.id, name: row.name, name_ru: row.name_ru }));

  it.each(table.cases)('%s / %s', (district, region, regionName, districtName) => {
    const found = matchPlaces({ district, region }, listedRegions, listedDistricts);
    expect([
      listedRegions.find((entry) => entry.id === found.regionId)?.name ?? null,
      listedDistricts.find((entry) => entry.id === found.districtId)?.name ?? null,
    ]).toEqual([regionName, districtName]);
  });
});

describe('namesInAddress', () => {
  it('does not take an office building for the area it stands in', () => {
    expect(namesInAddress('Andijon tumani hokimligi, Navoiy ko‘chasi, Andijon shahri, Andijon viloyati').district).toBe('Andijon shahri');
    expect(namesInAddress('79, Nukus, Nukus shahri hokimiyati, Qoraqalpogʻiston Respublikasi').district).toBe('Nukus shahri hokimiyati');
  });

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
