// The line under a page's title while what it says is being loaded: it keeps the line's height, so the page below does
// not move when the words come.
export function HeaderLine() {
  return <span aria-hidden="true" className="inline-block h-3 w-24 animate-pulse rounded-control bg-line align-middle" />;
}
