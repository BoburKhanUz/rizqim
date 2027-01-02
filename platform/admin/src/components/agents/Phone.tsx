import { isWhole } from './agentsModel';

// A phone to call at one press; masked (without pii.view) only to read
export function Phone({ phone }: { phone: string | null }) {
  if (!isWhole(phone)) return <span className="whitespace-nowrap text-fg-muted">{phone ?? '—'}</span>;
  return (
    <a href={`tel:${phone}`} className="inline-flex min-h-11 items-center whitespace-nowrap font-bold text-brand hover:underline">
      {phone}
    </a>
  );
}
