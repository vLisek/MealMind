import { useId, type ReactNode } from 'react';

export interface FormFieldControlProps {
  id: string;
  describedBy?: string;
  invalid: boolean;
  required: boolean;
}

export interface FormFieldProps {
  label: ReactNode;
  htmlFor?: string;
  hint?: ReactNode;
  error?: string;
  required?: boolean;
  className?: string;
  children: ReactNode | ((control: FormFieldControlProps) => ReactNode);
}

export function FormField({
  label,
  htmlFor,
  hint,
  error,
  required = false,
  className,
  children,
}: FormFieldProps) {
  const generatedId = useId();
  const fieldId = htmlFor ?? generatedId;
  const hintId = hint ? `${fieldId}-hint` : undefined;
  const errorId = error ? `${fieldId}-error` : undefined;
  const describedBy = [hintId, errorId].filter(Boolean).join(' ') || undefined;

  const content =
    typeof children === 'function'
      ? children({
          id: fieldId,
          describedBy,
          invalid: Boolean(error),
          required,
        })
      : children;

  return (
    <div className={['ui-field', className].filter(Boolean).join(' ')}>
      <label htmlFor={fieldId} className="ui-field__label">
        <span>{label}</span>
        {required && (
          <span className="ui-field__required" aria-hidden="true">
            *
          </span>
        )}
      </label>

      {content}

      {hint && (
        <p id={hintId} className="ui-field__hint">
          {hint}
        </p>
      )}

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
