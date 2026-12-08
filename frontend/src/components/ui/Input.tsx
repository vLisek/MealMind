import type { ComponentPropsWithRef } from 'react';

export interface InputProps extends ComponentPropsWithRef<'input'> {
  invalid?: boolean;
  monospace?: boolean;
}

export function Input({
  invalid = false,
  monospace = false,
  className,
  'aria-invalid': ariaInvalid,
  ref,
  ...rest
}: InputProps) {
  const isInvalid = invalid || ariaInvalid === true || ariaInvalid === 'true';

  const classes = [
    'ui-input',
    isInvalid ? 'ui-input--invalid' : '',
    monospace ? 'ui-input--mono' : '',
    className,
  ]
    .filter(Boolean)
    .join(' ');

  return (
    <input ref={ref} className={classes} aria-invalid={isInvalid ? true : ariaInvalid} {...rest} />
  );
}
