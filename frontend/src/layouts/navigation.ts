import type { AuthUser } from '../types/api';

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

export const GUEST_NAV_ITEMS: readonly NavigationItem[] = [
  {
    label: 'Start',
    to: '/',
    end: true,
  },
  {
    label: 'Katalog',
    to: '/catalog',
    end: false,
  },
  {
    label: 'Logowanie',
    to: '/login',
    end: true,
  },
  {
    label: 'Rejestracja',
    to: '/register',
    end: true,
  },
];

export const PROTECTED_NAV_ITEMS: readonly NavigationItem[] = [
  {
    label: 'Start',
    to: '/',
    end: true,
  },
  {
    label: 'Katalog',
    to: '/catalog',
    end: false,
  },
  {
    label: 'Moje przepisy',
    to: '/recipes',
    end: false,
  },
  {
    label: 'Profil',
    to: '/profile',
    end: true,
  },
  {
    label: 'Bezpieczeństwo',
    to: '/security/2fa',
    end: true,
  },
];

export const ADMIN_NAV_ITEMS: readonly NavigationItem[] = [
  ...PROTECTED_NAV_ITEMS,
  {
    label: 'Admin',
    to: '/admin',
    end: false,
  },
];

export function getNavigationItemsForUser(user: AuthUser | null): readonly NavigationItem[] {
  if (!user) {
    return GUEST_NAV_ITEMS;
  }

  if (user.role === 'admin') {
    return ADMIN_NAV_ITEMS;
  }

  return PROTECTED_NAV_ITEMS;
}
