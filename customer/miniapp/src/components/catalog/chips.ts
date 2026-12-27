// A row of filter chips that scrolls sideways. It starts and ends 16px from the edges of the screen (the page's own
// padding) and is not drawn over them: a swipe from the edge is the phone's "back", not a scroll of the row.
export const CHIP_ROW = 'scrollbar-hide flex gap-2 overflow-x-auto';
export const CHIP = 'min-h-11 shrink-0 cursor-pointer whitespace-nowrap rounded-control px-4 text-body font-medium transition-colors';
