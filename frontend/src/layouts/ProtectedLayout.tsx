import type { ReactNode } from 'react';
import { useOptionalAuth } from '../auth';
import { AppLayout, type AppLayoutContentWidth } from '../components/AppLayout';
import { AuthHeaderControls } from '../components/AuthHeaderControls';
import { getNavigationItemsForUser, PROTECTED_NAV_ITEMS, type NavigationItem } from './navigation';

export interface ProtectedLayoutProps {
  contentWidth?: AppLayoutContentWidth;
  navItems?: readonly NavigationItem[];
  headerActions?: ReactNode;
  children?: ReactNode;
}

export function ProtectedLayout({
  contentWidth = 'default',
  navItems,
  headerActions,
  children,
}: ProtectedLayoutProps) {
  const auth = useOptionalAuth();

  const resolvedNavItems =
    navItems ?? (auth ? getNavigationItemsForUser(auth.user) : PROTECTED_NAV_ITEMS);
  const resolvedHeaderActions =
    headerActions ?? (auth?.isAuthenticated ? <AuthHeaderControls variant="desktop" /> : undefined);
  const mobileFooter = auth?.isAuthenticated
    ? (closeMenu: () => void) => <AuthHeaderControls variant="mobile" onAfterLogout={closeMenu} />
    : undefined;

  return (
    <AppLayout
      layoutVariant="protected"
      contentWidth={contentWidth}
      navItems={resolvedNavItems}
      headerActions={resolvedHeaderActions}
      mobileFooter={mobileFooter}
    >
      {children}
    </AppLayout>
  );
}
