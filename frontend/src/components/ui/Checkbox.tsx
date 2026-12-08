import { useId, type ComponentPropsWithRef, type ReactNode } from 'react';

export interface CheckboxProps extends Omit<ComponentPropsWithRef<'input'>, 'type'> {
  label: ReactNode;
  description?: ReactNode;
  error?: string;
}

export function Checkbox({
  id,
  label,
  description,
  error,
  disabled = false,
  className,
  'aria-describedby': ariaDescribedBy,
  ref,
  ...rest
}: CheckboxProps) {
  const generatedId = useId();
  const inputId = id ?? generatedId;
  const descriptionId = description ? `${inputId}-description` : undefined;
  const errorId = error ? `${inputId}-error` : undefined;

  const describedBy =
    [ariaDescribedBy, descriptionId, errorId].filter(Boolean).join(' ') || undefined;

  return (
    <div className={['ui-checkbox-field', className].filter(Boolean).join(' ')}>
      <label
        htmlFor={inputId}
        className={['ui-checkbox', disabled ? 'ui-checkbox--disabled' : '']
          .filter(Boolean)
          .join(' ')}
      >
        <input
          ref={ref}
          id={inputId}
          type="checkbox"
          className="ui-checkbox__input"
          disabled={disabled}
          aria-describedby={describedBy}
          aria-invalid={error ? true : undefined}
          {...rest}
        />
        <span className="ui-checkbox__content">
          <span className="ui-checkbox__label">{label}</span>
          {description && (
            <span id={descriptionId} className="ui-field__hint">
              {description}
            </span>
          )}
        </span>
      </label>

      {error && (
        <p id={errorId} className="ui-field__error" role="alert">
          <svg
            className="ui-field__error-icon"
            viewBox="0 0 20 20"
            fill="currentColor"
            aria-hidden="true"
          >
            <path
              fillRule="evenodd"
              d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm-.75-11.5a.75.75 0 0 1 1.5 0v4.25a.75.75 0 0 1-1.5 0V6.5Zm.75 8.25a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z"
              clipRule="evenodd"
            />
          </svg>
          <span>{error}</span>
        </p>
      )}
    </div>
  );
}
