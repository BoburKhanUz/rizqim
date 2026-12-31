import { useId, type ReactNode } from 'react';

/** A group of the settings: its rows (ListRow) under a small title. */
export function SettingsGroup({ title, children }: { title: string; children: ReactNode }) {
  const id = useId();
  return (
    <section aria-labelledby={id} className="mt-5 first-of-type:mt-2">
      <h2 id={id} className="text-note font-bold text-fg-muted">
        {title}
      </h2>
      <div className="flex flex-col divide-y divide-line">{children}</div>
    </section>
  );
}
