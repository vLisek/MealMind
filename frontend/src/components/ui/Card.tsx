import type { ComponentPropsWithRef, ReactNode } from 'react';

export type CardPadding = 'sm' | 'md' | 'lg';

export interface CardProps extends Omit<ComponentPropsWithRef<'section'>, 'title'> {
  title?: ReactNode;
  description?: ReactNode;
  headerActions?: ReactNode;
  footer?: ReactNode;
  padding?: CardPadding;
  headingLevel?: 1 | 2 | 3;
}

export function Card({
  title,
  description,
  headerActions,
  footer,
  padding = 'md',
  headingLevel = 2,
  className,
  children,
  ref,
  ...rest
}: CardProps) {
  const HeadingTag = headingLevel === 1 ? 'h1' : headingLevel === 3 ? 'h3' : 'h2';
  const hasHeader = Boolean(title || description || headerActions);

  const classes = ['ui-card', `ui-card--${padding}`, className].filter(Boolean).join(' ');

  return (
    <section ref={ref} className={classes} {...rest}>
      {hasHeader && (
        <header className="ui-card__header">
          <div className="ui-card__heading">
            {title && <HeadingTag className="ui-card__title">{title}</HeadingTag>}
            {description && <p className="ui-card__description">{description}</p>}
          </div>
          {headerActions && <div className="ui-card__actions">{headerActions}</div>}
        </header>
      )}

      {children && <div className="ui-card__body">{children}</div>}

      {footer && <footer className="ui-card__footer">{footer}</footer>}
    </section>
  );
}
