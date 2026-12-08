import type { ThemePreference } from '../theme/theme';
import { useTheme } from '../theme/useTheme';

interface ThemeOption {
  value: ThemePreference;
  label: string;
}

const THEME_OPTIONS: readonly ThemeOption[] = [
  { value: 'light', label: 'Jasny' },
  { value: 'dark', label: 'Ciemny' },
  { value: 'system', label: 'Systemowy' },
];

function ThemeIcon({ value }: { value: ThemePreference }) {
  if (value === 'light') {
    return (
      <svg className="theme-switcher__icon" viewBox="0 0 20 20" fill="none" aria-hidden="true">
        <circle cx="10" cy="10" r="3.5" stroke="currentColor" strokeWidth="1.6" />
        <path
          d="M10 2.25v1.5M10 16.25v1.5M3.75 10h-1.5M17.75 10h-1.5M4.7 4.7l1.06 1.06M14.24 14.24l1.06 1.06M15.3 4.7l-1.06 1.06M5.76 14.24 4.7 15.3"
          stroke="currentColor"
          strokeWidth="1.6"
          strokeLinecap="round"
        />
      </svg>
    );
  }

  if (value === 'dark') {
    return (
      <svg className="theme-switcher__icon" viewBox="0 0 20 20" fill="none" aria-hidden="true">
        <path
          d="M15.8 12.6A6.5 6.5 0 0 1 7.4 4.2a6.5 6.5 0 1 0 8.4 8.4Z"
          stroke="currentColor"
          strokeWidth="1.6"
          strokeLinejoin="round"
        />
      </svg>
    );
  }

  return (
    <svg className="theme-switcher__icon" viewBox="0 0 20 20" fill="none" aria-hidden="true">
      <rect
        x="2.75"
        y="3.75"
        width="14.5"
        height="9.75"
        rx="1.5"
        stroke="currentColor"
        strokeWidth="1.6"
      />
      <path d="M7 16.5h6M10 13.5v3" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" />
    </svg>
  );
}

export function ThemeSwitcher() {
  const { preference, setPreference } = useTheme();

  return (
    <div className="theme-switcher" role="group" aria-label="Wybór motywu">
      {THEME_OPTIONS.map((option) => {
        const isActive = preference === option.value;

        return (
          <button
            key={option.value}
            type="button"
            className={['theme-switcher__button', isActive ? 'theme-switcher__button--active' : '']
              .filter(Boolean)
              .join(' ')}
            aria-pressed={isActive}
            title={`Motyw: ${option.label}`}
            onClick={() => setPreference(option.value)}
          >
            <ThemeIcon value={option.value} />
            <span className="theme-switcher__label">{option.label}</span>
          </button>
        );
      })}
    </div>
  );
}
