'use client';

import { useEffect, useState } from 'react';

// A picture that only a signed-in request may read: the caller fetches it, this shows it. The object URL lives as long as the
// picture is on the screen. Pressing it opens the picture whole; a picture that cannot be drawn says so.
export function BlobImage({ blob, alt, openLabel, failedText }: { blob: Blob; alt: string; openLabel: string; failedText: string }) {
  const [made, setMade] = useState<{ blob: Blob; url: string } | null>(null);
  const [broken, setBroken] = useState<Blob | null>(null);
  useEffect(() => {
    const url = URL.createObjectURL(blob);
    // eslint-disable-next-line react-hooks/set-state-in-effect -- the URL exists only once the effect made it (its cleanup revokes it)
    setMade({ blob, url });
    return () => URL.revokeObjectURL(url);
  }, [blob]);

  if (broken === blob) {
    return (
      <p role="alert" className="rounded-control bg-danger-soft px-3 py-2.5 text-footnote font-bold text-danger-soft-fg">
        {failedText}
      </p>
    );
  }
  if (made?.blob !== blob) return null;
  return (
    <a href={made.url} target="_blank" rel="noopener" aria-label={openLabel} className="block w-fit max-w-full rounded-control focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
      {/* eslint-disable-next-line @next/next/no-img-element -- an object URL of an authenticated picture */}
      <img src={made.url} alt={alt} onError={() => setBroken(blob)} className="max-h-96 max-w-full rounded-control border border-line object-contain" />
    </a>
  );
}
