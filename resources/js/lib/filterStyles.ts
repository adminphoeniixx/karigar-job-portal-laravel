// One look for the boxes and selects in the filters above an admin list.
const control =
    'h-9 min-w-0 rounded-xl border bg-background px-3 text-sm font-normal text-foreground focus:outline-none focus:ring-2 focus:ring-orange-500/30 disabled:opacity-50';

// In the row that is always there: as wide as its words, up to a limit. Two to a line on a phone.
export const rowControl = `${control} max-sm:w-[calc(50%-0.25rem)] sm:max-w-44`;

// Under "More filters": as wide as its column.
export const panelControl = `${control} w-full`;
