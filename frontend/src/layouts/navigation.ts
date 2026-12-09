export interface NavigationItem {
  label: string;
  to: string;
  end?: boolean;
}

export const PUBLIC_NAV_ITEMS: readonly NavigationItem[] = [
  {
    label: 'Start',
    to: '/',
    end: true,
  },
];

// Additional protected module links will be added in future issues (#29, #30, and later).
export const PROTECTED_NAV_ITEMS: readonly NavigationItem[] = [
  {
    label: 'Start',
    to: '/',
    end: true,
  },
];
