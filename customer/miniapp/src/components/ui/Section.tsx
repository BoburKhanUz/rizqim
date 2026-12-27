import type { ComponentProps } from 'react';
import { cx, Section as SharedSection } from '@rizqim/ui';

// The shared Section with its heading on the line of the cards below it: the package insets the heading by 4px, which the
// partner web and the control centre keep.
export function Section({ className, ...rest }: ComponentProps<typeof SharedSection>) {
  const hasHead = Boolean(rest.title || rest.action);
  return <SharedSection {...rest} className={cx(hasHead && '[&>div:first-child]:px-0', className)} />;
}
