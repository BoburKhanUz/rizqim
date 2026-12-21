// Paper is white whatever the theme of the screen: on print the colour tokens go back to the light palette
// (packages/ts/ui/src/styles.css `:root`), so text is dark on white for a dark theme too. The three selectors are the
// ones the palettes are set by (light, an explicit dark theme, a dark system). Shared by the pages that print (the statement, the marketing QR).
export const PRINT_CSS = `@media print {
  @page { size: A4; margin: 14mm; }
  :root, :root[data-theme="dark"], :root:not([data-theme="light"]) {
    color-scheme: light !important;
    --rz-page: #ffffff !important;
    --rz-surface: #ffffff !important;
    --rz-surface-2: #f1f3f5 !important;
    --rz-line: rgba(15, 23, 42, 0.08) !important;
    --rz-fg: #0f172a !important;
    --rz-fg-muted: #5f6b7a !important;
    --rz-fg-subtle: #94a3b8 !important;
    --rz-brand: #c2410c !important;
    --rz-on-brand: #ffffff !important;
    --rz-brand-soft: #fff1e6 !important;
    --rz-brand-soft-fg: #9a3412 !important;
    --rz-accent: #f59e0b !important;
    --rz-success: #15803d !important;
    --rz-on-success: #ffffff !important;
    --rz-success-soft: #e8f6ee !important;
    --rz-success-soft-fg: #166534 !important;
    --rz-warning: #b45309 !important;
    --rz-on-warning: #ffffff !important;
    --rz-warning-soft: #fef3c7 !important;
    --rz-warning-soft-fg: #92400e !important;
    --rz-danger: #dc2626 !important;
    --rz-on-danger: #ffffff !important;
    --rz-danger-soft: #fdecec !important;
    --rz-danger-soft-fg: #991b1b !important;
    --rz-info: #2563eb !important;
    --rz-on-info: #ffffff !important;
    --rz-info-soft: #eaf1fe !important;
    --rz-info-soft-fg: #1e40af !important;
  }
  body { background: #fff !important; color: #0f172a !important; }
}`;
