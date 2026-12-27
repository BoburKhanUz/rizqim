// A number and the word tied to it: "5-uy", "9-kvartal", "3-й". Longer ones may break, or a narrow screen would cut them.
const HOUSE = /((?<![\p{L}\d-])\d{1,5}\p{L}?-\p{L}{1,14}(?![\p{L}\d-]))/u;

// An address as it was written, whose "5-uy" never ends one line with "5-" and starts the next with "uy".
export function AddressText({ children }: { children: string }) {
  return children.split(HOUSE).map((part, i) => (i % 2 === 1 ? <span key={i} className="whitespace-nowrap">{part}</span> : part));
}
