// The `q` of GET /staff/orders, as the server reads it (App\Services\Order\OrderCodeSearch): the start of an order's number in
// any case, a marketplace order's `ORD-` with or without the prefix and the dash. For the orders a live event patches into a
// searched list. Not mirrored: where a whole number is typed and exists, the server leaves out longer numbers that begin
// with it (only it can know that); such an order stays in the list until the next read.
const MARKETPLACE = 'ORD';
const NUMBER = /^#?[A-Za-z0-9]+(?:-[A-Za-z0-9]*)?$/;
const MAX_LENGTH = 20;

export function codeBeginsWith(code: string | null | undefined, typed: string): boolean {
  const q = typed.trim();
  if (!code || q.length > MAX_LENGTH || !NUMBER.test(q)) return false;
  const number = code.toUpperCase();
  return startsOf(q.replace(/^#/, '').toUpperCase()).some((start) => number.startsWith(start));
}

// What a number may begin with for `typed` to be its start: as typed, and as a marketplace order's
function startsOf(typed: string): string[] {
  if (typed.startsWith(`${MARKETPLACE}-`)) return [typed];
  const plain = typed.replaceAll('-', '');
  const starts = [plain, `${MARKETPLACE}-${plain}`];
  if (plain.startsWith(MARKETPLACE)) starts.push(`${MARKETPLACE}-${plain.slice(MARKETPLACE.length)}`);
  return starts;
}
