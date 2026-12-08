export type SpinnerSize = 'sm' | 'md' | 'lg';

export interface SpinnerProps {
  size?: SpinnerSize;
  label?: string;
  decorative?: boolean;
  className?: string;
}

export function Spinner({
  size = 'md',
  label = 'Ładowanie…',
  decorative = false,
  className,
}: SpinnerProps) {
  const spinnerClasses = ['ui-spinner', `ui-spinner--${size}`, className].filter(Boolean).join(' ');

  if (decorative) {
    return <span className={spinnerClasses} aria-hidden="true" />;
  }

  return (
    <span className="ui-spinner-wrapper" role="status" aria-live="polite">
      <span className={spinnerClasses} aria-hidden="true" />
      <span className="sr-only">{label}</span>
    </span>
  );
}
