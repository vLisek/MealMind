import type { ReactNode } from 'react';
import { AppLayout, type AppLayoutContentWidth } from '../components/AppLayout';
import { PUBLIC_NAV_ITEMS, type NavigationItem } from './navigation';

export interface PublicLayoutProps {
  contentWidth?: AppLayoutContentWidth;
  navItems?: readonly NavigationItem[];
  headerActions?: ReactNode;
  children?: ReactNode;
}

export function PublicLayout({
  contentWidth = 'default',
  navItems = PUBLIC_NAV_ITEMS,
  headerActions,
  children,
}: PublicLayoutProps) {
  return (
    <AppLayout
      layoutVariant="public"
      contentWidth={contentWidth}
      navItems={navItems}
      headerActions={headerActions}
    >
      {children}
    </AppLayout>
  );
}
