import type { ReactNode } from 'react';
import { AppLayout, type AppLayoutContentWidth } from '../components/AppLayout';
import { PROTECTED_NAV_ITEMS, type NavigationItem } from './navigation';

export interface ProtectedLayoutProps {
  contentWidth?: AppLayoutContentWidth;
  navItems?: readonly NavigationItem[];
  headerActions?: ReactNode;
  children?: ReactNode;
}

/**
 * Structural layout shell reserved for future authenticated routes.
 * Route protection and authentication state will be integrated in #29.
 */
export function ProtectedLayout({
  contentWidth = 'default',
  navItems = PROTECTED_NAV_ITEMS,
  headerActions,
  children,
}: ProtectedLayoutProps) {
  return (
    <AppLayout
      layoutVariant="protected"
      contentWidth={contentWidth}
      navItems={navItems}
      headerActions={headerActions}
    >
      {children}
    </AppLayout>
  );
}
