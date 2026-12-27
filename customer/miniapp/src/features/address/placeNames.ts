// Region and district names as they come from the geocoder, from GET /locations and from address text: Latin or
// Cyrillic, with any apostrophe, "Asaka Tumani" or "Асака тумани".

type PlaceKind = 'tumani' | 'shahri' | 'viloyati';

export interface PlaceNames {
  district: string | null;
  region: string | null;
}

interface PlaceName {
  base: string;
  kind: PlaceKind | null;
}

const CYRILLIC: Record<string, string> = {
  а: 'a', б: 'b', в: 'v', г: 'g', д: 'd', е: 'e', ё: 'yo', ж: 'j', з: 'z', и: 'i', й: 'y', к: 'k', л: 'l', м: 'm', н: 'n',
  о: 'o', п: 'p', р: 'r', с: 's', т: 't', у: 'u', ф: 'f', х: 'x', ц: 's', ч: 'ch', ш: 'sh', щ: 'sh', ъ: '', ы: 'i', ь: '',
  э: 'e', ю: 'yu', я: 'ya', ў: 'o', қ: 'q', ғ: 'g', ҳ: 'h',
};

const KINDS: Record<string, PlaceKind> = {
  tumani: 'tumani', tuman: 'tumani', rayon: 'tumani',
  shahri: 'shahri', shahar: 'shahri', gorod: 'shahri',
  viloyati: 'viloyati', viloyat: 'viloyati', oblast: 'viloyati', respublikasi: 'viloyati',
};

function parsePlaceName(name: string): PlaceName {
  const words = name
    .toLowerCase()
    .replace(/[а-яёўқғҳ]/g, (letter) => CYRILLIC[letter] ?? letter)
    .replace(/['‘’ʻʼ`´]/g, '')
    .split(/[^a-z0-9]+/)
    .filter(Boolean);
  let kind: PlaceKind | null = null;
  const base = words.filter((word) => {
    const found = KINDS[word];
    if (found) kind = found;
    return !found;
  });
  return { base: base.join(' '), kind };
}

// "Andijon tumani" and "Andijon shahri" are different places. A name without its kind is a city's ("Toshkent")
function samePlace(named: string, listed: string): boolean {
  const a = parsePlaceName(named);
  const b = parsePlaceName(listed);
  return a.base !== '' && a.base === b.base && (a.kind ?? 'shahri') === b.kind;
}

const segments = (address: string) => address.split(',').map((part) => part.trim()).filter(Boolean);

// The district and region an address text states, e.g. the geocoder's "..., Andijon tumani, Andijon viloyati"
export function namesInAddress(address: string): PlaceNames {
  const parts = segments(address).map((part) => ({ part, kind: parsePlaceName(part).kind }));
  const first = (kind: PlaceKind) => parts.find((entry) => entry.kind === kind)?.part ?? null;
  return { district: first('tumani') ?? first('shahri'), region: first('viloyati') };
}

interface Region {
  id: number;
  name: string;
}

interface District extends Region {
  region_id: number;
}

/**
 * The entries of the (active) lists these names mean. Nothing matching leaves the id empty: an address is never tagged
 * with a district or region its names do not say.
 */
export function matchPlaces(names: PlaceNames, regions: Region[], districts: District[]): { regionId: number | ''; districtId: number | '' } {
  const { district: districtName, region: regionName } = names;
  const region = regionName ? regions.find((entry) => samePlace(regionName, entry.name)) : undefined;
  if (regionName && !region) return { regionId: '', districtId: '' };

  const matches = districtName
    ? districts.filter((entry) => (!region || entry.region_id === region.id) && samePlace(districtName, entry.name))
    : [];
  const district = matches.length === 1 ? matches[0] : undefined;
  const regionId = region?.id ?? regions.find((entry) => entry.id === district?.region_id)?.id;
  return { regionId: regionId ?? '', districtId: district?.id ?? '' };
}

/** The saved address as a card shows it: the region and district are added only when the text does not name its own. */
export function addressCardText(address: { address: string; region_name?: string; district_name?: string }): string {
  const stated = namesInAddress(address.address);
  const mentions = (name: string) => segments(address.address).some((part) => parsePlaceName(part).base === parsePlaceName(name).base);
  const extra = [
    address.region_name && !stated.region && !mentions(address.region_name) ? address.region_name : null,
    address.district_name && !stated.district && !mentions(address.district_name) ? address.district_name : null,
  ];
  return [...extra, address.address].filter(Boolean).join(', ');
}
