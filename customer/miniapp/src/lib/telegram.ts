// The host bridge under its old name: the exports are the build's own (src/platform/telegram/webapp.ts in the Telegram
// build, src/platform/app/webapp.ts in the installed app). Callers keep `hapticFeedback` and the launch readers; the raw
// WebApp object is for src/platform/telegram only (scripts/check-platform-boundary.mjs).
export * from '#platform-impl/webapp';
