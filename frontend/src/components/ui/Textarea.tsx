import type { ComponentPropsWithRef } from 'react';

export interface TextareaProps extends ComponentPropsWithRef<'textarea'> {
  invalid?: boolean;
}

export function Textarea({
  invalid = false,
  className,
  'aria-invalid': ariaInvalid,
  ref,
  ...rest
}: TextareaProps) {
  const isInvalid = invalid || ariaInvalid === true || ariaInvalid === 'true';

  const classes = ['ui-textarea', isInvalid ? 'ui-textarea--invalid' : '', className]
    .filter(Boolean)
    .join(' ');

  return (
    <textarea
      ref={ref}
      className={classes}
      aria-invalid={isInvalid ? true : ariaInvalid}
      {...rest}
    />
  );
}
