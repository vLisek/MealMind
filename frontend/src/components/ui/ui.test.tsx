import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import {
  Alert,
  Button,
  Card,
  Checkbox,
  EmptyState,
  ErrorState,
  FormField,
  Input,
  LoadingState,
  Spinner,
  Textarea,
} from './index';

describe('Button', () => {
  it('calls onClick when enabled', () => {
    const onClick = vi.fn();

    render(<Button onClick={onClick}>Zapisz</Button>);

    const button = screen.getByRole('button', { name: 'Zapisz' });
    expect(button).toHaveAttribute('type', 'button');
    fireEvent.click(button);

    expect(onClick).toHaveBeenCalledTimes(1);
  });

  it('prevents interaction when disabled', () => {
    const onClick = vi.fn();

    render(
      <Button disabled onClick={onClick}>
        Zapisz
      </Button>,
    );

    const button = screen.getByRole('button', { name: 'Zapisz' });
    expect(button).toBeDisabled();
    fireEvent.click(button);

    expect(onClick).not.toHaveBeenCalled();
  });

  it('disables the button and sets aria-busy when loading', () => {
    const onClick = vi.fn();

    render(
      <Button loading onClick={onClick}>
        Wysyłanie
      </Button>,
    );

    const button = screen.getByRole('button', { name: 'Wysyłanie' });
    expect(button).toBeDisabled();
    expect(button).toHaveAttribute('aria-busy', 'true');
    fireEvent.click(button);

    expect(onClick).not.toHaveBeenCalled();
  });
});

describe('FormField, Input, Textarea and Checkbox', () => {
  it('connects label, hint and error to Input via aria-describedby and aria-invalid', () => {
    render(
      <FormField
        label="Adres e-mail"
        hint="Podaj służbowy lub prywatny adres."
        error="Nieprawidłowy adres e-mail."
        required
      >
        {({ id, describedBy, invalid, required }) => (
          <Input
            id={id}
            type="email"
            aria-describedby={describedBy}
            invalid={invalid}
            required={required}
          />
        )}
      </FormField>,
    );

    const input = screen.getByRole('textbox', { name: 'Adres e-mail' });
    expect(input).toBeRequired();
    expect(input).toHaveAttribute('aria-invalid', 'true');
    expect(input).toHaveAccessibleDescription(
      'Podaj służbowy lub prywatny adres. Nieprawidłowy adres e-mail.',
    );
    expect(screen.getByRole('alert')).toHaveTextContent('Nieprawidłowy adres e-mail.');
  });

  it('supports Textarea invalid state and label association', () => {
    render(
      <FormField label="Opis przepisu" error="Opis jest wymagany.">
        {({ id, describedBy, invalid }) => (
          <Textarea id={id} aria-describedby={describedBy} invalid={invalid} />
        )}
      </FormField>,
    );

    const textarea = screen.getByLabelText('Opis przepisu');
    expect(textarea).toHaveAttribute('aria-invalid', 'true');
    expect(textarea).toHaveAccessibleDescription('Opis jest wymagany.');
  });

  it('toggles Checkbox and exposes description and error', () => {
    render(
      <Checkbox
        label="Akceptuję regulamin"
        description="Wymagane przed utworzeniem konta."
        error="Musisz zaakceptować regulamin."
      />,
    );

    const checkbox = screen.getByRole('checkbox', { name: /Akceptuję regulamin/ });
    expect(checkbox).not.toBeChecked();
    expect(checkbox).toHaveAttribute('aria-invalid', 'true');
    expect(checkbox).toHaveAccessibleDescription(
      'Wymagane przed utworzeniem konta. Musisz zaakceptować regulamin.',
    );

    fireEvent.click(checkbox);
    expect(checkbox).toBeChecked();
  });
});

describe('Card and Alert', () => {
  it('renders Card title, description, body and footer', () => {
    render(
      <Card
        title="Ustawienia"
        description="Podstawowe parametry konta"
        footer={<span>Stopka</span>}
      >
        <p>Treść karty</p>
      </Card>,
    );

    expect(screen.getByRole('heading', { level: 2, name: 'Ustawienia' })).toBeInTheDocument();
    expect(screen.getByText('Podstawowe parametry konta')).toBeInTheDocument();
    expect(screen.getByText('Treść karty')).toBeInTheDocument();
    expect(screen.getByText('Stopka')).toBeInTheDocument();
  });

  it('uses status role for success/info alerts and alert role for error/warning alerts', () => {
    const { rerender } = render(
      <Alert variant="success" title="Gotowe">
        Zmiany zostały zapisane.
      </Alert>,
    );

    expect(screen.getByRole('status')).toHaveTextContent('Zmiany zostały zapisane.');

    rerender(
      <Alert variant="error" title="Błąd">
        Nie udało się zapisać zmian.
      </Alert>,
    );

    expect(screen.getByRole('alert')).toHaveTextContent('Nie udało się zapisać zmian.');
  });
});

describe('Spinner, LoadingState, ErrorState and EmptyState', () => {
  it('renders accessible Spinner and LoadingState', () => {
    const { rerender } = render(<Spinner label="Pobieranie danych…" />);
    expect(screen.getByRole('status')).toHaveTextContent('Pobieranie danych…');

    rerender(<LoadingState title="Ładowanie przepisów…" description="Chwileczkę." />);
    expect(screen.getByRole('status')).toHaveTextContent('Ładowanie przepisów…');
    expect(screen.getByText('Chwileczkę.')).toBeInTheDocument();
  });

  it('renders ErrorState with retry callback', () => {
    const onRetry = vi.fn();

    render(
      <ErrorState
        title="Błąd sieci"
        description="Sprawdź połączenie z internetem."
        onAction={onRetry}
      />,
    );

    expect(screen.getByRole('alert')).toHaveTextContent('Błąd sieci');
    fireEvent.click(screen.getByRole('button', { name: 'Spróbuj ponownie' }));
    expect(onRetry).toHaveBeenCalledTimes(1);
  });

  it('renders EmptyState with optional action', () => {
    render(
      <EmptyState
        title="Brak zapisanych przepisów"
        description="Dodaj pierwszy przepis, aby zacząć."
        action={<Button>Dodaj przepis</Button>}
      />,
    );

    expect(
      screen.getByRole('heading', { level: 2, name: 'Brak zapisanych przepisów' }),
    ).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Dodaj przepis' })).toBeInTheDocument();
  });
});
