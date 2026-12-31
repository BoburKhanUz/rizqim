import { useEffect } from 'react';
import { useMatch } from 'react-router-dom';
import { PhonePage } from '../features/account/PhonePage';
import { SettingsPage } from '../features/account/SettingsPage';
import { DeletionPage } from '../features/account-deletion/DeletionPage';
import { AddressesPage } from '../features/profile/AddressesPage';
import { InfoPage } from '../features/profile/InfoPage';
import { InvitePage } from '../features/profile/InvitePage';
import { ProfileHome } from '../features/profile/ProfileHome';
import { useLeave } from '../components/navigation/useLeave';
import { logApiError } from '../lib/apiError';
import { normalizeUser } from '../lib/user';
import { platform } from '../platform';
import api from '../services/api';
import { useAuthStore } from '../store/authStore';
import type { ApiResponse, AuthPayload } from '../types';

// The customer's profile: the list (/profile) and the pages it leads to (/profile/<page>).
export default function CustomerProfile() {
  const match = useMatch('/profile/:page?/:item?');
  const { updateUser, setSmsVerificationRequired } = useAuthStore();
  const leaveToSettings = useLeave('/profile/settings');

  // Once for all of its pages
  useEffect(() => {
    api.get<ApiResponse<AuthPayload>>('/user').then(res => {
      if (res.data?.success && res.data.data?.user) {
        // The API sends the balance as a decimal string: the store keeps it as a number
        updateUser(normalizeUser(res.data.data.user));
        setSmsVerificationRequired(!!res.data.data.sms_verification_required);
      }
    }).catch(err => logApiError('Failed to refresh user:', err));
  }, [updateUser, setSmsVerificationRequired]);

  switch (match?.params.page) {
    case 'info':
      return <InfoPage />;
    case 'addresses':
      return <AddressesPage item={match.params.item} />;
    case 'invite':
      return <InvitePage />;
    case 'settings':
      return <SettingsPage />;
    // The server changes the number of the installed app's session only; in Telegram it is a field of the profile
    case 'phone':
      return platform.features.signOut ? <PhonePage /> : <InfoPage />;
    case 'delete':
      return <DeletionPage onClose={leaveToSettings} />;
    default:
      return <ProfileHome />;
  }
}
