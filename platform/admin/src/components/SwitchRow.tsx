import { Switch } from '@rizqim/ui';

// A switch with its words beside it: the ui Switch alone names itself only to a screen reader. A tap on the words flips it too.
export function SwitchRow({ checked, onChange, label, disabled }: { checked: boolean; onChange: (checked: boolean) => void; label: string; disabled?: boolean }) {
  return (
    <label className="flex w-fit max-w-full cursor-pointer items-center gap-2 text-footnote font-bold text-fg">
      <Switch checked={checked} onChange={onChange} label={label} disabled={disabled} />
      <span className="min-w-0 break-words">{label}</span>
    </label>
  );
}
