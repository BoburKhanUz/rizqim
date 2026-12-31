import { FormError } from '@rizqim/ui';

// What went wrong, one line each, read out as it appears
export function Problems({ list }: { list: readonly string[] }) {
  return list.length === 0 ? null : (
    <div className="flex flex-col gap-2">
      {list.map((text) => (
        <FormError key={text} message={text} />
      ))}
    </div>
  );
}
