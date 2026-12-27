// What a link or a tapped notification means to the app. The addresses come from outside: only the exact forms below are
// known, and none of them carries anything into the app but "look again" or one of three fixed pages.
const ORDER = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
// The return from the payment page (infra/links/, plan 3.6). Whether it was paid only the server says
const PAY_RETURN = new RegExp(`^(?:rizqim://pay|https://links\\.rizqim\\.uz/p)/${ORDER}/?(?:[?#].*)?$`, 'i');

/** null: not one of ours. It changes nothing: whoever sent it, the person may be in the middle of an order. */
export function readLink(url: string): 'payReturn' | null {
  return PAY_RETURN.test(url) ? 'payReturn' : null;
}

// docs/PUSH.md, section 5. null: no page of its own; coming to the front asks for the notice (../gate/account.ts)
const PAGES = new Map<string, string | null>([
  ['order_updates', '/orders'],
  ['new_device_sign_in', null],
  ['phone_proof_shared', '/profile'],
]);

export function pathOfPush(data: Record<string, string>): string | null {
  const path = PAGES.get(data.type);
  return path === undefined ? '/' : path;
}
