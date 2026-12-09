import { Spinner, type SpinnerSize } from './Spinner';

export interface LoadingStateProps {
  title?: string;
  description?: string;
  size?: SpinnerSize;
  className?: string;
}

export function LoadingState({
  title = 'Ładowanie…',
  description,
  size = 'md',
  className,
}: LoadingStateProps) {
  return (
    <div
      className={['ui-state', className].filter(Boolean).join(' ')}
      role="status"
      aria-live="polite"
    >
      <Spinner size={size} decorative />
      <p className="ui-state__title">{title}</p>
      {description && <p className="ui-state__description">{description}</p>}
    </div>
  );
}
