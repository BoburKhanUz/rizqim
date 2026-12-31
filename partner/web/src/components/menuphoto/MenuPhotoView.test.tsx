import { useQueryClient } from '@tanstack/react-query';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { permissionsAnswer } from '../menu/menuFixtures';
import { photoKeys } from '../photo/kind';
import { MENU_PHOTO } from './api';
import { MenuPhotoView } from './MenuPhotoView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn(), push: vi.fn() }) }));

beforeEach(() => setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: null }));
afterEach(() => setSession(null));

function AskAgain() {
  const queryClient = useQueryClient();
  return (
    <button type="button" onClick={() => void queryClient.refetchQueries({ queryKey: ['features'] }).then(() => queryClient.refetchQueries({ queryKey: photoKeys.open(MENU_PHOTO) }))}>
      again
    </button>
  );
}

it.each(['/api/v1/features', '/api/v1/owner/menu-imports/open'])('a failed refetch of %s does not take the page away', async (path) => {
  let broken = '';
  const answer = (own: string, data: unknown) => () => (broken === own ? json({ success: false, message: 'Server Error' }, 500) : json({ success: true, data }));
  const { calls } = mockFetch({
    'GET /api/v1/me/permissions': () => permissionsAnswer(),
    'GET /api/v1/features': answer('/api/v1/features', { features: { menu_photo: true } }),
    'GET /api/v1/owner/menu-imports/open': answer('/api/v1/owner/menu-imports/open', null),
  });
  renderPage(
    <>
      <AskAgain />
      <MenuPhotoView />
    </>,
  );
  const heading = await screen.findByRole('heading', { name: 'Menyu rasmlari' });
  broken = path;
  await userEvent.click(screen.getByRole('button', { name: 'again' }));
  await waitFor(() => expect(calls.filter((call) => new URL(call.url).pathname.endsWith('/open'))).toHaveLength(2));
  await new Promise((resolve) => setTimeout(resolve, 50));
  // The same heading, not one that was drawn anew: the photos chosen under it are still there
  expect(heading).toBeInTheDocument();
});
