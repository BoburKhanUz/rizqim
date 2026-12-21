import { Suspense } from 'react';
import { StatementPrint } from '@/components/reports/StatementPrint';

export default function Page() {
  return (
    <Suspense fallback={null}>
      <StatementPrint />
    </Suspense>
  );
}
