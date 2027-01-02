import { useEffect } from 'react';
import { QueryClientProvider } from '@tanstack/react-query';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { guardPresses } from '../hooks/pressGuard';
import { startTelegramChrome } from '../lib/twa';
import { initTelegramApp } from '../lib/telegram';
import { platform } from '../platform';
import { useKeyboard } from '../platform/hooks';
import { call, type Me } from './api';
import { queries } from './data';
import { watchNet } from './net';
import { Entry } from './screens/Entry';
import { Help, Pitch, Sum } from './screens/Help';
import { Opening } from './screens/Opening';
import { Pay } from './screens/Pay';
import { PayPlaces } from './screens/PayPlaces';
import { PayWrong } from './screens/PayWrong';
import { PlacePage } from './screens/PlacePage';
import { Places } from './screens/Places';
import { Search } from './screens/Search';
import { Sent } from './screens/Sent';
import { Today } from './screens/Today';
import { useSession } from './session';
import { Wizard } from './wizard/Wizard';

// After a while away (a call, the camera, another chat) the lists are asked again
const refresh = () => void queries.invalidateQueries({ predicate: ({ queryKey }) => queryKey[0] !== 'photo' });

const tryOut = () => {
  const { phase, enter } = useSession.getState();
  if (phase === 'ready') void call<Me>('GET', '/me').then(refresh, () => {});
  else if (phase === 'offline') void enter();
};

export function App() {
  const phase = useSession((state) => state.phase);
  // Followed from the first screen on: the dock stands on it
  useKeyboard();

  useEffect(() => {
    document.documentElement.dataset.look = 'shop';
    initTelegramApp();
    const ends = [startTelegramChrome(), guardPresses(), watchNet(tryOut), platform.lifecycle().onActivated(refresh)];
    void useSession.getState().enter();
    return () => ends.forEach((end) => end());
  }, []);

  if (phase !== 'ready') return <Entry />;
  return (
    <QueryClientProvider client={queries}>
      <BrowserRouter basename="/agents">
        <Routes>
          <Route path="/" element={<Today />} />
          <Route path="/yangi" element={<Search />} />
          <Route path="/joylar" element={<Places />} />
          <Route path="/joylar/:uuid" element={<PlacePage />} />
          <Route path="/joylar/:uuid/yuborildi" element={<Sent />} />
          <Route path="/joylar/:uuid/ochish" element={<Opening />} />
          <Route path="/joylar/:uuid/:step" element={<Wizard />} />
          <Route path="/haqim" element={<Pay />} />
          <Route path="/haqim/joylar" element={<PayPlaces />} />
          <Route path="/haqim/xato" element={<PayWrong />} />
          <Route path="/yordam" element={<Help />} />
          <Route path="/yordam/gap" element={<Pitch />} />
          <Route path="/yordam/hisob" element={<Sum />} />
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </BrowserRouter>
    </QueryClientProvider>
  );
}
