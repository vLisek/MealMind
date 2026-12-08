import type { ReactNode } from 'react';

export interface EmptyStateProps {
  title: string;
  description?: string;
  action?: ReactNode;
  className?: string;
}

export function EmptyState({ title, description, action, className }: EmptyStateProps) {
  return (
    <div className={['ui-state', className].filter(Boolean).join(' ')}>
      <svg className="ui-state__icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <rect
          x="4"
          y="5"
          width="16"
          height="14"
          rx="2.5"
          stroke="currentColor"
          strokeWidth="1.75"
        />
        <path d="M4 10h16M9 14h6" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" />
      </svg>
      <h2 className="ui-state__title">{title}</h2>
      {description && <p className="ui-state__description">{description}</p>}
      {action && <div className="ui-state__actions">{action}</div>}
    </div>
  );
}
