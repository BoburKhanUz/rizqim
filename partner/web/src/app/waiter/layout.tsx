import { WaiterShell } from '@/components/waiter/WaiterShell';

export default function WaiterLayout({ children }: { children: React.ReactNode }) {
  return <WaiterShell>{children}</WaiterShell>;
}
