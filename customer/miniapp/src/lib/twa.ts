// The host's chrome under its old name (theme, safe areas, back button, main button, popups, haptics): the exports are
// the build's own (src/platform/telegram/chrome.ts or src/platform/app/chrome.ts). Where the host has none of a control,
// the in-app fallbacks take over (components/ui/DialogHost.tsx, components/ui/MainButtonHost.tsx).
export * from '#platform-impl/chrome';
