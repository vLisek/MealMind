import type { ReactNode } from 'react';
import { Button } from './Button';

export interface ErrorStateProps {
  title?: string;
  description: string;
  actionLabel?: string;
  onAction?: () => void;
  action?: ReactNode;
  className?: string;
}

export function ErrorState({
  title = 'Wystąpił problem',
  description,
  actionLabel = 'Spróbuj ponownie',
  onAction,
  action,
  className,
}: ErrorStateProps) {
  return (
    <div
      className={['ui-state', 'ui-state--error', className].filter(Boolean).join(' ')}
      role="alert"
    >
      <svg className="ui-state__icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle cx="12" cy="12" r="9" stroke="currentColor" strokeWidth="1.75" />
        <path d="M12 8v5" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" />
        <circle cx="12" cy="16.25" r="1" fill="currentColor" />
      </svg>
      <h2 className="ui-state__title">{title}</h2>
      <p className="ui-state__description">{description}</p>
      {(action || onAction) && (
        <div className="ui-state__actions">
          {action ?? (
            <Button variant="secondary" onClick={onAction}>
              {actionLabel}
            </Button>
          )}
        </div>
      )}
    </div>
  );
}
