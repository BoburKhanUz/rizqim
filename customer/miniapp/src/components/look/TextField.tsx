import type { ComponentProps, ReactNode } from 'react';
import { cx, Field } from '@rizqim/ui';
import { softFieldClass } from './classes';

type TextFieldProps = Omit<ComponentProps<'input'>, 'id' | 'children'> & {
  label: ReactNode;
  hint?: ReactNode;
  error?: ReactNode;
  // Stands before what is typed: "+998"
  prefix?: ReactNode;
  // The class of the whole field; `className` is the input's
  wrapClassName?: string;
};

// A labelled text field of the customer's screens. For a textarea, a select or a control of your own: the package's Field
// with `softFieldClass`.
export function TextField({ label, hint, error, prefix, wrapClassName, className, ...input }: TextFieldProps) {
  return (
    <Field label={label} hint={hint} error={error} className={cx('[&>label]:text-note [&>label]:font-semibold', wrapClassName)}>
      {(control) =>
        prefix ? (
          <span className={cx(softFieldClass, 'flex items-center gap-2.5 py-0! focus-within:ring-2 focus-within:ring-ink focus-within:ring-inset', Boolean(error) && 'ring-2 ring-danger ring-inset')}>
            <span aria-hidden="true">{prefix}</span>
            <input {...control} {...input} className={cx('min-h-13 min-w-0 flex-1 bg-transparent outline-none placeholder:text-fg-muted', className)} />
          </span>
        ) : (
          <input {...control} {...input} className={cx(softFieldClass, className)} />
        )
      }
    </Field>
  );
}
