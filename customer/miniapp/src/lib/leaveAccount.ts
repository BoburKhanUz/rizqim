// The person's own wish to sign out (the profile, the end of asking for deletion), as opposed to lib/session.ts, where a
// session ends because it no longer holds. The installed app forgets them on this phone and says goodbye; in Telegram the
// next request signs in again by itself.
export { leave as leaveAccount } from '#platform-impl/signIn';
