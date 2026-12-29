import { formatMoney, NBSP } from '../../lib/format';

// An amount where the largest text of the phone may not leave it room on one line: it breaks before the currency then, and
// never inside the number.
export function Money({ amount }: { amount: Parameters<typeof formatMoney>[0] }) {
  const text = formatMoney(amount);
  const at = text.lastIndexOf(NBSP) + 1;
  return (
    <>
      {text.slice(0, at)}
      <wbr />
      {text.slice(at)}
    </>
  );
}
