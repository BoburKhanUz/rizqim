import { useEffect, useRef, useState, type CSSProperties, type ReactNode } from 'react';

// One row or card of a long list. What is far from the screen is not laid out or painted (`content-visibility: auto`),
// it only keeps its height; a browser without it shows the list as always.
//
// The height is the one it had last time, kept here for as long as the app is open: when the customer comes back to a
// list, every row is as tall as it was and the page is scrolled to exactly the same place (features/appshell/scroll.ts).
// Before a row was ever shown it is `estimate`.

const heights = new Map<string, number>();
const keys = new WeakMap<Element, string>();
let observer: ResizeObserver | null = null;

function watch(element: Element, key: string): () => void {
  if (typeof ResizeObserver === 'undefined') return () => {};
  observer ??= new ResizeObserver((entries) => {
    for (const { target, contentRect } of entries) {
      const name = keys.get(target);
      if (name && contentRect.height > 0) heights.set(name, contentRect.height);
    }
  });
  keys.set(element, key);
  observer.observe(element);
  return () => observer?.unobserve(element);
}

interface OffscreenProps {
  as: 'li' | 'article';
  /** Names the item among all lists: "store:12". */
  name: string;
  /** Its height (without border and padding) before it was ever shown, px. */
  estimate: number;
  className?: string;
  children: ReactNode;
}

export function Offscreen({ as: Tag, name, estimate, className, children }: OffscreenProps) {
  const element = useRef<HTMLElement | null>(null);
  const [height] = useState(() => heights.get(name) ?? estimate);
  useEffect(() => (element.current ? watch(element.current, name) : undefined), [name]);
  const style: CSSProperties = {
    contentVisibility: 'auto',
    containIntrinsicHeight: `auto ${height}px`,
    // It paints inside its own box only: room for the focus ring of what is at its edge
    overflowClipMargin: '4px',
  };
  return (
    <Tag
      ref={(node: HTMLElement | null) => {
        element.current = node;
      }}
      className={className}
      style={style}
    >
      {children}
    </Tag>
  );
}
